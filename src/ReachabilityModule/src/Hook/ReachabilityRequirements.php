<?php

declare(strict_types=1);

namespace Drupal\reachability\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\reachability\CheckedGraph;
use Drupal\reachability\Sync\SyncState;
use Drupal\reachability\Url\TrackedUrls;

/**
 * Adds a status report entry with the number of tracked URLs and the time of the last sync.
 *
 * @internal
 */
final class ReachabilityRequirements {

  use StringTranslationTrait;

  public function __construct(
    private readonly CheckedGraph $checkedGraph,
    private readonly TrackedUrls $trackedUrls,
    private readonly SyncState $state,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
  ) {
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * @phpstan-return array<string, array<string, mixed>>
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    $title = $this->t('Reachability');
    $graph = $this->checkedGraph->graph();
    if ($graph === NULL) {
      return [
        'reachability' => [
          'title' => $title,
          'value' => $this->t('No graph'),
          'description' => $this->t('There is no graph to read the URLs from. Choose a default graph, or set the graph of the Reachability settings.'),
          'severity' => RequirementSeverity::Warning,
        ],
      ];
    }

    $last = $this->state->lastSync();
    $label = (string) $graph->label();
    $diff = $last === NULL ? NULL : $this->dateFormatter->formatDiff($last, $this->time->getCurrentTime(), ['return_as_object' => TRUE]);
    return [
      'reachability' => [
        'title' => $title,
        'value' => $this->formatPlural($this->trackedUrls->count(), '1 URL of other sites', '@count URLs of other sites'),
        'description' => $diff === NULL
          ? $this->t('The URLs of the %graph graph were never synced.', ['%graph' => $label])
          : $this->t('The URLs of the %graph graph were last synced @ago ago.', [
            '%graph' => $label,
            '@ago' => \is_string($diff) ? $diff : $diff->getString(),
          ]),
        'severity' => $diff === NULL ? RequirementSeverity::Warning : RequirementSeverity::OK,
      ],
    ];
  }

}
