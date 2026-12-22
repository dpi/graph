<?php

declare(strict_types=1);

namespace Drupal\graph\Display;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Link;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\Pinto as UiPinto;

/**
 * Displays graph nodes on the Graph tab and the map.
 *
 * For each node, the display covers whether the current user can view the node, the node label, link and operations,
 * the badge kind, and the path of a usage with field labels.
 *
 * Entities are loaded when first needed, or up front with preload(), with one load per entity type.
 *
 * @phpstan-type RenderArray array<string, mixed>
 * @phpstan-type EntityBundle array{entityType: string, bundle: string}
 *
 * @internal
 */
final class GraphEntities implements Bridge\Map\NodeVisibility {

  use StringTranslationTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly GraphFacets $facets,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly AccountInterface $currentUser,
    private readonly GraphSettings $settings,
  ) {
  }

  /**
   * Loads the entities at the ends and on the trails of usages.
   */
  public function preload(Bridge\Usage\Usage ...$usages): void {
    $nodes = new Node\Nodes();
    foreach ($usages as $usage) {
      foreach ($usage->nodes() as $node => $props) {
        $nodes[$node] = $props;
      }
    }
    $this->preloadNodes($nodes);
  }

  /**
   * Loads the entities of nodes, with one load per entity type.
   */
  public function preloadNodes(Node\Nodes $nodes): void {
    $entityIds = [];
    foreach ($nodes as $node => $props) {
      if ($node instanceof Bridge\Node\EntityNodeInterface) {
        $entityIds[] = $node->drupalEntity;
      }
    }
    foreach (Bridge\Entity\EntityIdSet::of($entityIds)->byType() as $entityTypeId => $ids) {
      if (!$this->entityTypeManager->hasDefinition($entityTypeId)) {
        continue;
      }
      $this->entityTypeManager->getStorage($entityTypeId)->loadMultiple($ids);
    }
  }

  /**
   * Checks whether the user can view a node.
   *
   * An entity node, or a section, is viewable when the user can view the entity (GraphTabAccess::viewEntity()). A node
   * of a missing entity is viewable when the settings list missing entities (GraphSettings::$missingEntitiesListed), so
   * a broken reference is listed. Any other node is always viewable.
   */
  public function viewable(Node\NodeInterface $node): bool {
    return !$node instanceof Bridge\Node\EntityNodeInterface || $this->listedMissing($node) || $this->viewableEntity($node) !== NULL;
  }

  /**
   * Checks whether the user can view the graph page of a node (graph.node).
   */
  public function graphViewable(Node\NodeInterface $node): bool {
    return $this->allows($node, GraphTabAccess::TAB_OPERATION, GraphTabAccess::TAB_PERMISSION);
  }

  /**
   * Checks whether the user can view the map around a node.
   */
  public function mapViewable(Node\NodeInterface $node): bool {
    return $this->allows($node, GraphTabAccess::MAP_OPERATION, GraphTabAccess::MAP_PERMISSION);
  }

  /**
   * Builds the node as a listing shows the node, linked when the node has a page.
   *
   * @return RenderArray
   *   A render array. Empty when the user cannot view the node.
   */
  public function link(Node\NodeInterface $node, Props\NodePropsInterface $props): array {
    if (!$node instanceof Bridge\Node\EntityNodeInterface) {
      return $this->nonEntityLink($node, $props);
    }

    if ($this->listedMissing($node)) {
      return ['#plain_text' => $this->missingText($node)];
    }

    $entity = $this->viewableEntity($node);

    return match (TRUE) {
      $entity === NULL => [],
      self::hasPage($node, $entity) => $entity->toLink()->toRenderable(),
      default => ['#plain_text' => $this->entityText($node, $entity)],
    };
  }

  /**
   * Gets the node as plain text, with the same label as link().
   *
   * @return string
   *   The text. An empty string when the user cannot view the node.
   */
  public function text(Node\NodeInterface $node, Props\NodePropsInterface $props): string {
    if (!$node instanceof Bridge\Node\EntityNodeInterface) {
      return self::nonEntityLabel($node, $props);
    }
    if ($this->listedMissing($node)) {
      return $this->missingText($node);
    }

    $entity = $this->viewableEntity($node);

    return $entity === NULL ? '' : $this->entityText($node, $entity);
  }

  /**
   * Gets the URL link() links a node to.
   *
   * @return \Drupal\Core\Url|null
   *   The entity page, the file, the remote video or page, or the front page. NULL when the node links nowhere.
   */
  public function url(Node\NodeInterface $node, Props\NodePropsInterface $props): ?Url {
    if ($node instanceof Bridge\Node\EntityNodeInterface) {
      $entity = $this->viewableEntity($node);

      return $entity !== NULL && self::hasPage($node, $entity) ? $entity->toUrl() : NULL;
    }

    return match (TRUE) {
      $node instanceof Source\FileSystem\FileNodeInterface => $this->fileUrl($node),
      $node instanceof Source\Remote\RemoteNode => Url::fromUri($node->resource->url),
      $node instanceof Bridge\Node\FrontNode => Url::fromRoute('<front>'),
      default => NULL,
    };
  }

  /**
   * Gets the URL of the edit form of the entity of a node.
   *
   * @return \Drupal\Core\Url|null
   *   The edit form. NULL when the node is not an entity, the entity has no edit form, or the user cannot view and
   *   update the entity. A section has no edit form.
   */
  public function editUrl(Node\NodeInterface $node): ?Url {
    if (!$node instanceof Bridge\Node\EntityNodeInterface || $node instanceof Bridge\Node\LayoutSectionNode) {
      return NULL;
    }
    $entity = $this->viewableEntity($node);

    return $entity !== NULL && $entity->hasLinkTemplate('edit-form') && $entity->access('update') ? $entity->toUrl('edit-form') : NULL;
  }

  /**
   * Gets the URL of a file node, when the user can download the file.
   *
   * A public file always has a URL, as the web server serves public files. Any other file needs a file entity with the
   * same uri that the user can download. So an orphaned file outside the public scheme, which Drupal does not serve, has
   * no URL.
   */
  public function fileUrl(Source\FileSystem\FileNodeInterface $node): ?Url {
    $uri = (string) $node->uri();
    if ($node->uri()->scheme !== 'public' && !$this->downloadable($uri)) {
      return NULL;
    }

    return $this->fileUrlGenerator->generate($uri);
  }

  /**
   * Gets the operations of the node entity.
   *
   * @return array<string, mixed>
   *   The operation links, keyed by operation. Empty for a node that is not an entity, or an entity the user cannot
   *   view.
   */
  public function operations(Node\NodeInterface $node): array {
    $entity = $node instanceof Bridge\Node\EntityNodeInterface ? $this->viewableEntity($node) : NULL;
    if ($entity === NULL || !$this->entityTypeManager->hasHandler($entity->getEntityTypeId(), 'list_builder')) {
      return [];
    }

    return $this->entityTypeManager->getListBuilder($entity->getEntityTypeId())->getOperations($entity);
  }

  /**
   * Builds how a usage is made, from the user to the node used.
   *
   * The path shows the fields of each reference, with the carriers between the fields, but not the two ends: field ›
   * carrier › field ...
   *
   * $subject is the node at the other end of the usage from Usage::$end.
   *
   * @return RenderArray
   *   A render array of each reference (`graph-path__edge`) and each carrier (a `graph-path__node` badge).
   */
  public function path(Bridge\Usage\Usage $usage, Node\NodeInterface $subject): array {
    $bundles = self::bundlesOnPath($usage, $subject);

    // Each edge after the first comes from the carrier before the edge.
    $carriers = [NULL];
    foreach ($usage->trail as $carrier => $props) {
      $carriers[] = $this->carrierBadge($carrier, $props);
    }

    $edges = [];
    foreach ($usage->edges as $edgeId => $props) {
      $edges[] = [
        'carrier' => \array_shift($carriers),
        'fields' => $this->edgeFields($edgeId, $props, $bundles),
      ];
    }

    return (new UiPinto\GraphTabPath($edges))();
  }

  /**
   * Gets the kind of a node, which sets the badge colour.
   *
   * @return string
   *   One of:
   *   - `content`: an entity that stands on its own.
   *   - `embedded`: a paragraph, an inline block, a Layout Builder section.
   *   - `config`: a content type, a menu, a block.
   *   - `file`.
   *   - `remote`: a page or video on another site.
   *   - `url`: a URL of the site.
   *   - `front`: the front page.
   *   - `structure`: a menu link, theme region, display mode or plugin definition, which are not entities.
   *   - `other`.
   */
  public function kind(Node\NodeInterface $node, Props\NodePropsInterface $props): string {
    return match (TRUE) {
      $node instanceof Bridge\Node\UrlNode, $node instanceof Bridge\Node\VerbatimLinkNode => 'url',
      $node instanceof Bridge\Node\FrontNode => 'front',
      $node instanceof Source\Remote\RemoteNode => 'remote',
      $node instanceof Source\FileSystem\FileNodeInterface => 'file',
      $node instanceof Bridge\Node\LayoutSectionNode => 'embedded',
      $node instanceof Bridge\Node\DrupalConfigEntityNode => 'config',
      $node instanceof Bridge\Node\MenuLinkNode,
      $node instanceof Bridge\Node\ThemeRegionNode,
      $node instanceof Bridge\Node\DisplayModeNode,
      $node instanceof Bridge\Node\PluginDefinitionNode => 'structure',
      $node instanceof Bridge\Node\DrupalEntityNode => $props['kind'] === Bridge\Node\EntityKind::Embedded->value ? 'embedded' : 'content',
      default => 'other',
    };
  }

  /**
   * Wraps content in a badge of a kind.
   *
   * @param RenderArray $content
   *   The render array to wrap.
   * @param string $kind
   *   The kind, from kind().
   * @param string ...$classes
   *   Extra classes for the badge.
   *
   * @phpstan-return RenderArray
   */
  public function badge(array $content, string $kind, string ...$classes): array {
    return (new UiPinto\GraphTabBadge($content, $kind, \array_values($classes)))();
  }

  /**
   * Checks whether the user can do an operation on a node.
   *
   * An entity node needs an entity the user can view, and the entity access allows the operation. A node of a missing
   * entity, when the settings list missing entities, and any other node, needs the permission.
   */
  private function allows(Node\NodeInterface $node, string $operation, string $permission): bool {
    if (!$node instanceof Bridge\Node\EntityNodeInterface || $this->listedMissing($node)) {
      return $this->currentUser->hasPermission($permission);
    }

    return $this->viewableEntity($node)?->access($operation) === TRUE;
  }

  /**
   * Gets the entity of a node, or of the layout that contains a section, when the user can view the entity.
   */
  private function viewableEntity(Bridge\Node\EntityNodeInterface $node): ?EntityInterface {
    $entity = $this->entity($node);

    return $entity !== NULL && GraphTabAccess::viewEntity($entity)->isAllowed() ? $entity : NULL;
  }

  /**
   * Checks whether the entity of a node no longer exists, or the entity type is no longer defined.
   *
   * The graph keeps a node of a deleted entity until the graph is built again. With the `missing-entities` feature, the
   * graph also keeps a node for each reference to an entity that does not exist.
   */
  private function missing(Bridge\Node\EntityNodeInterface $node): bool {
    return $this->entity($node) === NULL;
  }

  /**
   * Checks whether a node is of a missing entity, and the settings list missing entities.
   */
  private function listedMissing(Bridge\Node\EntityNodeInterface $node): bool {
    return $this->settings->missingEntitiesListed && $this->missing($node);
  }

  /**
   * Loads the entity of a node, or of the layout that contains a section.
   */
  private function entity(Bridge\Node\EntityNodeInterface $node): ?EntityInterface {
    $entityId = $node->drupalEntity;
    if (!$this->entityTypeManager->hasDefinition($entityId->entityTypeId)) {
      return NULL;
    }

    // The storage keeps loaded entities, so a preloaded entity is not loaded again.
    return $this->entityTypeManager->getStorage($entityId->entityTypeId)->load($entityId->id);
  }

  /**
   * Gets the text of a node of a missing entity, by entity type and id.
   *
   * For example `Media 12 (missing)`.
   */
  private function missingText(Bridge\Node\EntityNodeInterface $node): string {
    $entityId = $node->drupalEntity;
    $type = $this->entityTypeManager->getDefinition($entityId->entityTypeId, FALSE)?->getLabel() ?? $entityId->entityTypeId;

    return (string) $this->t('@type @id (missing)', ['@type' => $type, '@id' => $entityId->id]);
  }

  /**
   * Checks whether link() links an entity node to the entity page.
   */
  private static function hasPage(Bridge\Node\EntityNodeInterface $node, EntityInterface $entity): bool {
    return !$node instanceof Bridge\Node\LayoutSectionNode && $entity->hasLinkTemplate('canonical');
  }

  /**
   * Gets the text of an entity node the user can view.
   *
   * A section shows the section label. A paragraph shows the paragraph type. A config entity shows the node label, or
   * else the id. Any other entity shows the entity label.
   */
  private function entityText(Bridge\Node\EntityNodeInterface $node, EntityInterface $entity): string {
    return match (TRUE) {
      $node instanceof Bridge\Node\LayoutSectionNode => $node->label(),
      self::isParagraph($entity) => $this->facets->bundleLabel($entity->getEntityTypeId(), $entity->bundle()),
      $node instanceof Bridge\Node\DrupalConfigEntityNode => $node->label() ?? $node->id()->value,
      default => (string) $entity->label(),
    };
  }

  /**
   * Checks whether the user can download a file, through a file entity with the same uri.
   */
  private function downloadable(string $uri): bool {
    if (!$this->entityTypeManager->hasDefinition('file')) {
      return FALSE;
    }
    $files = $this->entityTypeManager->getStorage('file')->loadByProperties(['uri' => $uri]);
    $file = \array_first($files);

    return $file instanceof EntityInterface && $file->access('download');
  }

  /**
   * Builds a node that is not an entity, by label, linked when the node has a URL.
   *
   * A file links to the file when the user can download the file. Remote media links to the video or page. The front
   * page links to the front page. A URL of the site is plain text.
   *
   * @phpstan-return RenderArray
   */
  private function nonEntityLink(Node\NodeInterface $node, Props\NodePropsInterface $props): array {
    $label = self::nonEntityLabel($node, $props);
    $url = $this->url($node, $props);

    return $url === NULL ? ['#plain_text' => $label] : Link::fromTextAndUrl($label, $url)->toRenderable();
  }

  /**
   * Gets the label of a node that is not an entity.
   *
   * The label is the `label`, `uri`, `url` or `link` prop, or else the node id.
   */
  private static function nonEntityLabel(Node\NodeInterface $node, Props\NodePropsInterface $props): string {
    foreach (['label', 'uri', 'url', 'link'] as $key) {
      $label = $props->string($key) ?? '';
      if ($label !== '') {
        return $label;
      }
    }

    return $node->id()->value;
  }

  /**
   * Builds a carrier on a path, as a badge of the carrier kind.
   *
   * @phpstan-return RenderArray
   */
  private function carrierBadge(Node\NodeInterface $carrier, Props\NodePropsInterface $props): array {
    return $this->badge($this->carrierLabel($carrier, $props), $this->kind($carrier, $props), 'graph-path__node');
  }

  /**
   * Builds a carrier on a path, by label and bundle.
   *
   * The carrier is linked when the entity has a page. A paragraph, or an entity the user cannot view, shows the bundle
   * only. A section shows the section label.
   *
   * @phpstan-return RenderArray
   */
  private function carrierLabel(Node\NodeInterface $carrier, Props\NodePropsInterface $props): array {
    if ($carrier instanceof Bridge\Node\LayoutSectionNode) {
      return ['#plain_text' => $carrier->label()];
    }
    if (!$carrier instanceof Bridge\Node\EntityNodeInterface) {
      return $this->nonEntityLink($carrier, $props);
    }

    $entityId = $carrier->drupalEntity;
    $bundleLabel = $this->facets->bundleLabel($entityId->entityTypeId, ($props->string('bundle') ?? ''));
    $entity = $this->viewableEntity($carrier);
    if ($entity === NULL || self::isParagraph($entity)) {
      return ['#plain_text' => $bundleLabel];
    }

    $label = $carrier instanceof Bridge\Node\DrupalConfigEntityNode ? $carrier->label() : $entity->label();
    $text = $this->t('@label (@bundle)', ['@label' => $label ?? $entityId->id, '@bundle' => $bundleLabel]);

    return $entity->hasLinkTemplate('canonical') ? $entity->toLink($text)->toRenderable() : ['#markup' => $text];
  }

  /**
   * Gets the labels that say what a reference is.
   *
   * Each relation and field of the reference (References) is labelled once:
   * - a field is labelled as on the bundle of the referencing entity.
   * - a relation that says more than a field is labelled by what the relation is (relationLabels()). An edge to a user
   *   is labelled by who the user is to the entity. An edge from a URL of the site, or from the front page, is labelled
   *   by the kind of link.
   * - anything else is labelled by the field, or else the relation, as stored.
   *
   * @param \Dpi\Graph\Edge\Edge $edgeId
   *   The reference.
   * @param \Dpi\Graph\Props\EdgePropsInterface $props
   *   The edge props of the reference.
   * @param \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, EntityBundle> $bundles
   *   The entity type and bundle of each node on the path, keyed by node id.
   *
   * @return string
   *   The labels, comma separated.
   */
  private function edgeFields(Edge\Edge $edgeId, Props\EdgePropsInterface $props, Id\IdMap $bundles): string {
    ['entityType' => $entityType, 'bundle' => $bundle] = $bundles->get($edgeId->from->id()) ?? ['entityType' => '', 'bundle' => ''];
    $definitions = $entityType !== '' && $bundle !== '' ? $this->entityFieldManager->getFieldDefinitions($entityType, $bundle) : [];
    $relationLabels = $this->relationLabels();

    $props = Bridge\Source\Edge\ReferenceEdgeProps::of($props);
    // Each relation with the field: "relation:field:langcode:revisions".
    $references = \array_map(static fn (string $reference): array => \explode(':', $reference, 3) + [1 => ''], $props->references);
    if ($references === []) {
      $references = \array_map(static fn (string $relation): array => [$relation, ''], $props->relations);
    }
    // Sort in the order of the edge `fields`, as found. Relations without a field come last.
    $order = \array_flip($props->fields);
    \usort($references, static fn (array $a, array $b): int => ($order[$a[1]] ?? \PHP_INT_MAX) <=> ($order[$b[1]] ?? \PHP_INT_MAX));

    $labels = [];
    foreach ($references as [$relation, $field]) {
      $label = $relationLabels[$relation] ?? NULL;
      if ($label === NULL && $field !== '') {
        $label = isset($definitions[$field]) ? (string) $definitions[$field]->getLabel() : $field;
      }
      $labels[$label ?? $relation] = TRUE;
    }

    return \implode(', ', \array_keys($labels));
  }

  /**
   * Gets the labels of the relations that say more than a field, or have no field.
   *
   * @return array<string, string>
   *   The labels, keyed by edge relation.
   */
  private function relationLabels(): array {
    return [
      Bridge\Source\Edge\Relation::OWNER => (string) $this->t('Owner'),
      Bridge\Source\Edge\Relation::CREATED_BY => (string) $this->t('Created by'),
      Bridge\Source\Edge\Relation::LAST_MODIFIED_BY => (string) $this->t('Last modified by'),
      Bridge\Source\Edge\Relation::REVISED_BY => (string) $this->t('Revised by'),
      Bridge\Source\Edge\Relation::NORMALISED => (string) $this->t('Normalised'),
      Bridge\Source\Edge\Relation::REDIRECT => (string) $this->t('Redirect'),
      Bridge\Source\Edge\Relation::ALIAS => (string) $this->t('URL alias'),
      Bridge\Source\Edge\Relation::CANONICAL => (string) $this->t('Canonical URL'),
      Bridge\Source\Edge\Relation::FRONT_PAGE => (string) $this->t('Front page'),
      Bridge\Source\Edge\Relation::FRONT_PAGE_PATH => (string) $this->t('Default front page'),
      Bridge\Source\Edge\Relation::PAGE_LINK => (string) $this->t('Page'),
      Bridge\Source\Edge\Relation::VIEW_MODE_LINK => (string) $this->t('View mode'),
      Bridge\Source\Edge\Relation::COMPONENT => (string) $this->t('Block'),
      Bridge\Source\Edge\Relation::BLOCK => (string) $this->t('Block'),
      Bridge\Source\Edge\Relation::MENU_LINK => (string) $this->t('Menu link'),
      Bridge\Source\Edge\Relation::CHILD_LINK => (string) $this->t('Child link'),
      Bridge\Source\Edge\Relation::BLOCK_PLUGIN => (string) $this->t('Block plugin'),
      Bridge\Source\Edge\Relation::DISPLAY_MODE => (string) $this->t('Display mode'),
      Bridge\Source\Edge\Relation::FORMATTER => (string) $this->t('Formatter'),
      Bridge\Source\Edge\Relation::WIDGET => (string) $this->t('Widget'),
    ];
  }

  /**
   * Gets the entity type and bundle of each node on the path of a usage.
   *
   * @return \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, EntityBundle>
   *   The entity types and bundles, keyed by node id.
   */
  private static function bundlesOnPath(Bridge\Usage\Usage $usage, Node\NodeInterface $subject): Id\IdMap {
    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, EntityBundle> $bundles */
    $bundles = new Id\IdMap();
    $bundles[$subject->id()] = self::entityBundle($subject, Props\NodeProps::of());
    foreach ($usage->nodes() as $node => $props) {
      $bundles[$node->id()] = self::entityBundle($node, $props);
    }

    return $bundles;
  }

  /**
   * Gets the entity type and bundle of a node on a path.
   *
   * The bundle comes from the node props, or else from the entity when the node contains one (the subject of the
   * Graph tab).
   *
   * @return EntityBundle
   *   The entity type and bundle. The entity type is an empty string for a node that is not an entity. The bundle is an
   *   empty string for a config entity.
   */
  private static function entityBundle(Node\NodeInterface $node, Props\NodePropsInterface $props): array {
    if ($node instanceof Bridge\Node\DrupalConfigEntityNode) {
      return ['entityType' => $node->drupalEntity->entityTypeId, 'bundle' => ''];
    }
    $bundle = Bridge\Props\DrupalNodeProps::of($props)->bundle;
    if (!$node instanceof Bridge\Node\DrupalEntityNode) {
      return ['entityType' => '', 'bundle' => $bundle ?? ''];
    }
    if ($bundle !== NULL) {
      return ['entityType' => $node->drupalEntity->entityTypeId, 'bundle' => $bundle];
    }

    try {
      $bundle = $node->entity->bundle();
    }
    catch (\RuntimeException) {
      // The entity no longer exists.
      $bundle = '';
    }

    return ['entityType' => $node->drupalEntity->entityTypeId, 'bundle' => $bundle];
  }

  /**
   * Checks whether an entity is a paragraph, as the label of a paragraph names the parent entity.
   */
  private static function isParagraph(EntityInterface $entity): bool {
    return $entity->getEntityTypeId() === 'paragraph';
  }

}
