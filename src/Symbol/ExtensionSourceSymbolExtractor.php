<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

use FilesystemIterator;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class ExtensionSourceSymbolExtractor implements ExtensionSymbolExtractorInterface
{
    private readonly Parser $stubParser;

    public function __construct(
        ?Parser $stubParser = null,
        private readonly SymbolNoisePolicy $noisePolicy = new SymbolNoisePolicy(),
    )
    {
        $this->stubParser = $stubParser ?? (new ParserFactory())->createForVersion(
            PhpVersion::fromString(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION)
        );
    }

    public function extract(string $repositoryPath, string $repositoryUrl, ?string $sourceReference = null): ExtractedExtensionSymbols
    {
        if (!is_dir($repositoryPath)) {
            throw new SymbolException(sprintf('Repository path does not exist: %s', $repositoryPath));
        }

        $files = $this->collectFiles($repositoryPath);
        $extensionName = $this->inferExtensionName($files, $repositoryPath, $repositoryUrl);
        $functions = [];
        $classes = [];
        $symbolSources = [];

        foreach ($files as $file) {
            $basename = strtolower(basename($file));
            if (str_ends_with($basename, '.stub.php') || str_ends_with($basename, '.stubs.php')) {
                $added = $this->extractFromStubFile($file, $functions, $classes);
                if ($added) {
                    $symbolSources['stub'] = true;
                }

                continue;
            }

            if (str_ends_with($basename, '_arginfo.h')) {
                $added = $this->extractFromArginfoFile($file, $functions, $classes);
                if ($added) {
                    $symbolSources['arginfo'] = true;
                }

                continue;
            }

            if (preg_match('/\.(?:c|cc|cpp|h)$/i', $basename) === 1) {
                $added = $this->extractFromNativeSourceFile($file, $functions, $classes);
                if ($added) {
                    $symbolSources['c_macros'] = true;
                }
            }
        }

        if ($functions === [] && $classes === []) {
            if (!$this->hasExtensionEvidence($files)) {
                throw new SymbolException(sprintf('No public extension symbols detected in repository: %s', $repositoryUrl));
            }

            $definition = $this->buildDefinition(
                sourceReference: $sourceReference,
                repositoryUrl: $repositoryUrl,
                functions: [],
                classes: [],
                symbolSources: [],
                methodCount: 0,
                hasUserlandSymbols: false,
            );

            return new ExtractedExtensionSymbols(
                extension: $extensionName,
                definition: $definition,
                functionCount: 0,
                classCount: 0,
                methodCount: 0,
            );
        }

        $filteredFunctions = [];
        foreach (array_keys($functions) as $functionName) {
            if (!$this->noisePolicy->shouldDropImportedFunction($extensionName, $functionName)) {
                continue;
            }

            unset($functions[$functionName]);
            $filteredFunctions[] = $functionName;
        }

        ksort($functions);
        uksort($classes, 'strnatcasecmp');

        $methodCount = 0;
        foreach ($classes as $className => $definition) {
            $methods = array_keys($definition['methods']);
            natcasesort($methods);
            $classes[$className] = [
                'methods' => array_values($methods),
            ];
            $methodCount += count($methods);
        }

        $functionNames = array_keys($functions);
        natcasesort($functionNames);
        $sources = array_keys($symbolSources);
        sort($sources);

        $definition = $this->buildDefinition(
            sourceReference: $sourceReference,
            repositoryUrl: $repositoryUrl,
            functions: array_values($functionNames),
            classes: $classes,
            symbolSources: $sources,
            methodCount: $methodCount,
            hasUserlandSymbols: true,
        );

        if ($filteredFunctions !== []) {
            natcasesort($filteredFunctions);
            $definition['filtered_functions'] = array_values($filteredFunctions);
            $definition['filter_reason'] = 'high-ambiguity repository-derived function names';
        }

        return new ExtractedExtensionSymbols(
            extension: $extensionName,
            definition: $definition,
            functionCount: count($definition['functions']),
            classCount: count($definition['classes']),
            methodCount: $methodCount,
        );
    }

    /**
     * @param list<string> $files
     */
    private function hasExtensionEvidence(array $files): bool
    {
        foreach ($files as $file) {
            $basename = strtolower(basename($file));
            if (in_array($basename, ['config.m4', 'config.w32', 'package.xml', 'package2.xml'], true)) {
                return true;
            }

            if (!preg_match('/\.(?:c|cc|cpp|h)$/i', $basename)) {
                continue;
            }

            $content = file_get_contents($file);
            if ($content === false) {
                continue;
            }

            if (preg_match('/\b(?:zend_module_entry|PHP_MINIT_FUNCTION|PHP_MSHUTDOWN_FUNCTION|PHP_RINIT_FUNCTION|PHP_RSHUTDOWN_FUNCTION)\b/', $content) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $functions
     * @param array<string, array{methods: list<string>}> $classes
     * @param list<string> $symbolSources
     * @return array<string, mixed>
     */
    private function buildDefinition(
        ?string $sourceReference,
        string $repositoryUrl,
        array $functions,
        array $classes,
        array $symbolSources,
        int $methodCount,
        bool $hasUserlandSymbols,
    ): array {
        return [
            'version' => $sourceReference ?? false,
            'functions' => $functions,
            'classes' => $classes,
            'source_repositories' => [$repositoryUrl],
            'source_references' => $sourceReference !== null ? [$sourceReference] : [],
            'symbol_sources' => $symbolSources,
            'has_userland_symbols' => $hasUserlandSymbols,
            'usage_detection' => $hasUserlandSymbols ? 'source_call_symbols' : 'declaration_or_configuration',
            'method_count' => $methodCount,
            'generated_at' => gmdate('c'),
        ];
    }
    /**
     * @return list<string>
     */
    private function collectFiles(string $repositoryPath): array
    {
        $files = [];
        $root = rtrim(str_replace('\\', '/', $repositoryPath), '/');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($repositoryPath, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo || !$item->isFile()) {
                continue;
            }

            $normalizedPath = str_replace('\\', '/', $item->getPathname());
            $relativePath = ltrim(substr($normalizedPath, strlen($root)), '/');
            if (preg_match('#^(?:\.git|tests?|examples?|docs?|vendor|build)(?:/|$)#i', $relativePath) === 1) {
                continue;
            }

            $files[] = $normalizedPath;
        }

        sort($files);

        return $files;
    }

    /**
     * @param list<string> $files
     */
    private function inferExtensionName(array $files, string $repositoryPath, string $repositoryUrl): string
    {
        foreach ($files as $file) {
            $basename = strtolower(basename($file));
            if (!in_array($basename, ['config.m4', 'config.w32', 'package.xml', 'package2.xml'], true)) {
                continue;
            }

            $content = file_get_contents($file);
            if ($content === false) {
                continue;
            }

            $candidate = $this->extractExtensionNameCandidate($content);
            if ($candidate !== null) {
                return $candidate;
            }
        }

        $path = parse_url($repositoryUrl, PHP_URL_PATH);
        $name = is_string($path) && $path !== '' ? basename($path) : basename($repositoryPath);
        $name = preg_replace('/\.git$/i', '', $name) ?? $name;
        $name = preg_replace('/^(?:php-ext-|php_extension-|php-|ext-|extension-)/i', '', $name) ?? $name;
        $name = str_replace('-', '_', $name);

        return $this->normalizeExtensionName($name);
    }

    private function extractExtensionNameCandidate(string $content): ?string
    {
        $patterns = [
            '/PHP_NEW_EXTENSION\(\s*\[?([A-Za-z0-9_]+)\]?/i',
            '/PHP_ARG_(?:ENABLE|WITH)\(\s*\[?([A-Za-z0-9_]+)\]?/i',
            '/<provideextension>\s*([A-Za-z0-9_]+)\s*<\/provideextension>/i',
            '/<name>\s*([A-Za-z0-9_]+)\s*<\/name>/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $content, $matches) === 1) {
                return $this->normalizeExtensionName($matches[1]);
            }
        }

        return null;
    }

    private function normalizeExtensionName(string $name): string
    {
        $normalized = strtolower(trim($name));
        $normalized = str_replace('-', '_', $normalized);

        if ($normalized === '') {
            throw new SymbolException('Unable to determine extension name from repository source.');
        }

        return $normalized;
    }

    private function normalizeClassName(string $className): string
    {
        $normalized = trim($className);
        $normalized = preg_replace('/\\\\+/', '\\', $normalized) ?? $normalized;

        return ltrim($normalized, '\\');
    }

    /**
     * @param array<string, true> $functions
     * @param array<string, array{methods: array<string, true>}> $classes
     */
    private function extractFromStubFile(string $file, array &$functions, array &$classes): bool
    {
        $code = file_get_contents($file);
        if ($code === false) {
            return false;
        }

        try {
            $nodes = $this->stubParser->parse($code);
        } catch (\Throwable) {
            return false;
        }

        if ($nodes === null) {
            return false;
        }

        $beforeFunctions = count($functions);
        $beforeClasses = count($classes);
        $beforeMethods = $this->countMethods($classes);

        $this->collectPhpSymbols($nodes, '', $functions, $classes);

        return $beforeFunctions !== count($functions)
            || $beforeClasses !== count($classes)
            || $beforeMethods !== $this->countMethods($classes);
    }

    /**
     * @param array<string, true> $functions
     * @param array<string, array{methods: array<string, true>}> $classes
     * @param list<Node> $nodes
     */
    private function collectPhpSymbols(array $nodes, string $namespace, array &$functions, array &$classes): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof Stmt\Namespace_) {
                $namespaceName = $node->name?->toString() ?? '';
                $this->collectPhpSymbols($node->stmts, $namespaceName, $functions, $classes);
                continue;
            }

            if ($node instanceof Stmt\Function_) {
                $functions[strtolower($node->name->toString())] = true;
                continue;
            }

            if ($node instanceof Stmt\ClassLike && $node->name !== null) {
                $className = $namespace === ''
                    ? $node->name->toString()
                    : $namespace . '\\' . $node->name->toString();
                $className = $this->normalizeClassName($className);

                $classes[$className] ??= ['methods' => []];
                foreach ($node->getMethods() as $method) {
                    if (!$method->isPublic()) {
                        continue;
                    }

                    $classes[$className]['methods'][strtolower($method->name->toString())] = true;
                }
            }
        }
    }

    /**
     * @param array<string, true> $functions
     * @param array<string, array{methods: array<string, true>}> $classes
     */
    private function extractFromArginfoFile(string $file, array &$functions, array &$classes): bool
    {
        $content = file_get_contents($file);
        if ($content === false) {
            return false;
        }

        $beforeFunctions = count($functions);
        $beforeClasses = count($classes);
        $beforeMethods = $this->countMethods($classes);

        if (preg_match_all('/\bZEND_FUNCTION\(\s*([A-Za-z_][A-Za-z0-9_]*)\s*\)/', $content, $matches) >= 1) {
            foreach ($matches[1] as $functionName) {
                $functions[strtolower($functionName)] = true;
            }
        }

        if (preg_match_all('/\bZEND_METHOD\(\s*([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)\s*,\s*([A-Za-z_][A-Za-z0-9_]*)\s*\)/', $content, $matches, PREG_SET_ORDER) >= 1) {
            foreach ($matches as $match) {
                $className = $this->normalizeClassName($match[1]);
                $classes[$className] ??= ['methods' => []];
                $classes[$className]['methods'][strtolower($match[2])] = true;
            }
        }

        return $beforeFunctions !== count($functions)
            || $beforeClasses !== count($classes)
            || $beforeMethods !== $this->countMethods($classes);
    }

    /**
     * @param array<string, true> $functions
     * @param array<string, array{methods: array<string, true>}> $classes
     */
    private function extractFromNativeSourceFile(string $file, array &$functions, array &$classes): bool
    {
        $content = file_get_contents($file);
        if ($content === false) {
            return false;
        }

        $beforeFunctions = count($functions);
        $beforeClasses = count($classes);
        $beforeMethods = $this->countMethods($classes);

        $functionPatterns = [
            '/\b(?:PHP_FE|ZEND_FE|ZEND_FENTRY|PHP_FALIAS|ZEND_FALIAS)\s*\(\s*([A-Za-z_][A-Za-z0-9_]*)/m',
        ];

        foreach ($functionPatterns as $pattern) {
            if (preg_match_all($pattern, $content, $matches) >= 1) {
                foreach ($matches[1] as $functionName) {
                    $functions[strtolower($functionName)] = true;
                }
            }
        }

        if (preg_match_all('/\b(?:PHP_ME|ZEND_ME|PHP_MALIAS|ZEND_MALIAS|PHP_ABSTRACT_ME|ZEND_ABSTRACT_ME|ZEND_ME_MAPPING)\s*\(\s*([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)\s*,\s*([A-Za-z_][A-Za-z0-9_]*)/m', $content, $matches, PREG_SET_ORDER) >= 1) {
            foreach ($matches as $match) {
                $className = $this->normalizeClassName($match[1]);
                $classes[$className] ??= ['methods' => []];
                $classes[$className]['methods'][strtolower($match[2])] = true;
            }
        }

        if (preg_match_all('/\bINIT_NS_CLASS_ENTRY(?:_EX)?\(\s*[^,]+,\s*"([^"]+)"\s*,\s*"([^"]+)"/m', $content, $matches, PREG_SET_ORDER) >= 1) {
            foreach ($matches as $match) {
                $className = $this->normalizeClassName($match[1] . '\\' . $match[2]);
                $classes[$className] ??= ['methods' => []];
            }
        }

        if (preg_match_all('/\bINIT_CLASS_ENTRY(?:_EX)?\(\s*[^,]+,\s*"([^"]+)"/m', $content, $matches) >= 1) {
            foreach ($matches[1] as $className) {
                $normalizedClass = $this->normalizeClassName($className);
                $classes[$normalizedClass] ??= ['methods' => []];
            }
        }

        return $beforeFunctions !== count($functions)
            || $beforeClasses !== count($classes)
            || $beforeMethods !== $this->countMethods($classes);
    }

    /**
     * @param array<string, array{methods: array<string, true>}> $classes
     */
    private function countMethods(array $classes): int
    {
        $count = 0;
        foreach ($classes as $definition) {
            $count += count($definition['methods']);
        }

        return $count;
    }
}


