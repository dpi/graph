<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Controller;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the Graph tab of a graph node.
 *
 * @internal
 */
final class GraphController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly GraphEntities $entities,
    private readonly GraphTabBuilder $builder,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * Gets the title of the page of a graph node (graph.node).
   *
   * The title is the entity label, the section label, or else the node id.
   */
  public function nodeTitle(Node\NodeInterface $subject): TranslatableMarkup {
    return $this->t('Graph of %label', ['%label' => GraphTabBuilder::label($subject)]);
  }

  /**
   * Checks access to the page of a graph node (graph.node).
   *
   * For a node with an entity, or a section in the layout of an entity, the user needs the
   * GraphTabAccess::TAB_OPERATION operation on that entity. Any other node, as listed on any Graph tab, needs the
   * permission.
   */
  public function access(Node\NodeInterface $subject): AccessResultInterface {
    return AccessResult::allowedIf($this->entities->graphViewable($subject))->setCacheMaxAge(0);
  }

  /**
   * Shows the Graph tab of any node.
   *
   * The node is the node of an entity, from the entity tab, or any other node, by id (graph.node).
   *
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(Node\NodeInterface $subject, Preset $preset, Bridge\Revision\RevisionState $revision = Bridge\Revision\RevisionState::Current): array {
    $build = ($this->builder->tab(subject: $subject, preset: $preset, revision: $revision))();
    // The graph changes without invalidating any cache tag.
    $build['#cache']['max-age'] = 0;
    return $build;
  }

}
