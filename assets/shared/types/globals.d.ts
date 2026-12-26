/**
 * @file
 * The globals that the scripts of the Drupal modules read: Drupal core's, and the libraries that a page loads before a
 * script. Each library's types come from the library's package, at the version that the page loads.
 */

/**
 * A Drupal behavior.
 */
interface DrupalBehavior {
  attach(context: Document | HTMLElement, settings?: unknown): void;
  detach?(context: Document | HTMLElement, settings?: unknown, trigger?: string): void;
}

/**
 * The part of Drupal core's Drupal object that the scripts use.
 */
declare const Drupal: {
  behaviors: Record<string, DrupalBehavior>;
  t(text: string, args?: Record<string, string | number>, options?: { context?: string }): string;
  formatPlural(
    count: number,
    singular: string,
    plural: string,
    args?: Record<string, string | number>,
    options?: { context?: string },
  ): string;
  announce(text: string, priority?: 'polite' | 'assertive'): void;
};

/**
 * Drupal core's once(): the elements that match the selector and that the id has not marked yet.
 */
declare function once<T extends Element = HTMLElement>(id: string, selector: string, context?: Document | Element): T[];

/**
 * SortableJS (core/sortable).
 */
declare const Sortable: typeof import('sortablejs');

/**
 * The part of htmx (core/htmx) that the scripts use. Drupal 11 has htmx 2 and Drupal 12 has htmx 4, so the settings
 * of both are here.
 */
interface Htmx {
  ajax(verb: string, path: string, context: { source: Element }): Promise<void>;
  config: {
    history?: boolean | 'reload';
    historyCacheSize?: number;
    refreshOnHistoryMiss?: boolean;
  };
}

interface Window {
  htmx?: Htmx;
  TomSelect: typeof import('tom-select').default;
  graphology: typeof import('graphology').default;
  Sigma: typeof import('sigma').default & { rendering: typeof import('sigma/rendering') };
  // The types of graphology-library leave out the function that the ForceAtlas2 layout is.
  graphologyLibrary: Omit<typeof import('graphology-library/browser'), 'layoutForceAtlas2'> & {
    layoutForceAtlas2: typeof import('graphology-layout-forceatlas2').default;
  };
}

interface Navigator {
  userAgentData?: { platform: string };
}

/**
 * Tom Select, which the graph/tom-select library loads.
 */
type TomSelect = import('tom-select').default;

/**
 * A list that SortableJS made sortable.
 */
type Sortable = InstanceType<typeof import('sortablejs')>;
