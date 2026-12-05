<?php

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Profile;

/**
 * How much the graph services profile queries.
 *
 * The options are: not at all (the default), by wall clock, or by wall clock
 * and the figures the store reports. Only some stores report figures
 * (GraphStoreInterface::lastLoad()): the SQL, Valkey and LadybugDB adapters.
 */
enum Profiling
{
    case Off;
    case Timings;
    case Store;
}
