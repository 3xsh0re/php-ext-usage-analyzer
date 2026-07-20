<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Parser;

final class ParserService
{
    private Parser $parser;

    /**
     * @var list<ParserProviderInterface>
     */
    private array $providers;

    public function __construct(
        private readonly string $targetPhpVersion,
        ?array $providers = null,
    ) {
        $this->providers = $providers ?? [
            new ParserV5Provider(),
            new ParserV7PlusProvider(),
        ];

        $this->parser = $this->createParser($targetPhpVersion);
    }

    /**
     * @return list<Node\Stmt>
     */
    public function parseCode(string $code, string $file = '<memory>'): array
    {
        try {
            $statements = $this->parser->parse($code);
        } catch (Error $error) {
            throw ParseFileException::fromParseError($file, $this->targetPhpVersion, $error, $error->getStartLine());
        } catch (\Throwable $throwable) {
            throw ParseFileException::fromParseError($file, $this->targetPhpVersion, $throwable);
        }

        return $statements ?? [];
    }

    /**
     * @return list<Node\Stmt>
     */
    public function parseFile(string $path): array
    {
        $normalizedPath = str_replace('\\', '/', $path);
        $contents = file_get_contents($normalizedPath);

        if ($contents === false) {
            throw new ParseFileException(
                filePath: $normalizedPath,
                targetPhpVersion: $this->targetPhpVersion,
                message: sprintf('Unable to read PHP file: %s', $normalizedPath),
            );
        }

        return $this->parseCode($contents, $normalizedPath);
    }

    /**
     * @return list<ParserProviderInterface>
     */
    public function getProviders(): array
    {
        return $this->providers;
    }

    private function createParser(string $targetPhpVersion): Parser
    {
        foreach ($this->providers as $provider) {
            if (!$provider->supports($targetPhpVersion)) {
                continue;
            }

            return $provider->createParser($targetPhpVersion);
        }

        throw new \RuntimeException(sprintf('Unsupported target PHP version: %s', $targetPhpVersion));
    }
}