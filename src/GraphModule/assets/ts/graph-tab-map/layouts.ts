/**
 * @file
 * The layouts of the map, by the name of the layout (GraphMapLayout).
 */

import type { MapGraph } from './types';

// The library's browser build, loaded before the map's script (GraphMap).
const { layout, layoutForceAtlas2: forceAtlas2 } = window.graphologyLibrary;

// The layouts (GraphMapLayout), each laying out the whole graph again: ForceAtlas2 from where the graph's nodes are,
// so what was drawn moves little; the others from scratch. (graphology-library 0.8.0's browser build has no plain
// force layout: its layoutForce is its layout.)
export const LAYOUTS: Record<string, (graph: MapGraph) => void> = {
  forceatlas2: (graph) =>
    forceAtlas2.assign(graph, {
      iterations: 300,
      settings: { ...forceAtlas2.inferSettings(graph), barnesHutOptimize: graph.order > 200 },
    }),
  clusters: (graph) =>
    forceAtlas2.assign(graph, {
      iterations: 300,
      settings: { ...forceAtlas2.inferSettings(graph), linLogMode: true, barnesHutOptimize: graph.order > 200 },
    }),
  kinds: (graph) => layout.circlepack.assign(graph, { hierarchyAttributes: ['kind'] }),
  circle: (graph) => layout.circular.assign(graph),
};
