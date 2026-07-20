<?php

declare(strict_types=1);

namespace ExtScan\Model;

final readonly class ProjectMetadata
{
    public function __construct(
        public string $projectPath,
        public ?string $gitCommit,
        public string $targetPhpVersion,
        public string $targetPhpSource,
        public ?string $symbolDictionaryPath = null,
        public ?string $configPath = null,
    ) {
    }

    /**
     * @return array{
     *     project: string,
     *     git_commit: ?string,
     *     target_php_version: string,
     *     target_php_source: string,
     *     symbol_dictionary: ?string,
     *     config_path: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'project' => str_replace('\\', '/', $this->projectPath),
            'git_commit' => $this->gitCommit,
            'target_php_version' => $this->targetPhpVersion,
            'target_php_source' => $this->targetPhpSource,
            'symbol_dictionary' => $this->symbolDictionaryPath !== null ? str_replace('\\', '/', $this->symbolDictionaryPath) : null,
            'config_path' => $this->configPath !== null ? str_replace('\\', '/', $this->configPath) : null,
        ];
    }
}