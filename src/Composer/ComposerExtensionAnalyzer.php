<?php

declare(strict_types=1);

namespace ExtScan\Composer;

use ExtScan\Config\ConfigLoader;

final class ComposerExtensionAnalyzer
{
    /**
     * @return array{
     *   composer_json_path: ?string,
     *   composer_lock_path: ?string,
     *   declared_extensions: list<string>,
     *   declared_dev_extensions: list<string>,
     *   locked_extensions: list<string>,
     *   rows: list<array<string, scalar|null>>
     * }
     */
    public function analyze(string $projectPath): array
    {
        $rootPath = ConfigLoader::normalizeAbsolutePath($projectPath);
        $composerJsonPath = $rootPath . '/composer.json';
        $composerLockPath = $rootPath . '/composer.lock';

        $rows = [];
        $declaredExtensions = [];
        $declaredDevExtensions = [];
        $lockedExtensions = [];

        $composerJson = $this->decodeJsonFile($composerJsonPath);
        if ($composerJson !== null) {
            foreach ($this->extractRootRequirements($composerJson, 'require', 'production') as $row) {
                $rows[] = $row;
                $declaredExtensions[$row['extension']] = true;
            }

            foreach ($this->extractRootRequirements($composerJson, 'require-dev', 'dev') as $row) {
                $rows[] = $row;
                $declaredDevExtensions[$row['extension']] = true;
            }
        }

        $composerLock = $this->decodeJsonFile($composerLockPath);
        if ($composerLock !== null) {
            foreach ($this->extractLockPlatformRequirements($composerLock, 'platform', 'production') as $row) {
                $rows[] = $row;
                $lockedExtensions[$row['extension']] = true;
            }

            foreach ($this->extractLockPlatformRequirements($composerLock, 'platform-dev', 'dev') as $row) {
                $rows[] = $row;
                $lockedExtensions[$row['extension']] = true;
            }

            foreach ($this->extractPackageRequirements($composerLock, 'packages', 'production') as $row) {
                $rows[] = $row;
                $lockedExtensions[$row['extension']] = true;
            }

            foreach ($this->extractPackageRequirements($composerLock, 'packages-dev', 'dev') as $row) {
                $rows[] = $row;
                $lockedExtensions[$row['extension']] = true;
            }
        }

        usort($rows, static function (array $left, array $right): int {
            return [
                (string) $left['extension'],
                (string) $left['scope'],
                (string) $left['source_file'],
                (string) $left['package_name'],
                (string) $left['section'],
            ] <=> [
                (string) $right['extension'],
                (string) $right['scope'],
                (string) $right['source_file'],
                (string) $right['package_name'],
                (string) $right['section'],
            ];
        });

        $declared = array_keys($declaredExtensions);
        $declaredDev = array_keys($declaredDevExtensions);
        $locked = array_keys($lockedExtensions);
        sort($declared);
        sort($declaredDev);
        sort($locked);

        return [
            'composer_json_path' => is_file($composerJsonPath) ? str_replace('\\', '/', $composerJsonPath) : null,
            'composer_lock_path' => is_file($composerLockPath) ? str_replace('\\', '/', $composerLockPath) : null,
            'declared_extensions' => $declared,
            'declared_dev_extensions' => $declaredDev,
            'locked_extensions' => $locked,
            'rows' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonFile(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            return null;
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $composerJson
     * @return list<array<string, scalar|null>>
     */
    private function extractRootRequirements(array $composerJson, string $section, string $scope): array
    {
        $requirements = $composerJson[$section] ?? null;
        if (!is_array($requirements)) {
            return [];
        }

        $rows = [];
        foreach ($requirements as $package => $constraint) {
            $extension = $this->normalizeExtensionName($package);
            if ($extension === null) {
                continue;
            }

            $rows[] = [
                'source_file' => 'composer.json',
                'section' => $section,
                'scope' => $scope,
                'extension' => $extension,
                'constraint' => is_scalar($constraint) ? (string) $constraint : null,
                'package_name' => null,
                'package_version' => null,
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $composerLock
     * @return list<array<string, scalar|null>>
     */
    private function extractLockPlatformRequirements(array $composerLock, string $section, string $scope): array
    {
        $requirements = $composerLock[$section] ?? null;
        if (!is_array($requirements)) {
            return [];
        }

        $rows = [];
        foreach ($requirements as $package => $constraint) {
            $extension = $this->normalizeExtensionName($package);
            if ($extension === null) {
                continue;
            }

            $rows[] = [
                'source_file' => 'composer.lock',
                'section' => $section,
                'scope' => $scope,
                'extension' => $extension,
                'constraint' => is_scalar($constraint) ? (string) $constraint : null,
                'package_name' => '__root__',
                'package_version' => null,
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $composerLock
     * @return list<array<string, scalar|null>>
     */
    private function extractPackageRequirements(array $composerLock, string $section, string $scope): array
    {
        $packages = $composerLock[$section] ?? null;
        if (!is_array($packages)) {
            return [];
        }

        $rows = [];
        foreach ($packages as $package) {
            if (!is_array($package)) {
                continue;
            }

            $packageName = is_string($package['name'] ?? null) ? $package['name'] : null;
            $packageVersion = is_string($package['version'] ?? null) ? $package['version'] : null;
            $requirements = $package['require'] ?? null;
            if (!is_array($requirements)) {
                continue;
            }

            foreach ($requirements as $requirementName => $constraint) {
                $extension = $this->normalizeExtensionName($requirementName);
                if ($extension === null) {
                    continue;
                }

                $rows[] = [
                    'source_file' => 'composer.lock',
                    'section' => $section,
                    'scope' => $scope,
                    'extension' => $extension,
                    'constraint' => is_scalar($constraint) ? (string) $constraint : null,
                    'package_name' => $packageName,
                    'package_version' => $packageVersion,
                ];
            }
        }

        return $rows;
    }

    private function normalizeExtensionName(mixed $packageName): ?string
    {
        if (!is_string($packageName) || !str_starts_with(strtolower($packageName), 'ext-')) {
            return null;
        }

        return strtolower(substr($packageName, 4));
    }
}
