<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Import\GitRepositoryCloner;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class GitRepositoryClonerTest extends TestCase
{
    public function testCloneExtractsLocalTgzArchive(): void
    {
        if (!class_exists(\PharData::class)) {
            self::markTestSkipped('PharData is not available.');
        }

        if ((bool) ini_get('phar.readonly')) {
            self::markTestSkipped('phar.readonly prevents creating fixture archives for this test.');
        }

        $fixtureDirectory = __DIR__ . '/../Fixtures/extension-sources/sample-ext';
        $workspace = sys_get_temp_dir() . '/extscan-cloner-' . uniqid('', true);
        $destination = $workspace . '/checkout';

        mkdir($workspace, 0777, true);

        try {
            $archivePath = $this->createTgzArchive($fixtureDirectory, $workspace . '/sample-ext.tar');
            $cloner = new GitRepositoryCloner();

            $cloner->clone($archivePath, $destination);

            self::assertFileExists($destination . '/sample-ext/config.m4');
            self::assertFileExists($destination . '/sample-ext/sampleext.c');
            self::assertNull($cloner->describeReference($destination));
        } finally {
            $this->deleteDirectory($workspace);
        }
    }

    private function createTgzArchive(string $fixtureDirectory, string $tarPath): string
    {
        if (is_file($tarPath)) {
            unlink($tarPath);
        }

        $tgzPath = preg_replace('/\.tar$/', '.tgz', $tarPath);
        if (!is_string($tgzPath) || $tgzPath === '') {
            throw new \RuntimeException(sprintf('Failed to derive tgz path from %s', $tarPath));
        }

        if (is_file($tgzPath)) {
            unlink($tgzPath);
        }

        $archive = new \PharData($tarPath);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($fixtureDirectory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        $root = str_replace('\\', '/', $fixtureDirectory);

        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }

            $path = str_replace('\\', '/', $item->getPathname());
            $relative = substr($path, strlen($root) + 1);
            $archive->addFile($item->getPathname(), 'sample-ext/' . $relative);
        }

        $archive->compress(\Phar::GZ);
        unset($archive);

        $gzPath = $tarPath . '.gz';
        if (!is_file($gzPath)) {
            throw new \RuntimeException(sprintf('Expected compressed archive not found: %s', $gzPath));
        }

        if (!rename($gzPath, $tgzPath)) {
            throw new \RuntimeException(sprintf('Failed to rename %s to %s', $gzPath, $tgzPath));
        }

        if (is_file($tarPath)) {
            unlink($tarPath);
        }

        return $tgzPath;
    }

    private function deleteDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
                continue;
            }

            unlink($item->getPathname());
        }

        rmdir($path);
    }
}