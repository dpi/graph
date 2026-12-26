/**
 * @file
 * The kinds of node, and the label and the badge of a kind.
 */

// The kinds of node (GraphEntities::kind()), in the legend's order.
export const KINDS = ['content', 'embedded', 'config', 'file', 'remote', 'url', 'front', 'structure', 'other'];

/**
 * A kind's name, as the legend shows the kind.
 */
export function kindLabel(kind: string) {
  switch (kind) {
    case 'content':
      return Drupal.t('Content');
    case 'embedded':
      return Drupal.t('Embedded');
    case 'config':
      return Drupal.t('Configuration');
    case 'file':
      return Drupal.t('File');
    case 'remote':
      return Drupal.t('Remote');
    case 'url':
      return Drupal.t('URL');
    case 'front':
      return Drupal.t('Front page');
    case 'structure':
      return Drupal.t('Structure');
    default:
      return Drupal.t('Other');
  }
}

/**
 * A badge of a kind, as the Graph tab's badges are (graph-tab.css).
 */
export function badge(kind: string, text: string) {
  const element = document.createElement('span');
  element.className = `graph-badge graph-badge--${kind}`;
  element.dataset.kind = kind;
  element.textContent = text;

  return element;
}
