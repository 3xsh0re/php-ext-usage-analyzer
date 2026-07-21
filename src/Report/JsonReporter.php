<?php

declare(strict_types=1);

namespace ExtScan\Report;

final class JsonReporter
{
    /**
     * @param array<string, mixed> $payload
     */
    public function write(string $path, array $payload): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Unable to create output directory: %s', $directory));
        }

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException(sprintf('Unable to encode JSON for: %s', $path));
        }

        if (file_put_contents($path, $json . PHP_EOL) === false) {
            throw new \RuntimeException(sprintf('Unable to write JSON file: %s', $path));
        }
    }
}