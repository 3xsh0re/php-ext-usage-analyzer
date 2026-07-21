<?php

declare(strict_types=1);

namespace ExtScan\Report;

use ExtScan\Classification\ExtensionClassificationCatalog;
use ExtScan\Model\CallSite;

final class SummaryBuilder
{
    /**
     * @param list<CallSite> $callSites
     * @param list<string> $extensions
     * @return list<array{
     *   extension: string,
     *   channel: string|int|float|bool|null,
     *   category: string|int|float|bool|null,
     *   boundary_class: string|int|float|bool|null,
     *   peer_type: string|int|float|bool|null,
     *   external_component: string|int|float|bool|null,
     *   impl_lang: string|int|float|bool|null,
     *   invocation_surface: string|int|float|bool|null,
     *   evidence_sources: string,
     *   status: string,
     *   production_calls: int,
     *   test_calls: int,
     *   production_files: int,
     *   test_files: int,
     *   unique_symbols: int,
     *   calls_per_kloc: float,
     *   exact_calls: int,
     *   local_inferred_calls: int
     * }>
     */
    public function build(
        array $callSites,
        array $extensions,
        int $productionPhysicalLoc,
        ?ExtensionClassificationCatalog $classificationCatalog = null,
    ): array {
        $grouped = [];
        foreach ($extensions as $extension) {
            $grouped[strtolower($extension)] = [];
        }

        foreach ($callSites as $callSite) {
            $grouped[$callSite->extension][] = $callSite;
        }

        ksort($grouped);
        $rows = [];

        foreach ($grouped as $extension => $items) {
            $productionCalls = 0;
            $testCalls = 0;
            $productionFiles = [];
            $testFiles = [];
            $symbols = [];
            $exactCalls = 0;
            $localInferredCalls = 0;
            $evidenceSources = [];

            foreach ($items as $callSite) {
                if (!$callSite instanceof CallSite) {
                    continue;
                }

                $symbols[$callSite->symbol] = true;
                $evidenceSources[$callSite->evidenceSource] = true;
                if ($callSite->confidence === 'exact') {
                    $exactCalls++;
                }
                if ($callSite->confidence === 'local-inferred') {
                    $localInferredCalls++;
                }

                if ($callSite->scope === 'test') {
                    $testCalls++;
                    $testFiles[CallSite::normalizePath($callSite->file)] = true;
                    continue;
                }

                $productionCalls++;
                $productionFiles[CallSite::normalizePath($callSite->file)] = true;
            }

            $status = 'NOT_OBSERVED';
            if ($productionCalls > 0) {
                $status = 'USED';
            } elseif ($testCalls > 0) {
                $status = 'TEST_ONLY';
            }

            $callsPerKloc = 0.0;
            if ($productionPhysicalLoc > 0) {
                $callsPerKloc = (float) ($productionCalls / ($productionPhysicalLoc / 1000));
            }

            $classification = $classificationCatalog?->lookup($extension) ?? [
                'channel' => null,
                'category' => null,
                'boundary_class' => null,
                'peer_type' => null,
                'external_component' => null,
                'impl_lang' => null,
                'invocation_surface' => null,
            ];

            $sources = array_keys($evidenceSources);
            sort($sources);

            $rows[] = [
                'extension' => $extension,
                'channel' => $classification['channel'],
                'category' => $classification['category'],
                'boundary_class' => $classification['boundary_class'],
                'peer_type' => $classification['peer_type'],
                'external_component' => $classification['external_component'],
                'impl_lang' => $classification['impl_lang'],
                'invocation_surface' => $classification['invocation_surface'],
                'evidence_sources' => implode('|', $sources),
                'status' => $status,
                'production_calls' => $productionCalls,
                'test_calls' => $testCalls,
                'production_files' => count($productionFiles),
                'test_files' => count($testFiles),
                'unique_symbols' => count($symbols),
                'calls_per_kloc' => $callsPerKloc,
                'exact_calls' => $exactCalls,
                'local_inferred_calls' => $localInferredCalls,
            ];
        }

        return $rows;
    }
}
