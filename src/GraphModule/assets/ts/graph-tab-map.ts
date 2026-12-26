/**
 * @file
 * The map at the top of the Graph tab: the nodes around the entity, from the entity's neighborhood
 * (graph.neighborhood), drawn by Sigma. The map shows a few hops out at first, and each Expand asks for more, merging
 * what is new into what is drawn. Clicking a node expands the map around the node in the same way, and selects the
 * node: the node's links are under the map.
 *
 * Ctrl or Cmd and click on a node opens the node's graph. With soft navigation (data-soft-navigation, GraphMap), the
 * node's graph opens in place, by two requests at once: the map asks for the node's neighborhood, and redraws the map
 * around the node, keeping where the nodes on both maps are; htmx asks for the node's graph page, and swaps the page
 * around the map by the map's htmx attributes, keeping the map. The new page's data-graph-map-next element has the
 * page's node and Focus button label. A page without the map, or a request that fails, loads as a new page instead
 * (the server answers with HX-Redirect).
 *
 * The map follows the edges in the revision state of the tab (data-revision: past, current or future). The revision
 * control swaps the tab in place, and soft navigation keeps the map. The data-graph-map-next element of the new tab
 * has the new state, and the map then draws itself again in that state.
 *
 * Each control has a key, and + and - zoom, as a map's keys are: pressed alone, while the map has the focus (the
 * canvas, clicked or tabbed to, or a control). ? shows each control's key on the control, and ? again or Escape hides
 * the keys.
 *
 * Colours are read from the page, not set here: each kind of node is its badge's colour (graph-tab.css), and the
 * labels, edges and hover label are the canvas's (graph-tab-map.css). Both use light-dark(), so both are read again
 * when the colour scheme changes.
 *
 * Each string is written out in full where the string is translated, by Drupal.t or Drupal.formatPlural, for the
 * locale module to find. (A comment naming either with its parentheses is read as a string too.) The map sets text as
 * textContent, never as HTML, so text goes into a string as the text is (!label): an HTML-escaped @label would show a
 * label's & as &amp;.
 */

import { GraphMap } from './graph-tab-map/map';

// Each map drawn, by the map's element.
const maps = new WeakMap<Element, GraphMap>();

/**
 * Draws each map once: soft navigation keeps the map (hx-preserve), and core's htmx integration attaches behaviors
 * again to the page around the kept map.
 *
 * The behavior has no detach: core's htmx integration detaches behaviors from the element that asked for the new page,
 * which is the map, before each swap that keeps the map.
 *
 * @type {Drupal~behavior}
 */
Drupal.behaviors.graphMap = {
  attach(context) {
    once('graph-map', '[data-graph-map]', context).forEach((root) => {
      const map = new GraphMap(root);
      maps.set(root, map);
      map.start();
    });
    // The page opened in place has the node of the page beside the kept map.
    once('graph-map-next', '[data-graph-map-next]', context).forEach((next) => {
      const root = next.previousElementSibling as Element;
      if (maps.has(root)) {
        (maps.get(root) as GraphMap).follow(next);
      }
    });
  },
};
