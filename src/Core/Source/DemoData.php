<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source;

use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Path;
use Dpi\Graph\Props;
use Dpi\Graph\Source;

/**
 * The demo network: European cities and roads.
 *
 * DemoData is the `demo` source, the default source of the seed command, and
 * the data for the adapter contract tests.
 *
 * The contract tests depend on the network layout, so change the network and
 * the tests together. Each test question has exactly one answer, never a tie.
 */
#[AsGraphSource(
    name: 'demo',
    label: 'Demo data',
    description: 'A small road network between European cities, for trying a connection out.',
)]
final class DemoData implements GraphSourceInterface
{
    /**
     * The cities.
     *
     * A node can have any data.
     */
    private const NODES = [
        'LON' => ['name' => 'London', 'country' => 'GB', 'population' => 8_900_000],
        'PAR' => ['name' => 'Paris', 'country' => 'FR', 'population' => 2_100_000],
        'BRU' => ['name' => 'Brussels', 'country' => 'BE', 'population' => 1_200_000],
        'AMS' => ['name' => 'Amsterdam', 'country' => 'NL', 'population' => 920_000, 'port' => true],
        'FRA' => ['name' => 'Frankfurt', 'country' => 'DE', 'population' => 770_000],
        'BER' => ['name' => 'Berlin', 'country' => 'DE', 'population' => 3_700_000],
        'CPH' => ['name' => 'Copenhagen', 'country' => 'DK', 'population' => 650_000, 'port' => true],
        'WAW' => ['name' => 'Warsaw', 'country' => 'PL', 'population' => 1_800_000],
        'PRG' => ['name' => 'Prague', 'country' => 'CZ', 'population' => 1_300_000],
        'VIE' => ['name' => 'Vienna', 'country' => 'AT', 'population' => 2_000_000],
        'MUC' => ['name' => 'Munich', 'country' => 'DE', 'population' => 1_500_000],
        'ZRH' => ['name' => 'Zurich', 'country' => 'CH', 'population' => 420_000, 'closed' => true],
        'LYS' => ['name' => 'Lyon', 'country' => 'FR', 'population' => 520_000],
        'MIL' => ['name' => 'Milan', 'country' => 'IT', 'population' => 1_400_000],
        'BCN' => ['name' => 'Barcelona', 'country' => 'ES', 'population' => 1_600_000, 'port' => true],
        'ROM' => ['name' => 'Rome', 'country' => 'IT', 'population' => 2_800_000],
    ];

    /**
     * The roads: [from, to, km, minutes, toll, open, via].
     */
    private const EDGES = [
        ['LON', 'PAR', 460, 330, true, true, 'Channel Tunnel'],
        ['LON', 'BRU', 380, 330, false, true, 'Dover-Calais ferry'],
        ['PAR', 'BRU', 310, 190, true, true, null],
        ['PAR', 'LYS', 465, 270, true, true, null],
        ['BRU', 'AMS', 210, 130, false, true, null],
        ['BRU', 'FRA', 400, 240, false, true, null],
        ['AMS', 'BER', 655, 380, false, true, null],
        ['AMS', 'CPH', 780, 500, true, true, 'Great Belt Bridge'],
        ['BER', 'CPH', 440, 420, false, true, 'Rostock-Gedser ferry'],
        ['BER', 'WAW', 575, 360, true, true, null],
        ['BER', 'PRG', 350, 225, false, true, null],
        ['FRA', 'MUC', 390, 230, false, true, null],
        ['FRA', 'ZRH', 400, 250, true, true, null],
        ['PRG', 'VIE', 330, 220, false, true, null],
        ['PRG', 'WAW', 680, 420, false, true, null],
        // Austrian vignette
        ['MUC', 'VIE', 435, 260, true, true, null],
        // closed for roadworks
        ['MUC', 'PRG', 380, 240, false, false, null],
        ['MUC', 'MIL', 490, 330, true, true, 'Brenner Pass'],
        ['ZRH', 'MIL', 280, 190, true, true, 'Gotthard Tunnel'],
        ['LYS', 'MIL', 440, 280, true, true, 'Frejus Tunnel'],
        ['LYS', 'BCN', 640, 380, true, true, null],
        ['MIL', 'ROM', 575, 330, true, true, null],
        ['VIE', 'ROM', 1120, 660, true, true, null],
    ];

    /**
     * Loads the network into $graph, and merges with existing data.
     */
    public static function load(GraphStoreInterface $graph): Loaded
    {
        return GraphSourceLoader::load(new self(), $graph);
    }

    public function nodeCount(): int
    {
        return count(self::NODES);
    }

    public function edgeCount(): int
    {
        return count(self::EDGES);
    }

    public function nodes(): Node\Nodes
    {
        return Node\Nodes::fromArray(self::NODES);
    }

    public function edges(): iterable
    {
        foreach (self::EDGES as [$from, $to, $km, $minutes, $toll, $open, $via]) {
            yield Edge\Edge::of(new Node\Node(Id\NodeId::of($from)), new Node\Node(Id\NodeId::of($to))) => Props\EdgeProps::of([
                'distanceKm' => $km,
                'minutes' => $minutes,
                'toll' => $toll,
                'open' => $open,
                'updatedAt' => time(),
                ...(null === $via ? [] : ['via' => $via]),
            ]);
        }
    }

    /**
     * A saved path with props.
     */
    public function paths(): iterable
    {
        yield new Path\PathWithProps(
            Id\PathId::of('grand-tour'),
            Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']),
            Props\Props::of(['name' => 'Grand tour', 'owner' => 'sam', 'tags' => ['holiday', 'summer']]),
        );
    }

    public function pairs(int $count, int $hops): array
    {
        $out = [];
        foreach (self::EDGES as [$from, $to]) {
            $out[$from][] = $to;
        }

        return Bench\RandomWalk::pairs($out, 1, $count, $hops);
    }

    /**
     * A filter for routes without tolls or closures: only open, toll-free
     * edges, and no closed nodes.
     */
    public static function passable(): Filter\PathFilter
    {
        return new Filter\PathFilter(
            edges: [Filter\Condition::eq('open', true), Filter\Condition::ne('toll', true)],
            nodes: [Filter\Condition::ne('closed', true)],
        );
    }
}
