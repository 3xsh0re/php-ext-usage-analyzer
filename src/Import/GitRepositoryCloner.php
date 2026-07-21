<?php

declare(strict_types=1);

namespace ExtScan\Import;

final class GitRepositoryCloner implements RepositoryClonerInterface
{
    private const CLONE_TIMEOUT_SECONDS = 20;
    private const DESCRIBE_TIMEOUT_SECONDS = 10;

    public function clone(string $repository, string $destination): void
    {
        $this->assertCloneableRepository($repository);

        $parentDirectory = dirname($destination);
        if (!is_dir($parentDirectory) && !mkdir($parentDirectory, 0777, true) && !is_dir($parentDirectory)) {
            throw new \RuntimeException(sprintf('Failed to create repository cache directory: %s', $parentDirectory));
        }

        $this->run(['git', 'clone', '--depth', '1', '--quiet', $repository, $destination], self::CLONE_TIMEOUT_SECONDS);
    }

    public function describeReference(string $repositoryPath): ?string
    {
        try {
            $reference = trim($this->run(['git', '-C', $repositoryPath, 'describe', '--tags', '--always'], self::DESCRIBE_TIMEOUT_SECONDS));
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

    private function isLocalPath(string $repository): bool
    {
        if (preg_match('#^[A-Za-z]:[\\\\/]#', $repository) === 1) {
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
    private function run(array $command, int $timeoutSeconds): string
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new \RuntimeException('Failed to start git process.');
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

                throw new \RuntimeException(sprintf('git command timed out after %d seconds.', $timeoutSeconds));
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

            throw new \RuntimeException($message === '' ? 'git command failed.' : $message);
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
}
