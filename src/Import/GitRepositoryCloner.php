<?php

declare(strict_types=1);

namespace ExtScan\Import;

final class GitRepositoryCloner implements RepositoryClonerInterface
{
    private const CLONE_TIMEOUT_SECONDS = 20;
    private const DESCRIBE_TIMEOUT_SECONDS = 10;
    private const DOWNLOAD_TIMEOUT_SECONDS = 30;

    public function clone(string $repository, string $destination): void
    {
        if ($this->isArchiveSource($repository)) {
            $this->extractArchiveSource($repository, $destination);
            return;
        }

        $this->assertCloneableRepository($repository);

        $parentDirectory = dirname($destination);
        if (!is_dir($parentDirectory) && !mkdir($parentDirectory, 0777, true) && !is_dir($parentDirectory)) {
            throw new \RuntimeException(sprintf('Failed to create repository cache directory: %s', $parentDirectory));
        }

        $this->runCommand(
            ['git', 'clone', '--depth', '1', '--quiet', $repository, $destination],
            self::CLONE_TIMEOUT_SECONDS,
            'git command'
        );
    }

    public function describeReference(string $repositoryPath): ?string
    {
        try {
            $reference = trim($this->runCommand(
                ['git', '-C', $repositoryPath, 'describe', '--tags', '--always'],
                self::DESCRIBE_TIMEOUT_SECONDS,
                'git command'
            ));
        } catch (\RuntimeException) {
            return null;
        }

        return $reference === '' ? null : $reference;
    }

    private function assertCloneableRepository(string $repository): void
    {
        $trimmed = trim($repository);
        if ($trimmed === '') {
            throw new \RuntimeException('Repository URL is empty.');
        }

        if ($this->isLocalPath($trimmed)) {
            if (!is_dir($trimmed)) {
                throw new \RuntimeException(sprintf('Local repository path does not exist: %s', $repository));
            }

            return;
        }

        $normalized = strtolower(str_replace('\\', '/', $trimmed));
        $unsupportedFragments = [
            '/trac/browser/',
            '/browser/trunk',
            '/tree/',
            '/blob/',
            '/archive/',
            '/releases/',
            '/tags/',
            '/commits/',
            '/branches/',
            '/?p=',
        ];

        foreach ($unsupportedFragments as $fragment) {
            if (str_contains($normalized, $fragment)) {
                throw new \RuntimeException(sprintf('Repository URL looks like a web browsing page, not a clone URL: %s', $repository));
            }
        }

        if (str_starts_with($normalized, 'http://svn.php.net/') || str_starts_with($normalized, 'https://svn.php.net/')) {
            throw new \RuntimeException(sprintf('SVN repository URLs are not supported by git clone: %s', $repository));
        }
    }

    private function isArchiveSource(string $repository): bool
    {
        $trimmed = trim($repository);
        if ($trimmed === '') {
            return false;
        }

        $path = $this->isLocalPath($trimmed)
            ? $trimmed
            : (string) (parse_url($trimmed, PHP_URL_PATH) ?? '');

        $normalized = strtolower(str_replace('\\', '/', $path));

        return preg_match('/(\.tar\.gz|\.tgz|\.tar|\.zip)$/', $normalized) === 1;
    }

    private function extractArchiveSource(string $repository, string $destination): void
    {
        $parentDirectory = dirname($destination);
        if (!is_dir($parentDirectory) && !mkdir($parentDirectory, 0777, true) && !is_dir($parentDirectory)) {
            throw new \RuntimeException(sprintf('Failed to create repository cache directory: %s', $parentDirectory));
        }

        if (!is_dir($destination) && !mkdir($destination, 0777, true) && !is_dir($destination)) {
            throw new \RuntimeException(sprintf('Failed to create extraction directory: %s', $destination));
        }

        $temporaryArchivePath = null;
        $archivePath = $repository;

        try {
            if ($this->isLocalPath($repository)) {
                if (!is_file($repository)) {
                    throw new \RuntimeException(sprintf('Archive file does not exist: %s', $repository));
                }
            } else {
                $temporaryArchivePath = $this->downloadArchive($repository, $parentDirectory);
                $archivePath = $temporaryArchivePath;
            }

            $this->extractArchiveFile($archivePath, $destination);
        } catch (\Throwable $exception) {
            $this->removeDirectoryContents($destination);
            throw $exception;
        } finally {
            if ($temporaryArchivePath !== null && is_file($temporaryArchivePath)) {
                @unlink($temporaryArchivePath);
            }
        }
    }

    private function downloadArchive(string $repository, string $parentDirectory): string
    {
        $path = (string) (parse_url($repository, PHP_URL_PATH) ?? '');
        $extension = $this->detectArchiveExtension($path);
        $temporaryArchivePath = $parentDirectory . '/download-' . uniqid('', true) . $extension;

        $context = stream_context_create([
            'http' => [
                'timeout' => self::DOWNLOAD_TIMEOUT_SECONDS,
                'follow_location' => 1,
                'user_agent' => 'ExtScan/1.0',
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $input = @fopen($repository, 'rb', false, $context);
        if (is_resource($input)) {
            $output = @fopen($temporaryArchivePath, 'wb');
            if (!is_resource($output)) {
                fclose($input);
                throw new \RuntimeException(sprintf('Failed to create temporary archive file: %s', $temporaryArchivePath));
            }

            stream_copy_to_stream($input, $output);
            fclose($input);
            fclose($output);

            return $temporaryArchivePath;
        }

        if (function_exists('curl_init')) {
            $handle = curl_init($repository);
            if ($handle === false) {
                throw new \RuntimeException(sprintf('Failed to initialize curl for archive download: %s', $repository));
            }

            $output = @fopen($temporaryArchivePath, 'wb');
            if (!is_resource($output)) {
                curl_close($handle);
                throw new \RuntimeException(sprintf('Failed to create temporary archive file: %s', $temporaryArchivePath));
            }

            curl_setopt_array($handle, [
                CURLOPT_FILE => $output,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => self::DOWNLOAD_TIMEOUT_SECONDS,
                CURLOPT_FAILONERROR => true,
                CURLOPT_USERAGENT => 'ExtScan/1.0',
            ]);

            $success = curl_exec($handle);
            $error = $success === false ? curl_error($handle) : '';
            $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_close($handle);
            fclose($output);

            if ($success === true) {
                return $temporaryArchivePath;
            }

            @unlink($temporaryArchivePath);

            $curlError = sprintf(
                'Failed to download archive %s%s',
                $repository,
                $error !== '' ? ': ' . $error : ($statusCode > 0 ? ' (HTTP ' . $statusCode . ')' : '')
            );

            if ($this->canUseCurlCommand()) {
                try {
                    $this->downloadArchiveWithCurlCommand($repository, $temporaryArchivePath);
                    return $temporaryArchivePath;
                } catch (\Throwable $fallbackException) {
                    throw new \RuntimeException(sprintf(
                        '%s ; curl command fallback failed: %s',
                        $curlError,
                        $fallbackException->getMessage()
                    ));
                }
            }

            throw new \RuntimeException($curlError);
        }

        if ($this->canUseCurlCommand()) {
            $this->downloadArchiveWithCurlCommand($repository, $temporaryArchivePath);
            return $temporaryArchivePath;
        }

        $lastError = error_get_last();
        $message = is_array($lastError) && isset($lastError['message']) ? $lastError['message'] : 'stream download failed';

        throw new \RuntimeException(sprintf('Failed to download archive %s: %s', $repository, $message));
    }

    private function downloadArchiveWithCurlCommand(string $repository, string $temporaryArchivePath): void
    {
        $command = PHP_OS_FAMILY === 'Windows'
            ? ['curl.exe', '-L', '--fail', '--silent', '--show-error', '--output', $temporaryArchivePath, $repository]
            : ['curl', '-L', '--fail', '--silent', '--show-error', '--output', $temporaryArchivePath, $repository];

        try {
            $this->runCommand($command, self::DOWNLOAD_TIMEOUT_SECONDS + 15, 'curl command');
        } catch (\Throwable $exception) {
            @unlink($temporaryArchivePath);
            throw $exception;
        }

        if (!is_file($temporaryArchivePath) || filesize($temporaryArchivePath) === 0) {
            @unlink($temporaryArchivePath);
            throw new \RuntimeException(sprintf('curl command downloaded an empty archive: %s', $repository));
        }
    }

    private function canUseCurlCommand(): bool
    {
        return PHP_OS_FAMILY === 'Windows' || DIRECTORY_SEPARATOR === '/';
    }

    private function extractArchiveFile(string $archivePath, string $destination): void
    {
        $extension = $this->detectArchiveExtension($archivePath);

        if ($extension === '.zip') {
            $this->extractZipArchive($archivePath, $destination);
            return;
        }

        $this->extractTarArchive($archivePath, $destination, $extension);
    }

    private function extractZipArchive(string $archivePath, string $destination): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException(sprintf('ZipArchive is required to extract archive: %s', $archivePath));
        }

        $zip = new \ZipArchive();
        $result = $zip->open($archivePath);
        if ($result !== true) {
            throw new \RuntimeException(sprintf('Failed to open zip archive: %s', $archivePath));
        }

        if (!$zip->extractTo($destination)) {
            $zip->close();
            throw new \RuntimeException(sprintf('Failed to extract zip archive: %s', $archivePath));
        }

        $zip->close();
    }

    private function extractTarArchive(string $archivePath, string $destination, string $extension): void
    {
        if (!class_exists(\PharData::class)) {
            throw new \RuntimeException(sprintf('PharData is required to extract archive: %s', $archivePath));
        }

        $pathToExtract = $archivePath;
        $temporaryTarPath = null;

        if ($extension === '.tgz' || $extension === '.tar.gz') {
            $temporaryTarPath = preg_replace('/(\.tgz|\.tar\.gz)$/i', '.tar', $archivePath);
            if (!is_string($temporaryTarPath) || $temporaryTarPath === '') {
                throw new \RuntimeException(sprintf('Failed to derive tar path from archive: %s', $archivePath));
            }

            if (is_file($temporaryTarPath)) {
                @unlink($temporaryTarPath);
            }

            $archive = new \PharData($archivePath);
            $archive->decompress();
            $pathToExtract = $temporaryTarPath;
        }

        try {
            $archive = new \PharData($pathToExtract);
            $archive->extractTo($destination, null, true);
        } finally {
            if ($temporaryTarPath !== null && is_file($temporaryTarPath)) {
                @unlink($temporaryTarPath);
            }
        }
    }

    private function detectArchiveExtension(string $path): string
    {
        $normalized = strtolower(str_replace('\\', '/', $path));

        foreach (['.tar.gz', '.tgz', '.tar', '.zip'] as $extension) {
            if (str_ends_with($normalized, $extension)) {
                return $extension;
            }
        }

        throw new \RuntimeException(sprintf('Unsupported archive format: %s', $path));
    }

    private function isLocalPath(string $repository): bool
    {
        if (preg_match('#^[A-Za-z]:[\\/]#', $repository) === 1) {
            return true;
        }

        if (str_starts_with($repository, '/') || str_starts_with($repository, './') || str_starts_with($repository, '../')) {
            return true;
        }

        return parse_url($repository, PHP_URL_SCHEME) === null;
    }

    /**
     * @param list<string> $command
     */
    private function runCommand(array $command, int $timeoutSeconds, string $failureLabel): string
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new \RuntimeException(sprintf('Failed to start %s process.', $failureLabel));
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $start = microtime(true);

        while (true) {
            $stdout .= stream_get_contents($pipes[1]) ?: '';
            $stderr .= stream_get_contents($pipes[2]) ?: '';

            $status = proc_get_status($process);
            if (!is_array($status)) {
                break;
            }

            if (($status['running'] ?? false) !== true) {
                break;
            }

            if ((microtime(true) - $start) >= $timeoutSeconds) {
                $this->terminateProcess((int) ($status['pid'] ?? 0), $process);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);

                throw new \RuntimeException(sprintf('%s timed out after %d seconds.', $failureLabel, $timeoutSeconds));
            }

            usleep(200000);
        }

        $stdout .= stream_get_contents($pipes[1]) ?: '';
        $stderr .= stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            $message = trim((string) $stderr);
            if ($message === '') {
                $message = trim((string) $stdout);
            }

            throw new \RuntimeException($message === '' ? ($failureLabel . ' failed.') : $message);
        }

        return (string) $stdout;
    }

    /**
     * @param resource $process
     */
    private function terminateProcess(int $pid, $process): void
    {
        if ($pid > 0 && PHP_OS_FAMILY === 'Windows') {
            $command = sprintf('taskkill /T /F /PID %d', $pid);
            @exec($command);
            return;
        }

        @proc_terminate($process);
    }

    private function removeDirectoryContents(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $itemPath = $item->getPathname();
            @chmod($itemPath, 0777);

            if ($item->isDir()) {
                @rmdir($itemPath);
                continue;
            }

            @unlink($itemPath);
        }
    }
}