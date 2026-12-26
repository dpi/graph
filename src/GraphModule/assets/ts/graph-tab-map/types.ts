/**
 * @file
 * The types of the map's graph and of the data that the neighborhood endpoint returns.
 */

/**
 * The attributes of a node of the map. The map sets the size and the forced label after the node is added.
 */
export type NodeAttributes = {
  label: string;
  typeLabel: string;
  kind: string;
  url: string | null;
  graph: string | null;
  x: number;
  y: number;
  size?: number;
  forceLabel?: boolean;
};

export type EdgeAttributes = { relation: string; field: string };

export type MapGraph = import('graphology').default<NodeAttributes, EdgeAttributes>;

export type MapSigma = import('sigma').default<NodeAttributes, EdgeAttributes>;

/**
 * A node of a neighborhood, as the endpoint returns the node.
 */
export type MapNode = {
  id: string;
  label: string;
  type: string;
  kind: string;
  url: string | null;
  graph: string | null;
  hops: number;
};

/**
 * A neighborhood, as the endpoint returns the neighborhood.
 */
export type MapData = {
  hops: number;
  truncated: boolean;
  took?: number | string | null;
  connection?: string;
  nodes: MapNode[];
  edges: { from: string; to: string; relation: string; field: string }[];
};

export type Point = { x: number; y: number };
