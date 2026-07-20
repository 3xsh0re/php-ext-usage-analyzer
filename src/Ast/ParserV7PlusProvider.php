<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;

final class ParserV7PlusProvider implements ParserProviderInterface
{
    public function supports(string $targetPhpVersion): bool
    {
        return preg_match('/^(7\.[0-4]|8\.[0-5])$/', $targetPhpVersion) === 1;
    }

    public function createParser(string $targetPhpVersion): Parser
    {
        $version = PhpVersion::fromString($targetPhpVersion);

        return (new ParserFactory())->createForVersion($version);
    }
}