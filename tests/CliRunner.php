<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests;

final class CliRunner
{
    /**
     * @param list<string> $args
     * @param array<string, string> $env
     * @param list<string> $phpOptions
     * @return array{exit: int, stdout: string, stderr: string}
     */
    public static function run(array $args, array $env, array $phpOptions = []): array
    {
        $process = self::start($args, $env, $phpOptions);

        return self::finish($process);
    }

    /**
     * @param list<string> $args
     * @param array<string, string> $env
     * @param list<string> $phpOptions
     * @return array{process: resource, pipes: array<int, resource>}
     */
    public static function start(array $args, array $env, array $phpOptions = []): array
    {
        $command = [PHP_BINARY, ...$phpOptions, dirname(__DIR__) . '/bin/sync', ...$args];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env + (getenv() ?: []));

        return ['process' => $process, 'pipes' => $pipes];
    }

    /**
     * @param array{process: resource, pipes: array<int, resource>} $started
     * @return array{exit: int, stdout: string, stderr: string}
     */
    public static function finish(array $started): array
    {
        $stdout = stream_get_contents($started['pipes'][1]);
        $stderr = stream_get_contents($started['pipes'][2]);
        fclose($started['pipes'][1]);
        fclose($started['pipes'][2]);

        return ['exit' => proc_close($started['process']), 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
