<?php

declare(strict_types=1);

namespace ExtScan\Report;

final class CsvReporter
{
    /**
     * @param list<array<string, scalar|null>> $rows
     * @param list<string> $columns
     */
    public function write(string $path, array $columns, array $rows): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Unable to create output directory: %s', $directory));
        }

        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new \RuntimeException(sprintf('Unable to open CSV file for writing: %s', $path));
        }

        try {
            fputcsv($handle, $columns);
            foreach ($rows as $row) {
                $ordered = [];
                foreach ($columns as $column) {
                    $ordered[] = $row[$column] ?? null;
                }

                fputcsv($handle, $ordered);
            }
        } finally {
            fclose($handle);
        }
    }
}