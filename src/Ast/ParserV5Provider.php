<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use PhpParser\Parser;

final class ParserV5Provider implements ParserProviderInterface
{
    public function supports(string $targetPhpVersion): bool
    {
        return preg_match('/^5\.[2-6]$/', $targetPhpVersion) === 1;
    }

    public function createParser(string $targetPhpVersion): Parser
    {
        throw new \RuntimeException('PHP 5.2–5.6 targets require the legacy scanner based on PHP-Parser 4.x.');
    }
}