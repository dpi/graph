<?php

declare(strict_types=1);

namespace Drupal\graph\Controller;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Pinto;
use Drupal\graph\Settings\GraphConnections;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the Status page: a row per connection x graph.
 *
 * @internal
 */
final class GraphStatusController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * The id of the graphs table, which refreshes itself.
   */
  public const STATUS = 'graph-status';

  /**
   * How often the graphs table pings the store of each graph again.
   */
  public const EVERY = '5s';

  /**
   * How long a pulse of a status indicator takes, in milliseconds, as in graph-status-indicator.css.
   */
  private const PULSE = 2000;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly GraphConnections $connections,
    private readonly Bridge\Health\ConnectionChecker $checker,
    private readonly TimeInterface $time,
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
  public function page(): array {
    return ['status' => $this->status()];
  }

  /**
   * Builds the graphs table, with each store pinged again.
   *
   * The table replaces itself with the response every few seconds.
   *
   * @phpstan-return array<string, mixed>
   */
  public function refresh(): array {
    return $this->status();
  }

  /**
   * Builds a row per graph, sorted by label.
   *
   * Each row shows the graph, the connection, the connection adapter, and whether the store of the graph responds.
   *
   * @phpstan-return array<string, mixed>
   */
  private function status(): array {
    $graphs = \array_filter($this->entityTypeManager->getStorage('graph')->loadMultiple(), static fn (mixed $graph): bool => $graph instanceof Graph);
    \uasort($graphs, [Graph::class, 'sort']);

    // One ping for each connection and namespace, as graphs may share a store.
    $pings = [];
    $rows = [];
    foreach ($graphs as $graph) {
      $connection = $graph->connection();
      $known = \in_array($connection, $this->connections->names(), TRUE);
      $key = $connection . "\0" . ($graph->namespace() ?? "\0");
      $health = $known ? ($pings[$key] ??= $this->checker->checkConnection($connection, $graph->namespace())) : NULL;
      $type = $known ? $this->connections->adapterType($connection) : NULL;
      $rows[] = [
        'data' => [
          ['data' => ['#plain_text' => (string) $graph->label()]],
          ['data' => ['#plain_text' => $graph->namespace() === NULL ? $connection : (string) $this->t('@connection, namespace @namespace', ['@connection' => $connection, '@namespace' => $graph->namespace()])]],
          ['data' => ['#plain_text' => $type->label ?? (string) $this->t('None')]],
          ['data' => $this->health($graph, $health)],
        ],
        'id' => Html::cleanCssIdentifier(self::STATUS . '-' . $graph->id()),
      ];
    }

    // The response is the same table with the same request, so the table keeps refreshing.
    $status = [];
    (new Htmx())
      ->get(Url::fromRoute('graph.status.refresh'))
      ->trigger('every ' . self::EVERY)
      ->select('#' . self::STATUS)
      ->target('this')
      ->swap('outerHTML')
      ->applyTo($status);
    $attributes = $status['#attributes'] ?? [];
    unset($status['#attributes']);
    $attributes = $attributes instanceof Attribute ? $attributes : new Attribute(\is_array($attributes) ? $attributes : []);
    // Each pulse starts where the replaced table's pulse was, as the pulses keep time with the clock.
    $phase = (int) ($this->time->getCurrentMicroTime() * 1000) % self::PULSE;
    $attributes->setAttribute('style', \sprintf('--graph-status-phase: -%dms', $phase));
    $status['table'] = (new Pinto\GraphStatus(self::STATUS, [
      '#type' => 'table',
      // Each column has a fixed width (graph-status.css), so new figures from a refresh do not move the columns.
      '#attributes' => ['class' => ['graph-status__table']],
      '#header' => [
        ['data' => $this->t('Graph'), 'class' => ['graph-status__graph']],
        ['data' => $this->t('Connection'), 'class' => ['graph-status__connection']],
        ['data' => $this->t('Adapter'), 'class' => ['graph-status__adapter']],
        ['data' => $this->t('Status'), 'class' => ['graph-status__status']],
      ],
      '#rows' => $rows,
      '#empty' => $this->t('There are no graphs yet. <a href=":add">Add a graph</a>.', [':add' => Url::fromRoute('entity.graph.add_form')->toString()]),
    ], $attributes))();

    $status['#cache'] = ['max-age' => 0];

    return $status;
  }

  /**
   * Builds the health cell of a graph: the indicator, and why the store did not respond.
   *
   * @phpstan-return array<string, mixed>
   */
  private function health(Graph $graph, ?Bridge\Health\ConnectionHealth $health): array {
    $id = Html::cleanCssIdentifier(self::STATUS . '-' . $graph->id() . '-indicator');
    if ($health === NULL) {
      return [
        'indicator' => (new Pinto\GraphStatusIndicator($id, FALSE, $this->t('Not set up')))(),
        'error' => $this->error($this->t('The connection @connection is not in settings.php.', ['@connection' => $graph->connection()])),
      ];
    }

    $ms = \number_format($health->ms, 2);
    return [
      'indicator' => (new Pinto\GraphStatusIndicator($id, $health->ok(), $health->ok()
        ? $this->t('OK, @ms ms', ['@ms' => $ms])
        : $this->t('Failed after @ms ms', ['@ms' => $ms])))(),
      'error' => $health->error === NULL ? [] : $this->error($health->error),
    ];
  }

  /**
   * Builds the message for why the store of a graph did not respond.
   *
   * @phpstan-return array<string, mixed>
   */
  private function error(TranslatableMarkup|string $error): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['description']],
      'error' => ['#plain_text' => (string) $error],
    ];
  }

}
