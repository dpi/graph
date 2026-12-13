<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source;

/**
 * A source that counts the progress of nodes() in steps rather than in nodes.
 *
 * For a source whose node count is only known once nodes() runs, such as an
 * entity source, which counts the entities it loads.
 */
interface StepSourceInterface extends GraphSourceInterface
{
    /**
     * Gets what a step is, plural, for example "entities".
     */
    public function stepUnit(): string;

    /**
     * Counts the steps nodes() takes.
     *
     * @return int<0, max>
     */
    public function stepCount(): int;

    /**
     * Makes a copy that reports each step nodes() takes.
     *
     * @param (\Closure(int<0, max>): void)|null $step
     *   called with the number of steps just taken
     */
    #[\NoDiscard]
    public function withStep(?\Closure $step): static;
}
