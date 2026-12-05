<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tools\Split;

/**
 * Runs external commands without a shell.
 */
final class Command
{
    /**
     * Runs a command and returns the standard output, trimmed.
     *
     * @param list<string> $command
     *   the program and arguments, e.g. `['git', 'rev-parse', 'HEAD']`
     * @param array<string, string> $env
     *   variables added to the current environment
     *
     * @throws \RuntimeException
     *   when the command exits with a status other than 0
     */
    public static function run(array $command, string $cwd, array $env = []): string
    {
        [$status, $stdout, $stderr] = self::exec($command, $cwd, $env);
        if (0 !== $status) {
            throw new \RuntimeException(\sprintf("`%s` failed with status %d:\n%s", implode(' ', $command), $status, trim($stderr)));
        }

        return trim($stdout);
    }

    /**
     * Checks whether a command exits with status 0.
     *
     * @param list<string> $command
     *   the program and arguments
     */
    public static function succeeds(array $command, string $cwd): bool
    {
        return 0 === self::exec($command, $cwd, [])[0];
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $env
     *
     * @return array{int, string, string}
     */
    private static function exec(array $command, string $cwd, array $env): array
    {
        $process = proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $cwd,
            [...getenv(), ...$env],
        );
        if (false === $process) {
            throw new \RuntimeException(\sprintf('`%s` could not be started.', implode(' ', $command)));
        }

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }
}
