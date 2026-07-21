<?php

declare(strict_types=1);

namespace ExtScan\Classification;

final class ExtensionClassificationCatalog
{
    /**
     * @param array<string, array<string, mixed>> $extensions
     */
    public function __construct(
        private readonly array $extensions,
        private readonly ?string $sourceWorkbook = null,
    ) {
    }

    public static function loadDefault(): self
    {
        $basePath = dirname(__DIR__, 2) . '/resources/classification/ext-classified.json';
        $supplementPath = dirname(__DIR__, 2) . '/resources/classification/ext-unclassified.json';

        $catalog = self::loadFromPath($basePath);
        $supplement = self::loadFromPath($supplementPath);

        return $catalog->withOverrides($supplement->rawExtensions());
    }

    public static function loadFromPath(string $path): self
    {
        if (!is_file($path)) {
            return new self([]);
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            return new self([]);
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new self([]);
        }

        if (!is_array($decoded)) {
            return new self([]);
        }

        $extensions = is_array($decoded['extensions'] ?? null) ? $decoded['extensions'] : [];
        $sourceWorkbook = is_string($decoded['source_workbook'] ?? null) ? $decoded['source_workbook'] : null;

        return new self($extensions, $sourceWorkbook);
    }

    public function hasClassification(string $extension): bool
    {
        return isset($this->extensions[self::normalizeExtensionName($extension)]);
    }

    /**
     * @param array<string, array<string, mixed>> $overrides
     */
    public function withOverrides(array $overrides): self
    {
        if ($overrides === []) {
            return $this;
        }

        $merged = $this->extensions;
        foreach ($overrides as $extension => $record) {
            if (!is_array($record)) {
                continue;
            }

            $merged[self::normalizeExtensionName((string) $extension)] = $record;
        }

        return new self($merged, $this->sourceWorkbook);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function rawExtensions(): array
    {
        return $this->extensions;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function lookup(string $extension): array
    {
        $normalizedExtension = self::normalizeExtensionName($extension);
        $record = $this->extensions[$normalizedExtension] ?? null;
        if (!is_array($record)) {
            return [
                'channel' => null,
                'category' => null,
                'boundary_class' => null,
                'peer_type' => null,
                'external_component' => null,
                'impl_lang' => null,
                'invocation_surface' => null,
            ];
        }

        return [
            'channel' => $this->scalarOrNull($record['channel'] ?? null),
            'category' => $this->scalarOrNull($record['category'] ?? null),
            'boundary_class' => $this->scalarOrNull($record['boundary_class'] ?? null),
            'peer_type' => $this->scalarOrNull($record['peer_type'] ?? null),
            'external_component' => $this->scalarOrNull($record['external_component'] ?? null),
            'impl_lang' => $this->scalarOrNull($record['impl_lang'] ?? null),
            'invocation_surface' => $this->scalarOrNull($record['invocation_surface'] ?? null),
        ];
    }

    public function sourceWorkbook(): ?string
    {
        return $this->sourceWorkbook;
    }

    /**
     * @return array<string, mixed>
     */
    public static function createPlaceholderRecord(string $extension): array
    {
        $normalized = self::normalizeExtensionName($extension);

        return [
            'channel' => 'unclassified',
            'name' => $normalized,
            'category' => 'library-unannotated',
            'boundary_class' => 'UNKNOWN',
            'peer_type' => 'non-mainstream-or-unlabeled',
            'external_component' => null,
            'impl_lang' => null,
            'invocation_surface' => null,
            'notes' => 'Auto-recorded from observed extension usage; not present in the primary classification workbook.',
            'normalized_name' => $normalized,
        ];
    }

    public static function normalizeExtensionName(string $extension): string
    {
        $trimmed = trim($extension);
        $withoutVersion = preg_replace('/-(?:v)?\d[\w.\-]*$/i', '', $trimmed);

        return strtolower($withoutVersion ?? $trimmed);
    }

    private function scalarOrNull(mixed $value): string|int|float|bool|null
    {
        return is_scalar($value) ? $value : null;
    }
}
