<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\Tally;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bench;
use Dpi\Graph\Source;

use function Safe\copy;

use Safe\Exceptions\FilesystemException;

use function Safe\fclose;
use function Safe\flock;
use function Safe\fopen;
use function Safe\mkdir;
use function Safe\scandir;
use function Safe\touch;

/**
 * The embedded databases the Tally benchmarks start from: one per database and
 * graph, loaded once, and a copy of the template for every case, so the writes
 * of a case reach no other case and every case counts the same.
 *
 * A template lives in Stores::dataDir()/tally/, in a directory named by the
 * graph, and is loaded under a lock, as Tally runs cases in parallel. Delete
 * the directory after changing an adapter schema: a loaded template is not
 * looked at again.
 */
final class Template
{
    /**
     * Copies the template of the $store database, with the $generator graph,
     * into $to, and returns $to.
     *
     * @param string $store
     *   One of Stores::EMBEDDED
     */
    public static function copy(string $store, Source\Bench\GraphGenerator $generator, string $to): string
    {
        $db = str_starts_with($store, 'sqlite:') ? 'sqlite' : 'ladybug';
        $from = self::ensure($db, $generator);
        $prefix = basename(Bench\Stores::embeddedFile($from, $db, $generator->nodes));
        foreach (scandir($from) as $name) {
            if (str_starts_with($name, $prefix)) {
                self::copyTree("{$from}/{$name}", "{$to}/{$name}");
            }
        }

        return $to;
    }

    /**
     * The directory with the $db template of the $generator graph, loaded if
     * the template is not loaded yet.
     *
     * @param 'sqlite'|'ladybug' $db
     */
    private static function ensure(string $db, Source\Bench\GraphGenerator $generator): string
    {
        $dir = sprintf('%s/tally/%d-%d-%d-%d', Bench\Stores::dataDir(), $generator->nodes, $generator->degree, $generator->window, $generator->seed);
        $done = "{$dir}/{$db}.done";
        if (is_file($done)) {
            return $dir;
        }

        if (!is_dir($dir)) {
            try {
                mkdir($dir, 0o777, true);
            } catch (FilesystemException $e) {
                // another case made the template first
                if (!is_dir($dir)) {
                    throw $e;
                }
            }
        }
        $lock = fopen("{$dir}/{$db}.lock", 'c');
        flock($lock, \LOCK_EX);
        try {
            if (!is_file($done)) {
                self::load($db, $generator, $dir);
                touch($done);
            }
        } finally {
            fclose($lock);
        }

        return $dir;
    }

    /**
     * Loads the graph into a database in $dir, and closes the database.
     *
     * @param 'sqlite'|'ladybug' $db
     */
    private static function load(string $db, Source\Bench\GraphGenerator $generator, string $dir): void
    {
        $graph = new AdapterGraphStore(Bench\Stores::adapter('sqlite' === $db ? 'sqlite:full' : 'ladybug', $generator->nodes, $dir));
        Bench\Stores::ensureGraph($graph, $generator, Bench\Operations\StoreOperations::HOPS);
        unset($graph);
        gc_collect_cycles();
    }

    private static function copyTree(string $from, string $to): void
    {
        if (!is_dir($from)) {
            copy($from, $to);

            return;
        }

        mkdir($to);
        foreach (scandir($from) as $name) {
            if ('.' !== $name && '..' !== $name) {
                self::copyTree("{$from}/{$name}", "{$to}/{$name}");
            }
        }
    }
}
