<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

final class SymbolNoisePolicy
{
    /**
     * These names are too generic to prove an extension dependency when they
     * come from repository-derived catalogs. Many are class methods or C-layer
     * helper entries accidentally collected as global functions.
     *
     * @var array<string, true>
     */
    private const METHOD_HEAVY_REPOSITORY_EXTENSIONS = [
        'freeimage' => true,
        'memcache' => true,
        'phalcon' => true,
        'sdl' => true,
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ALTERNATE_EXTENSION_PREFIXES = [
        'sdl' => ['gl_'],
    ];

    private const HIGH_AMBIGUITY_FUNCTIONS = [
        'add' => true,
        'append' => true,
        'average' => true,
        'blit' => true,
        'broadcast' => true,
        'brightness' => true,
        'cas' => true,
        'clone' => true,
        'close' => true,
        'composite' => true,
        'connect' => true,
        'contrast' => true,
        'convert' => true,
        'copy' => true,
        'count' => true,
        'create' => true,
        'delete' => true,
        'delimiter' => true,
        'destroy' => true,
        'disconnect' => true,
        'find' => true,
        'fromoptions' => true,
        'findfirst' => true,
        'free' => true,
        'fclose' => true,
        'fpassthru' => true,
        'fread' => true,
        'fwrite' => true,
        'gamma' => true,
        'get' => true,
        'getavailabledrivers' => true,
        'getdefault' => true,
        'getdelimiter' => true,
        'getflags' => true,
        'getid' => true,
        'getmodelname' => true,
        'getsize' => true,
        'getstats' => true,
        'getsubscribedevents' => true,
        'getversion' => true,
        'hide' => true,
        'increment' => true,
        'load' => true,
        'lock' => true,
        'maximum' => true,
        'minimum' => true,
        'open' => true,
        'parsedocblock' => true,
        'post' => true,
        'prepend' => true,
        'query' => true,
        'read' => true,
        'replace' => true,
        'reset' => true,
        'restore' => true,
        'save' => true,
        'set' => true,
        'setdefault' => true,
        'sum' => true,
        'write' => true,
    ];

    public function shouldDropImportedFunction(string $extensionName, string $functionName): bool
    {
        $extension = $this->normalize($extensionName);
        $function = $this->normalize($functionName);

        if ($extension === '' || $function === '') {
            return true;
        }

        if (isset(self::METHOD_HEAVY_REPOSITORY_EXTENSIONS[$extension])
            && !$this->hasExtensionPrefix($extension, $function)
            && !$this->hasAlternateExtensionPrefix($extension, $function)
        ) {
            return true;
        }

        if (!isset(self::HIGH_AMBIGUITY_FUNCTIONS[$function])) {
            return false;
        }

        return !$this->hasExtensionPrefix($extension, $function)
            && !$this->hasAlternateExtensionPrefix($extension, $function);
    }

    /**
     * @param array<string, mixed> $extensionData
     */
    public function isRepositoryDerived(array $extensionData): bool
    {
        return is_array($extensionData['source_repositories'] ?? null)
            || is_array($extensionData['source_references'] ?? null)
            || is_array($extensionData['symbol_sources'] ?? null);
    }

    private function hasExtensionPrefix(string $extension, string $function): bool
    {
        return $function === $extension || str_starts_with($function, $extension . '_');
    }

    private function hasAlternateExtensionPrefix(string $extension, string $function): bool
    {
        foreach (self::ALTERNATE_EXTENSION_PREFIXES[$extension] ?? [] as $prefix) {
            if (str_starts_with($function, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $name): string
    {
        return strtolower(str_replace('-', '_', trim($name)));
    }
}
