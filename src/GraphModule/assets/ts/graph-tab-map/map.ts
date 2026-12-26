/**
 * @file
 * The map of one Graph tab: the graph, the renderer, the controls and the keys.
 */

import { press, shortcut, typing, ZOOM_IN, ZOOM_OUT } from './keys';
import { badge, KINDS, kindLabel } from './kinds';
import { LAYOUTS } from './layouts';
import { drawHover, readTheme, type Theme } from './theme';
import type { EdgeAttributes, MapData, MapGraph, MapSigma, NodeAttributes, Point } from './types';

// The libraries' browser builds, loaded before the map's script (GraphMap).
const { graphology: Graph, Sigma } = window;
const { createEdgeArrowProgram } = Sigma.rendering;

// How far from a node's edge, in pixels, the pointer still points at the node.
const HIT = 12;

/**
 * A number from a string (FNV-1a): where a node starts, so the same graph is laid out the same way each time.
 */
function hash(text: string) {
  let h = 0x811c9dc5;
  for (let i = 0; i < text.length; i++) {
    h = Math.imul(h ^ text.charCodeAt(i), 0x01000193);
  }

  return h >>> 0;
}

/**
 * A map: the graph around the node of the page, Sigma drawing the graph, and the controls around the canvas.
 */
export class GraphMap {
  // The map's elements (graph-tab-map.html.twig).
  #root: HTMLElement;

  #canvas: HTMLElement;

  #status: HTMLElement;

  #hint: HTMLElement;

  #uses: HTMLInputElement;

  #usedBy: HTMLInputElement;

  #step: HTMLInputElement;

  // Expand, or null where the settings disable Expand: a node clicked still expands the map around the node.
  #expand: HTMLButtonElement | null;

  #focusButton: HTMLButtonElement;

  #fit: HTMLButtonElement;

  #reset: HTMLButtonElement;

  #fullscreen: HTMLButtonElement;

  #took: HTMLElement;

  #selection: HTMLElement;

  #legend: HTMLElement;

  // The settings (GraphMap).
  #hops: number;

  #maxHops: number;

  #maxNodes: number;

  #layout: (graph: MapGraph) => void;

  // Whether a node's graph opens in place, with htmx, and what soft navigation swaps: the page canvas, which has the
  // map.
  #softNavigation: boolean;

  #page: string;

  #graph = new Graph<NodeAttributes, EdgeAttributes>({ type: 'directed', multi: false });

  #renderer: MapSigma;

  #theme: Theme;

  // The node of the page: another node's, after the node's graph opens in place.
  #subject: string;

  // The revision state whose edges the map follows (past, current or future). This is the state of the tab, and
  // changes when the revision control swaps the tab.
  #revision: string;

  // How many hops out from each node the map has been expanded, starting with the subject.
  #expanded = new Map<string, number>();

  #hovered: string | null = null;

  #selected: string | null = null;

  // The request in flight for the map, which a node's graph opened in place, or the map drawn again, cancels.
  #pending: AbortController | null = null;

  // The node's graph page soft navigation is opening, { url }: another node clicked opens another.
  #opening: { url: string } | null = null;

  #truncated = false;

  // Where the pointer last was, and the frame that finds the node there: one search a frame, however often the
  // pointer moves.
  #pointer: Point | null = null;

  #pointerFrame = 0;

  // The frame that reads the colours again, after the colour scheme changes.
  #themeFrame = 0;

  constructor(root: HTMLElement) {
    // The template has each element, but for Expand.
    const element = <T extends HTMLElement | null = HTMLElement>(name: string) =>
      root.querySelector(`[data-graph-map-${name}]`) as T;
    this.#root = root;
    this.#canvas = element('canvas');
    this.#status = root.querySelector('.graph-map__status') as HTMLElement;
    this.#hint = element('hint');
    this.#uses = element<HTMLInputElement>('uses');
    this.#usedBy = element<HTMLInputElement>('used-by');
    this.#step = element<HTMLInputElement>('step');
    this.#expand = element<HTMLButtonElement | null>('expand');
    this.#focusButton = element<HTMLButtonElement>('focus');
    this.#fit = element<HTMLButtonElement>('fit');
    this.#reset = element<HTMLButtonElement>('reset');
    this.#fullscreen = element<HTMLButtonElement>('fullscreen');
    this.#took = element('took');
    this.#selection = element('selection');
    this.#legend = element('legend');

    this.#subject = root.dataset.subject as string;
    this.#revision = root.dataset.revision || 'current';
    this.#hops = Number(root.dataset.hops);
    this.#maxHops = Number(root.dataset.maxHops);
    this.#maxNodes = Number(root.dataset.maxNodes);
    this.#layout = LAYOUTS[root.dataset.layout as string] ?? LAYOUTS.forceatlas2;
    this.#softNavigation = root.hasAttribute('data-soft-navigation') && window.htmx !== undefined;
    this.#page = root.dataset.hxTarget as string;
    this.#expanded.set(this.#subject, 0);

    this.#theme = readTheme(root, this.#canvas, this.#legend);
    this.#renderer = new Sigma(this.#graph, this.#canvas, {
      defaultEdgeType: 'arrow',
      // Heads big enough to see zoomed out: Sigma's are 2.5 times as long as the edge is thick, and twice as wide.
      edgeProgramClasses: { arrow: createEdgeArrowProgram({ lengthToThicknessRatio: 6, widenessToThicknessRatio: 5 }) },
      labelColor: { color: this.#theme.text },
      labelFont: this.#theme.font,
      labelSize: 13,
      labelDensity: 0.6,
      labelRenderedSizeThreshold: 7,
      defaultDrawNodeHover: drawHover(this.#theme),
      zIndex: true,
      nodeReducer: (node, data) => this.#reduceNode(node, data),
      edgeReducer: (edge, data) => this.#reduceEdge(edge, data),
    });
  }

  /**
   * Draws the map around the node of the page, and listens to the pointer, the controls, the keys, the page and the
   * colour scheme.
   */
  start() {
    this.#bindPointer();
    this.#bindControls();
    this.#bindKeys();
    this.#bindSoftNavigation();
    this.#bindTheme();
    this.#load(this.#subject, this.#hops);
  }

  // Drawing.

  /**
   * What the map is highlighting: the node under the pointer, or else the one selected.
   */
  #focus() {
    return this.#hovered ?? this.#selected;
  }

  /**
   * A node in the node's kind's colour; faded, and without the node's label, when not near the node in focus.
   */
  #reduceNode(node: string, data: NodeAttributes) {
    const colors = this.#theme.kinds[data.kind] ?? this.#theme.kinds.other;
    const focused = this.#focus();
    if (focused !== null && node !== focused && !this.#graph.areNeighbors(node, focused)) {
      return { ...data, color: colors.faded, label: '', zIndex: 0 };
    }

    return {
      ...data,
      color: colors.color,
      highlighted: node === this.#selected || node === this.#hovered,
      zIndex: node === focused ? 2 : 1,
    };
  }

  /**
   * An edge in the canvas's colour: in the text's colour when the edge is the node in focus's, faded when not.
   */
  #reduceEdge(edge: string, data: EdgeAttributes) {
    const focused = this.#focus();
    if (focused === null) {
      return { ...data, color: this.#theme.edge, size: 1.5, zIndex: 1 };
    }
    if (!this.#graph.hasExtremity(edge, focused)) {
      return { ...data, color: this.#theme.fadedEdge, size: 1.5, zIndex: 0 };
    }

    return { ...data, color: this.#theme.text, size: 2, zIndex: 1 };
  }

  /**
   * The legend: the kinds on the map, each a badge of the kind's colour.
   */
  #drawLegend() {
    const present = new Set(this.#graph.mapNodes((_node, attributes) => attributes.kind));
    this.#legend.replaceChildren(
      ...KINDS.filter((kind) => present.has(kind)).map((kind) => {
        const item = document.createElement('li');
        item.append(badge(kind, kindLabel(kind)));

        return item;
      }),
    );
  }

  /**
   * The selected node's panel: what the node is, how far the map is expanded around the node, and the node's links.
   */
  #drawSelection() {
    const node = this.#selected;
    if (node === null || !this.#graph.hasNode(node)) {
      this.#selection.hidden = true;
      return;
    }
    const attributes = this.#graph.getNodeAttributes(node);
    const title = document.createElement('strong');
    title.textContent = attributes.label;
    const what = document.createElement('span');
    what.textContent = [
      attributes.typeLabel,
      Drupal.formatPlural(this.#expanded.get(node) ?? 0, 'expanded 1 hop around it', 'expanded @count hops around it'),
    ]
      .filter(Boolean)
      .join(' · ');
    const pairs: [string | null, string][] = [
      [attributes.graph, Drupal.t('Open its graph')],
      [attributes.url, Drupal.t('View')],
    ];
    const links = pairs
      .filter(([href]) => href && node !== this.#subject)
      .map(([href, text]) => {
        const link = document.createElement('a');
        link.href = href as string;
        link.textContent = text;
        return link;
      });
    this.#selection.replaceChildren(title, what, ...links);
    this.#selection.hidden = false;
  }

  /**
   * The status: what the last request showed, and how big the map is.
   */
  #report(text: string) {
    this.#status.textContent = [
      text,
      `${Drupal.formatPlural(this.#graph.order, '1 node', '@count nodes')}, ${Drupal.formatPlural(this.#graph.size, '1 reference', '@count references')}`,
      ...(this.#truncated ? [Drupal.t('stopped at @max nodes', { '@max': this.#maxNodes })] : []),
    ].join('; ');
    this.#status.classList.toggle('graph-map__status--warning', this.#truncated);
  }

  /**
   * How long the last request took, as the sections' totals say; none when profiling is disabled.
   */
  #reportTook(data: MapData) {
    const took = data.took ?? null;
    this.#took.hidden = took === null;
    if (took !== null) {
      const ms = Number(took).toFixed(2);
      this.#took.textContent = data.connection
        ? Drupal.t('Took @ms ms on the @connection connection', { '@ms': ms, '@connection': data.connection })
        : Drupal.t('Took @ms ms', { '@ms': ms });
    }
  }

  /**
   * Expand can be pressed while no request is in flight, until the map is as far out around the node of the page as
   * the endpoint goes.
   */
  #updateExpand() {
    if (this.#expand !== null) {
      this.#expand.disabled = this.#pending !== null || (this.#expanded.get(this.#subject) ?? 0) >= this.#maxHops;
    }
  }

  // The graph.

  /**
   * Expands the map around a node, to this many hops out from the node, unless a request is in flight; or, to replace
   * the map, cancels any request in flight and draws the map around the node, letting go of what is not in the node's
   * neighborhood.
   */
  async #load(node: string, hops: number, { replace = false } = {}) {
    if (this.#pending !== null) {
      if (!replace) {
        return;
      }
      this.#pending.abort();
    }
    const controller = new AbortController();
    this.#pending = controller;
    this.#updateExpand();
    const label = this.#graph.hasNode(node) ? this.#graph.getNodeAttribute(node, 'label') : '';
    const around = node !== this.#subject && label !== '';
    this.#status.classList.remove('graph-map__status--warning');
    this.#status.textContent = around
      ? Drupal.formatPlural(hops, 'Loading 1 hop around !label…', 'Loading @count hops around !label…', {
          '!label': label,
        })
      : Drupal.formatPlural(hops, 'Loading 1 hop…', 'Loading @count hops…');
    try {
      const data = await this.#request(node, hops, controller.signal);
      this.#reportTook(data);
      const first = replace || this.#graph.order === 0;
      this.#expanded.set(node, data.hops);
      this.#truncated = data.truncated;
      const gone = replace && this.#graph.order > 0 ? this.#keepOnly(data) : 0;
      const added = this.#merge(data, gone > 0);
      this.#drawLegend();
      this.#drawSelection();
      this.#renderer.refresh();
      // At first, or around another node, on the node of the page; after, the whole map.
      if (first) {
        this.#focusOnSubject();
      } else {
        this.#renderer.getCamera().animatedReset({ duration: 300 });
      }
      const where = around
        ? Drupal.formatPlural(data.hops, '1 hop around !label', '@count hops around !label', { '!label': label })
        : Drupal.formatPlural(data.hops, '1 hop', '@count hops');
      if (first) {
        this.#report(where);
      } else if (added === 0) {
        this.#report(Drupal.t('!where: nothing more', { '!where': where }));
      } else {
        this.#report(Drupal.t('!where: @added more', { '!where': where, '@added': added }));
      }
    } catch (error) {
      // Cancelled for the map around another node, or drawn again, which reports for itself.
      if (controller.signal.aborted) {
        return;
      }
      const message = (error as Error).message;
      this.#status.textContent = Drupal.t('The map could not be loaded: !error', { '!error': message });
      this.#status.classList.add('graph-map__status--warning');
    } finally {
      if (this.#pending === controller) {
        this.#pending = null;
        this.#updateExpand();
      }
    }
  }

  /**
   * A node's neighborhood, this many hops out, by the references ticked.
   */
  async #request(node: string, hops: number, signal: AbortSignal): Promise<MapData> {
    const endpoint = this.#root.dataset.endpoint as string;
    const url = new URL(endpoint.replace('__ID__', encodeURIComponent(node)), window.location.href);
    url.searchParams.set('hops', String(hops));
    url.searchParams.set('uses', this.#uses.checked ? '1' : '0');
    url.searchParams.set('used_by', this.#usedBy.checked ? '1' : '0');
    url.searchParams.set('revision', this.#revision);
    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal });
    if (!response.ok) {
      throw new Error(`${response.status} ${response.statusText}`);
    }

    return response.json();
  }

  /**
   * Lets go of what is not in a neighborhood, for the map around another node: the nodes and edges on both maps stay
   * where they are.
   *
   * The nodes and edges are let go from a copy of the graph, which Sigma then draws: Sigma draws the whole graph again
   * for each node or edge let go from the graph Sigma draws.
   *
   * @return {number}
   *   How many nodes were let go.
   */
  #keepOnly(data: MapData) {
    const nodes = new Set(data.nodes.map((node) => node.id));
    const edges = new Set(data.edges.map((edge) => `${edge.from}\n${edge.to}`));
    const graph = this.#graph.copy();
    const gone = graph.filterNodes((node) => !nodes.has(node));
    gone.forEach((node) => {
      graph.dropNode(node);
    });
    graph
      .filterEdges((_edge, _attributes, from, to) => !edges.has(`${from}\n${to}`))
      .forEach((edge) => {
        graph.dropEdge(edge);
      });
    // The reducers ask the graph about the node in focus, which must still be on the map.
    if (this.#hovered !== null && !graph.hasNode(this.#hovered)) {
      this.#hovered = null;
    }
    if (this.#selected !== null && !graph.hasNode(this.#selected)) {
      this.#selected = null;
    }
    this.#graph = graph;
    this.#renderer.setGraph(graph);

    return gone.length;
  }

  /**
   * Merges a neighborhood into the map: a new node starts beside an already drawn node the new node is linked to, so
   * the layout grows outwards, and then the whole is laid out again from the current positions, when a node was added,
   * or when told to (after nodes were let go).
   *
   * @return {number}
   *   How many nodes were added.
   */
  #merge(data: MapData, relayout = false) {
    const graph = this.#graph;
    // Each node's neighbors in the neighborhood, in the order of the neighborhood's edges.
    const neighbors = new Map<string, string[]>();
    const link = (from: string, to: string) => {
      const list = neighbors.get(from);
      if (list === undefined) {
        neighbors.set(from, [to]);
      } else {
        list.push(to);
      }
    };
    for (const edge of data.edges) {
      link(edge.from, edge.to);
      link(edge.to, edge.from);
    }

    let added = 0;
    for (const node of data.nodes) {
      const attributes = {
        label: node.label || node.id,
        typeLabel: node.type,
        kind: node.kind,
        url: node.url,
        graph: node.graph,
      };
      if (graph.hasNode(node.id)) {
        graph.mergeNodeAttributes(node.id, attributes);
        continue;
      }
      const near = neighbors.get(node.id)?.find((neighbor) => graph.hasNode(neighbor));
      const anchor = near === undefined ? null : graph.getNodeAttributes(near);
      const angle = (hash(node.id) / 0xffffffff) * Math.PI * 2;
      const radius = anchor ? 1 : node.hops * 10;
      graph.addNode(node.id, {
        ...attributes,
        x: (anchor?.x ?? 0) + Math.cos(angle) * radius,
        y: (anchor?.y ?? 0) + Math.sin(angle) * radius,
      });
      added++;
    }
    for (const edge of data.edges) {
      if (!graph.hasEdge(edge.from, edge.to) && graph.hasNode(edge.from) && graph.hasNode(edge.to)) {
        graph.addEdge(edge.from, edge.to, { relation: edge.relation, field: edge.field });
      }
    }

    // Bigger by how many nodes a node is linked to; the subject biggest, the subject's label always shown. All at once,
    // so Sigma hears of one change, not one a node. No hint of which attributes changed: with the hint, Sigma skips
    // indexing the nodes, and fails on a node added since Sigma last drew.
    const subject = this.#subject;
    graph.updateEachNodeAttributes((node, current) => ({
      ...current,
      size: node === subject ? 14 : Math.min(12, 4 + Math.sqrt(graph.degree(node)) * 1.5),
      forceLabel: node === subject,
    }));

    if (added > 0 || relayout) {
      this.#layout(graph);
    }

    return added;
  }

  // Focus and selection.

  /**
   * The node nearest the pointer, within HIT pixels of the node's edge, or null: a node is easier to point at than
   * the node's disc.
   */
  #nodeAt({ x, y }: Point): string | null {
    let nearest: string | null = null;
    let nearestDistance = Infinity;
    this.#graph.forEachNode((node, attributes) => {
      const at = this.#renderer.graphToViewport(attributes);
      const radius = this.#renderer.scaleSize(this.#renderer.getNodeDisplayData(node)?.size ?? 0);
      const distance = Math.hypot(at.x - x, at.y - y) - radius;
      if (distance <= HIT && distance < nearestDistance) {
        nearest = node;
        nearestDistance = distance;
      }
    });

    return nearest;
  }

  /**
   * The pointer moved over the canvas: the node there is found at the next frame.
   */
  #pointAt(event: PointerEvent) {
    this.#pointer = { x: event.clientX, y: event.clientY };
    if (this.#pointerFrame === 0) {
      this.#pointerFrame = requestAnimationFrame(() => {
        this.#pointerFrame = 0;
        if (this.#pointer !== null) {
          const box = this.#canvas.getBoundingClientRect();
          this.#hover(this.#nodeAt({ x: this.#pointer.x - box.left, y: this.#pointer.y - box.top }));
        }
      });
    }
  }

  #hover(node: string | null) {
    if (node !== this.#hovered) {
      this.#hovered = node;
      this.#canvas.style.cursor = node === null ? '' : 'pointer';
      this.#renderer.refresh({ skipIndexation: true });
    }
  }

  /**
   * Selects a node, or none: the node is highlighted with what the node is linked to, and the node's panel shown.
   */
  #select(node: string | null) {
    this.#selected = node;
    this.#drawSelection();
    this.#renderer.refresh({ skipIndexation: true });
  }

  /**
   * Selects the node of the page, and frames the node and what the node is linked to.
   */
  #focusOnSubject() {
    const subject = this.#subject;
    if (!this.#graph.hasNode(subject)) {
      return;
    }
    this.#select(subject);
    // The camera is in the framed graph's coordinates, where ratio 1 shows the whole graph: the box around the node
    // and the node's neighbors, with a margin.
    const points = [subject, ...this.#graph.neighbors(subject)].map(
      (node) => this.#renderer.getNodeDisplayData(node) as Point,
    );
    const xs = points.map((point) => point.x);
    const ys = points.map((point) => point.y);
    const [minX, maxX, minY, maxY] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
    this.#renderer.getCamera().animate(
      {
        x: (minX + maxX) / 2,
        y: (minY + maxY) / 2,
        ratio: Math.min(1, Math.max(0.15, Math.max(maxX - minX, maxY - minY) * 1.4)),
      },
      { duration: 400 },
    );
  }

  // What the user does.

  /**
   * Clicking a node selects the node and expands the map around the node; with Ctrl or Cmd, opens the node's own
   * graph instead. Clicking the background lets go of the selection.
   */
  #click(node: string | null, original: MouseEvent | TouchEvent) {
    if (node === null) {
      this.#select(null);
    } else if (original.metaKey || original.ctrlKey) {
      this.#open(node);
    } else {
      this.#select(node);
      this.#expandAround(node);
    }
  }

  /**
   * Expands the map around a node by the hops per expand.
   */
  #expandAround(node: string) {
    const by = Math.max(1, Number(this.#step.value) || 1);
    this.#load(node, Math.min(this.#maxHops, (this.#expanded.get(node) ?? 0) + by));
  }

  /**
   * Lets go of the expansions, the hover and the selection, for the map drawn again, or around another node.
   */
  #forget() {
    this.#expanded.clear();
    this.#expanded.set(this.#subject, 0);
    // The node hovered may be let go: the pointer's next move finds the node under the pointer again.
    this.#hovered = null;
    this.#canvas.style.cursor = '';
    this.#selected = null;
    this.#truncated = false;
    this.#drawSelection();
  }

  /**
   * Draws the map again from nothing, this many hops around the node of the page, cancelling any request in flight:
   * the expansions around other nodes are let go.
   */
  #redraw(hops: number) {
    this.#graph.clear();
    this.#forget();
    this.#load(this.#subject, hops, { replace: true });
  }

  /**
   * Back to how the map was when the page loaded: the first hops around the node of the page, and the hops per expand
   * the settings say.
   */
  #resetMap() {
    this.#uses.checked = true;
    this.#usedBy.checked = true;
    this.#step.value = this.#root.dataset.expand as string;
    this.#redraw(this.#hops);
  }

  /**
   * The map around another node, the node of the page now: the hops shown at first around the node, as the node's
   * own graph has.
   */
  #rebase(node: string) {
    this.#subject = node;
    this.#forget();
    this.#load(node, this.#hops, { replace: true });
  }

  /**
   * Opens a node's own graph: in place with soft navigation, the map redrawn around the node while htmx gets the
   * node's graph page and swaps the page around the map; else, or where the page has no page canvas around the map,
   * as a new page.
   */
  #open(node: string) {
    const url = this.#graph.getNodeAttribute(node, 'graph') as string;
    if (!this.#softNavigation || !document.querySelector(this.#page)?.contains(this.#root)) {
      window.location.assign(url);
      return;
    }
    const request = { url };
    this.#opening = request;
    // What has the focus in the map has the focus again, where htmx cannot keep the focus while keeping the map (no
    // moveBefore()).
    const active = document.activeElement as HTMLElement | null;
    const focused = this.#root.contains(active) ? active : null;
    this.#rebase(node);
    (window.htmx as Htmx)
      .ajax('GET', url, { source: this.#root })
      .then(() => {
        if (focused !== null && document.activeElement !== focused) {
          focused.focus({ preventScroll: true });
        }
      })
      // A request that fails loads as a new page; one cancelled for another node's page (hx-sync) is let go.
      .catch(() => {
        if (this.#opening === request) {
          window.location.assign(url);
        }
      });
  }

  /**
   * Makes the map follow the data-graph-map-next element of a page.
   *
   * The map takes the node and the revision state of the page, and draws the map again when the state changed. The
   * map also takes the label of the Focus button, because htmx does not update the label of a map that is kept.
   */
  follow(next: HTMLElement) {
    const revision = next.dataset.revision || 'current';
    if (revision !== this.#revision) {
      this.#revision = revision;
      this.#root.dataset.revision = revision;
      if (next.dataset.subject === this.#subject) {
        this.#redraw(this.#expanded.get(this.#subject) || this.#hops);
      }
    }
    if (next.dataset.subject !== this.#subject) {
      this.#rebase(next.dataset.subject as string);
    }
    this.#root.dataset.subject = this.#subject;
    this.#focusButton.title = next.dataset.focus as string;
    (this.#focusButton.querySelector('.graph-map__text') as HTMLElement).textContent = next.dataset.focus as string;
  }

  // Listeners.

  #bindPointer() {
    const renderer = this.#renderer;
    // Sigma finds the node under the pointer on each move of the mouse by reading a pixel back from the GPU, which
    // waits for the GPU to finish drawing. The map finds the node itself (#nodeAt), near the node's disc as well as on
    // the disc, so Sigma's search is let go. Sigma's listener is Sigma's own (sigma 3.0.3, GraphMap's): a Sigma
    // without the listener keeps Sigma's search, and the map works as before.
    const listeners = (renderer as unknown as { activeListeners?: { handleMove?: unknown } }).activeListeners;
    const sigmaMove = listeners?.handleMove;
    if (typeof sigmaMove === 'function') {
      renderer.getMouseCaptor().removeListener('mousemove', sigmaMove as () => void);
    }
    // The pointer over the canvas alone: Sigma's moveBody is each move of the mouse anywhere on the page.
    this.#canvas.addEventListener('pointermove', (event) => this.#pointAt(event));
    this.#canvas.addEventListener('pointerleave', () => {
      cancelAnimationFrame(this.#pointerFrame);
      this.#pointerFrame = 0;
      this.#pointer = null;
      this.#hover(null);
    });
    // Sigma's clicks are on a node's disc alone: these are near the disc too.
    renderer.on('clickNode', ({ event }) => this.#click(this.#nodeAt(event), event.original));
    renderer.on('clickStage', ({ event }) => this.#click(this.#nodeAt(event), event.original));
    // A click on the canvas gives the map the focus, as tabbing to the canvas does: Sigma's canvases are inside.
    this.#canvas.addEventListener('pointerdown', () => this.#canvas.focus({ preventScroll: true }));
    // The canvas is resizable, and fills the screen in fullscreen: drawn again at the canvas's new size.
    new ResizeObserver(() => {
      renderer.resize();
      renderer.refresh({ skipIndexation: true });
    }).observe(this.#canvas);
  }

  #bindControls() {
    this.#expand?.addEventListener('click', () => this.#expandAround(this.#subject));
    this.#fit.addEventListener('click', () => this.#renderer.getCamera().animatedReset({ duration: 300 }));
    this.#focusButton.addEventListener('click', () => this.#focusOnSubject());
    this.#reset.addEventListener('click', () => this.#resetMap());
    // What the map follows has changed: the same hops around the node of the page, by the references now ticked.
    for (const toggle of [this.#uses, this.#usedBy]) {
      toggle.addEventListener('change', () => this.#redraw(this.#expanded.get(this.#subject) || this.#hops));
    }
    // The whole map, toolbar and all, fills the screen; Escape, or the button again, leaves. Only where the browser
    // allows the gesture.
    if (document.fullscreenEnabled) {
      const fullscreen = this.#fullscreen;
      fullscreen.hidden = false;
      fullscreen.addEventListener('click', () =>
        document.fullscreenElement === this.#root ? document.exitFullscreen() : this.#root.requestFullscreen(),
      );
      this.#root.addEventListener('fullscreenchange', () => {
        const enabled = document.fullscreenElement === this.#root;
        const label = enabled ? Drupal.t('Exit fullscreen') : Drupal.t('Fullscreen');
        (fullscreen.querySelector('.graph-map__text') as HTMLElement).textContent = label;
        fullscreen.title = label;
        fullscreen.setAttribute('aria-pressed', String(enabled));
      });
    }
  }

  /**
   * Each control's keys: shown on the control, and pressing the control (a button, or the input in a label) where
   * the key is not typing; the zoom's keys; and ? for the keys.
   */
  #bindKeys() {
    const controls = new Map<string, () => void>();
    for (const element of this.#root.querySelectorAll<HTMLElement>('[data-graph-map-key]')) {
      const keys = (element.dataset.graphMapKey as string).split(' ');
      const control =
        element instanceof HTMLButtonElement ? element : (element.querySelector('input') as HTMLInputElement);
      const { text, aria } = shortcut(keys);
      (element.querySelector('.graph-map__key') as HTMLElement).textContent = text;
      control.setAttribute('aria-keyshortcuts', aria);
      for (const key of keys) {
        controls.set(key, () => press(control, key));
      }
    }
    const camera = this.#renderer.getCamera();
    for (const key of ZOOM_IN) {
      controls.set(key, () => camera.animatedZoom({ duration: 200 }));
    }
    for (const key of ZOOM_OUT) {
      controls.set(key, () => camera.animatedUnzoom({ duration: 200 }));
    }
    // ? shows the controls' keys, and buttons their labels where buttons show icons alone; ? again hides them.
    const showKeys = (shown: boolean) => this.#root.classList.toggle('graph-map--keys', shown);
    controls.set('?', () => showKeys(!this.#root.classList.contains('graph-map--keys')));
    this.#canvas.setAttribute('aria-keyshortcuts', [...ZOOM_IN, ...ZOOM_OUT, '?'].join(' '));
    this.#drawHint();
    // The keys are hidden again when the map loses the focus.
    this.#root.addEventListener('focusout', (event) => {
      if (!this.#root.contains(event.relatedTarget as Node | null)) {
        showKeys(false);
      }
    });
    // A key alone, Shift aside, where the key is not typing: with Ctrl, Cmd or Alt the key is the browser's (Cmd+=
    // zooms the page).
    this.#root.addEventListener('keydown', (event) => {
      // Escape hides the keys, where they are shown; in fullscreen, the browser's Escape leaves fullscreen first.
      if (event.key === 'Escape' && this.#root.classList.contains('graph-map--keys')) {
        showKeys(false);
        return;
      }
      const action = controls.get(event.key.toLowerCase());
      if (!action || event.ctrlKey || event.metaKey || event.altKey || typing(event.target)) {
        return;
      }
      event.preventDefault();
      action();
    });
  }

  /**
   * Where there is a pointer that hovers, so most likely a keyboard: the hint for ? and the zoom's keys, which no
   * control shows. Each placeholder is a key, wherever the translation puts the placeholder.
   */
  #drawHint() {
    if (!window.matchMedia('(hover: hover)').matches) {
      return;
    }
    const keys: Record<string, string> = { '@help': '?', '@in': '+', '@out': '−' };
    this.#hint.replaceChildren(
      ...Drupal.t('Click the map, then @help for its keys; @in and @out zoom')
        .split(/(@help|@in|@out)/)
        .map((part) => {
          if (!Object.hasOwn(keys, part)) {
            return part;
          }
          const key = document.createElement('kbd');
          key.textContent = keys[part];
          return key;
        }),
    );
    this.#hint.hidden = false;
  }

  #bindSoftNavigation() {
    if (!this.#softNavigation) {
      return;
    }
    // Going back or forward loads the page, as a page swapped back in could not restore the map: history is htmx 4's
    // setting, and the others htmx 2's, which keep no copy of a page and load the page instead.
    Object.assign((window.htmx as Htmx).config, { history: 'reload', historyCacheSize: 0, refreshOnHistoryMiss: true });
  }

  /**
   * The colour scheme: Gin's, a class on <html>, or the system's. The colours are read again once a frame at most,
   * and the map drawn again only when a colour changed: <html>'s style also changes for what is not a colour (core's
   * displace sets the toolbar's offsets there).
   */
  #bindTheme() {
    const retheme = () => {
      if (this.#themeFrame !== 0) {
        return;
      }
      this.#themeFrame = requestAnimationFrame(() => {
        this.#themeFrame = 0;
        const theme = readTheme(this.#root, this.#canvas, this.#legend);
        if (JSON.stringify(theme) === JSON.stringify(this.#theme)) {
          return;
        }
        this.#theme = theme;
        this.#renderer.setSettings({
          labelColor: { color: theme.text },
          labelFont: theme.font,
          defaultDrawNodeHover: drawHover(theme),
        });
      });
    };
    new MutationObserver(retheme).observe(document.documentElement, {
      attributes: true,
      attributeFilter: ['class', 'data-gin-theme', 'style'],
    });
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', retheme);
  }
}
