<?php

declare(strict_types=1);

namespace Drupal\reachability\Ui\Pinto;

use Drupal\reachability\Report\Pinto as ReportPinto;
use Pinto\Attribute\Definition;
use Pinto\Attribute\DependencyOn;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\List\ObjectListInterface;
use Pinto\List\ObjectListTrait;

/**
 * The theme objects of the report pages.
 *
 * The controller of each report builds the object, such as LinksController. UrlHistoryBlock builds the path of each
 * redirected fetch (RedirectPath). The template of each case is the case value with hyphens, in templates/.
 *
 * @internal
 */
#[Slots(bindPromotedProperties: TRUE)]
enum ReachabilityList: string implements ObjectListInterface {

  use ObjectListTrait;

  #[Definition(ReportPinto\LinksReport::class)]
  #[DependencyOn(dependency: 'core/drupal')]
  #[DependencyOn(dependency: 'core/once')]
  case Links = 'reachability_links';

  #[Definition(ReportPinto\MediaReport::class)]
  #[DependencyOn(dependency: 'core/drupal')]
  #[DependencyOn(dependency: 'core/once')]
  case Media = 'reachability_media';

  #[Definition(ReportPinto\UrlHistoryBlock::class)]
  case UrlHistory = 'reachability_url_history';

  #[Definition(ReportPinto\EntityReachability::class)]
  case Entity = 'reachability_entity';

  #[Definition(ReportPinto\RedirectPath::class)]
  case RedirectPath = 'reachability_redirect_path';

  public function templateDirectory(): string {
    return '@reachability/templates';
  }

  public function cssDirectory(): string {
    // Pinto requires a path under DRUPAL_ROOT, so the path is the module path, not __DIR__. The module is a symlink to
    // src/ReachabilityModule in the monorepo, and __DIR__ is the real path, outside DRUPAL_ROOT.
    return \DRUPAL_ROOT . '/' . \Drupal::moduleHandler()->getModule('reachability')->getPath() . '/css';
  }

  public function jsDirectory(): string {
    // Pinto requires a path under DRUPAL_ROOT, so the path is the module path.
    return \DRUPAL_ROOT . '/' . \Drupal::moduleHandler()->getModule('reachability')->getPath() . '/js';
  }

}
