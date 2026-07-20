<?php

declare(strict_types=1);

namespace ExtScan\Config;

final class TargetPhpVersionDetector
{
    /**
     * @var list<string>
     */
    private const KNOWN_VERSIONS = [
        '8.5', '8.4', '8.3', '8.2', '8.1', '8.0',
        '7.4', '7.3', '7.2', '7.1', '7.0',
        '5.6', '5.5', '5.4', '5.3', '5.2',
    ];

    /**
     * @return array{version: string, source: string, warning: ?string, original_constraint: ?string}
     */
    public function detect(string $projectPath, ?string $explicitTargetPhp = null): array
    {
        $normalizedProjectPath = ConfigLoader::normalizeAbsolutePath($projectPath);

        if ($explicitTargetPhp !== null && trim($explicitTargetPhp) !== '') {
            return [
                'version' => $this->normalizeVersion($explicitTargetPhp),
                'source' => 'cli',
                'warning' => null,
                'original_constraint' => null,
            ];
        }

        $dockerVersion = $this->detectFromDockerfile($normalizedProjectPath);
        if ($dockerVersion !== null) {
            return [
                'version' => $dockerVersion,
                'source' => 'dockerfile',
                'warning' => null,
                'original_constraint' => null,
            ];
        }

        $composerDetection = $this->detectFromComposer($normalizedProjectPath);
        if ($composerDetection !== null) {
            return $composerDetection;
        }

        $ciVersion = $this->detectFromCi($normalizedProjectPath);
        if ($ciVersion !== null) {
            return [
                'version' => $ciVersion,
                'source' => 'ci',
                'warning' => null,
                'original_constraint' => null,
            ];
        }

        return [
            'version' => '8.0',
            'source' => 'default',
            'warning' => 'Unable to detect target PHP version; defaulting to 8.0.',
            'original_constraint' => null,
        ];
    }

    private function normalizeVersion(string $version): string
    {
        if (preg_match('/^(\d+)\.(\d+)/', trim($version), $matches) !== 1) {
            throw new ConfigException(sprintf('Invalid target PHP version: %s', $version));
        }

        return $matches[1] . '.' . $matches[2];
    }

    private function detectFromDockerfile(string $projectPath): ?string
    {
        $dockerfilePath = $projectPath . '/Dockerfile';
        if (!is_file($dockerfilePath)) {
            return null;
        }

        $contents = file_get_contents($dockerfilePath);
        if ($contents === false) {
            return null;
        }

        if (preg_match('/\bFROM\s+php:(\d+\.\d+)/i', $contents, $matches) === 1) {
            return $this->normalizeVersion($matches[1]);
        }

        return null;
    }

    /**
     * @return array{version: string, source: string, warning: ?string, original_constraint: ?string}|null
     */
    private function detectFromComposer(string $projectPath): ?array
    {
        $composerPath = $projectPath . '/composer.json';
        if (!is_file($composerPath)) {
            return null;
        }

        $contents = file_get_contents($composerPath);
        if ($contents === false) {
            return null;
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!is_array($decoded)) {
            return null;
        }

        $constraint = $decoded['require']['php'] ?? null;
        if (!is_string($constraint) || trim($constraint) === '') {
            return null;
        }

        $resolvedVersion = $this->resolveConstraint($constraint);
        if ($resolvedVersion === null) {
            return [
                'version' => '8.0',
                'source' => 'default',
                'warning' => sprintf('Unable to interpret composer PHP constraint "%s"; defaulting to 8.0.', $constraint),
                'original_constraint' => $constraint,
            ];
        }

        return [
            'version' => $resolvedVersion,
            'source' => 'composer',
            'warning' => null,
            'original_constraint' => $constraint,
        ];
    }

    private function detectFromCi(string $projectPath): ?string
    {
        $candidates = [
            $projectPath . '/.github/workflows/ci.yml',
            $projectPath . '/.github/workflows/tests.yml',
            $projectPath . '/.github/workflows/php.yml',
            $projectPath . '/.gitlab-ci.yml',
            $projectPath . '/.travis.yml',
        ];

        foreach ($candidates as $candidate) {
            if (!is_file($candidate)) {
                continue;
            }

            $contents = file_get_contents($candidate);
            if ($contents === false) {
                continue;
            }

            if (preg_match("/php(?:-version)?\\s*[:=]\\s*[\"']?(\\d+\\.\\d+)/i", $contents, $matches) === 1) {
                return $this->normalizeVersion($matches[1]);
            }
        }

        return null;
    }

    private function resolveConstraint(string $constraint): ?string
    {
        $normalized = trim($constraint);
        if ($normalized === '') {
            return null;
        }

        foreach (preg_split('/\s*\|\|\s*/', $normalized) ?: [] as $part) {
            $resolved = $this->resolveConstraintPart(trim($part));
            if ($resolved !== null) {
                return $resolved;
            }
        }

        return null;
    }

    private function resolveConstraintPart(string $constraint): ?string
    {
        if ($constraint === '') {
            return null;
        }

        foreach (self::KNOWN_VERSIONS as $candidate) {
            if ($this->matchesConstraint($candidate, $constraint)) {
                return $candidate;
            }
        }

        return null;
    }

    private function matchesConstraint(string $candidate, string $constraint): bool
    {
        $constraint = trim($constraint);

        if (preg_match('/^(\d+\.\d+)(?:\.\*)?$/', $constraint, $matches) === 1) {
            return $candidate === $matches[1];
        }

        if (preg_match('/^(\d+\.\d+)\.\*$/', $constraint, $matches) === 1) {
            return $candidate === $matches[1];
        }

        if (preg_match('/^\^(\d+)\.(\d+)$/', $constraint, $matches) === 1) {
            $major = (int) $matches[1];
            $minor = (int) $matches[2];
            [$candidateMajor, $candidateMinor] = $this->parseVersion($candidate);

            return $candidateMajor === $major && $candidateMinor >= $minor;
        }

        if (preg_match('/^~(\d+)\.(\d+)$/', $constraint, $matches) === 1) {
            return $candidate === ($matches[1] . '.' . $matches[2]);
        }

        $comparators = preg_split('/\s+/', $constraint) ?: [];
        if ($comparators !== []) {
            $allMatched = true;
            foreach ($comparators as $comparator) {
                if ($comparator === '') {
                    continue;
                }

                if (!$this->matchesComparator($candidate, $comparator)) {
                    $allMatched = false;
                    break;
                }
            }

            if ($allMatched) {
                return true;
            }
        }

        return false;
    }

    private function matchesComparator(string $candidate, string $comparator): bool
    {
        if (preg_match('/^(>=|<=|>|<|=)?(\d+\.\d+)$/', $comparator, $matches) !== 1) {
            return false;
        }

        $operator = $matches[1] !== '' ? $matches[1] : '=';
        $target = $matches[2];

        return match ($operator) {
            '=' => version_compare($candidate, $target, '=='),
            '>=' => version_compare($candidate, $target, '>='),
            '<=' => version_compare($candidate, $target, '<='),
            '>' => version_compare($candidate, $target, '>'),
            '<' => version_compare($candidate, $target, '<'),
            default => false,
        };
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function parseVersion(string $version): array
    {
        [$major, $minor] = array_map('intval', explode('.', $version, 3));

        return [$major, $minor];
    }
}