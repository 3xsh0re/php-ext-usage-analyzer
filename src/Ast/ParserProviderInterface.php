<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use PhpParser\Parser;

interface ParserProviderInterface
{
    public function supports(string $targetPhpVersion): bool;

    public function createParser(string $targetPhpVersion): Parser;
}