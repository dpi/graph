<?php

declare(strict_types=1);

namespace Drupal\graph\Report;

use Drupal\Component\Utility\Html;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\graph\Ui\Pinto as UiPinto;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the Broken references report (graph.broken_references).
 *
 * The report lists each reference or embed, in the site graph, of an entity that does not exist, one page at a time.
 *
 * @todo consider removal or move to auditfiles.
 * @internal
 */
final class BrokenReferencesController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * How many broken references one page lists.
   */
  public const LIMIT = 50;

  public function __construct(
    private readonly BrokenReferences $references,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PagerManagerInterface $pagerManager,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(): array {
    $build = [
      'intro' => [
        '#markup' => '<p>' . $this->t('References and embeds of entities that no longer exist, such as a page embedding a deleted media item, as of when the graph was last built (<code>dr graph:seed</code>). The graph has them while its <em>missing-entities</em> feature is enabled.') . '</p>',
      ],
      // The graph changes without invalidating any cache tag.
      '#cache' => ['max-age' => 0],
    ];

    try {
      $references = $this->references->of();
    }
    catch (\Exception) {
      $build['table'] = ['#markup' => '<p>' . $this->t('The graph cannot be read. Build the graph with <code>dr graph:seed</code>.') . '</p>'];

      return $build;
    }

    $page = \max(0, $this->pagerManager->findPage());
    $rows = [];
    foreach (\array_slice($references, $page * self::LIMIT, self::LIMIT) as $reference) {
      $rows[] = [
        $this->missing($reference),
        ['data' => $this->referrer($reference)],
        $reference->field ?? '',
        $reference->relation,
      ];
    }
    $this->pagerManager->createPager(\count($references), self::LIMIT);

    $build['table'] = [
      '#type' => 'table',
      '#header' => [$this->t('Missing'), $this->t('Referenced by'), $this->t('Field'), $this->t('Relation')],
      '#rows' => $rows,
      '#empty' => $this->t('Every reference in the graph is to an entity that exists.'),
    ];
    $build['pager'] = ['#type' => 'pager'];

    return $build;
  }

  /**
   * Describes the missing entity: the entity type, and the id or uuid.
   */
  private function missing(BrokenReference $reference): string {
    $type = $this->entityTypeManager->getDefinition($reference->entityTypeId, FALSE)?->getLabel() ?? $reference->entityTypeId;

    return (string) ($reference->byUuid
      ? $this->t('@type with uuid @uuid', ['@type' => $type, '@uuid' => $reference->missing])
      : $this->t('@type @id', ['@type' => $type, '@id' => $reference->missing]));
  }

  /**
   * Builds the referrer cell: the graph link, then the label, linked to the referrer page.
   *
   * @return list<array<string, mixed>>
   *   Render arrays.
   */
  private function referrer(BrokenReference $reference): array {
    $graph = $reference->referrerGraph === NULL ? [] : (new UiPinto\GraphTabNodeLink(url: $reference->referrerGraph->toString(), label: $this->t('View its graph')))();
    $label = $reference->referrer !== '' ? $reference->referrer : (string) $this->t('Not viewable');
    $text = $reference->referrerUrl === NULL ? ['#markup' => Html::escape($label)] : Link::fromTextAndUrl($label, $reference->referrerUrl)->toRenderable();

    return [$graph, $text];
  }

}
