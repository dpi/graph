<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\reachability\Report as Reports;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds the Used by page of a URL of a report.
 *
 * @internal
 */
final readonly class UsedByController implements ContainerInjectionInterface {

  public function __construct(
    private Reports\UrlUses $uses,
    private Reports\UsedByTable $table,
    #[Autowire(service: 'logger.channel.reachability')]
    private LoggerInterface $logger,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);

    return $controller;
  }

  /**
   * Gets the id of the element of the page that a report row loads into its panel.
   */
  public static function id(string $hash): string {
    return 'reachability-used-by-' . $hash;
  }

  /**
   * Builds the page.
   *
   * The page is one table of what uses the URL. The Links report lists what uses the remote node of the URL. The Media
   * report lists the media items of the URL with what uses each media item, then what uses the URL as media without a
   * media item.
   *
   * @phpstan-return array<string, mixed>
   *
   * @see \Drupal\reachability\Routing\ReportRouteEnhancer
   * @see \Drupal\reachability\Routing\ReportUrlValueResolver
   * @see \Drupal\reachability\Report\UrlUses
   * @see \Drupal\reachability\Report\UsedByTable
   */
  public function __invoke(Reports\ReachabilityReport $report, Reports\ReportUrl $url): array {
    try {
      $groups = $this->uses->of($url);
      $content = $groups !== [] ? $this->table->build($report, $groups) : [
        '#markup' => match ($report) {
          Reports\ReachabilityReport::Links => new TranslatableMarkup('The URL is not in the graph.'),
          Reports\ReachabilityReport::Media => new TranslatableMarkup('Nothing that you can view uses the URL as media.'),
        },
      ];
    }
    catch (\Exception $e) {
      $this->logger->warning('The Used by page of @url could not read the graph: @message', [
        '@url' => $url->url,
        '@message' => $e->getMessage(),
      ]);
      $content = ['#markup' => new TranslatableMarkup('The graph cannot be read. The error is in the log. If the graph was never built, build the graph with <code>dr graph:seed</code>.')];
    }

    return [
      '#type' => 'container',
      '#attributes' => ['id' => self::id($url->hash), 'class' => [Reports\UsedByTable::USED_BY_CLASS]],
      'content' => $content,
      // The graph changes without invalidating any cache tag.
      '#cache' => ['max-age' => 0],
    ];
  }

}
