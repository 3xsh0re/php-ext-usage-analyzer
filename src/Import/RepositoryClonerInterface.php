<?php

declare(strict_types=1);

namespace ExtScan\Import;

interface RepositoryClonerInterface
{
    public function clone(string $repository, string $destination): void;

    public function describeReference(string $repositoryPath): ?string;
}