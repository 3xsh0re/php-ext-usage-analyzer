<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

interface ExtensionSymbolExtractorInterface
{
    public function extract(string $repositoryPath, string $repositoryUrl, ?string $sourceReference = null): ExtractedExtensionSymbols;
}