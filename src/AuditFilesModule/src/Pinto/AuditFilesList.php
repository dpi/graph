<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Pinto;

use Drupal\auditfiles\Report\BrokenMedia\Pinto as BrokenMediaPinto;
use Drupal\auditfiles\Report\DiskFiles\Pinto as DiskFilesPinto;
use Drupal\auditfiles\Report\FileEntities\Pinto as FileEntitiesPinto;
use Drupal\auditfiles\Report\FilesNotOnDisk\Pinto as FilesNotOnDiskPinto;
use Drupal\auditfiles\Report\FilesOutsideMedia\Pinto as FilesOutsideMediaPinto;
use Drupal\auditfiles\Report\ManagedNotUsed\Pinto as ManagedNotUsedPinto;
use Drupal\auditfiles\Report\MediaFiles\Pinto as MediaFilesPinto;
use Drupal\auditfiles\Report\MissingFiles\Pinto as MissingFilesPinto;
use Drupal\auditfiles\Report\MissingMedia\Pinto as MissingMediaPinto;
use Drupal\auditfiles\Report\OrphanedFiles\Pinto as OrphanedFilesPinto;
use Drupal\auditfiles\Report\ReferencedNotUsed\Pinto as ReferencedNotUsedPinto;
use Drupal\auditfiles\Report\SharedMediaFiles\Pinto as SharedMediaFilesPinto;
use Drupal\auditfiles\Report\UnusedMedia\Pinto as UnusedMediaPinto;
use Drupal\auditfiles\Report\UsedNotManaged\Pinto as UsedNotManagedPinto;
use Drupal\auditfiles\Report\UsedNotReferenced\Pinto as UsedNotReferencedPinto;
use Drupal\auditfiles\Report\WebformFiles\Pinto as WebformFilesPinto;
use Pinto\Attribute\Definition;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\List\ObjectListInterface;
use Pinto\List\ObjectListTrait;

/**
 * The theme objects of the File audit page and the report pages.
 *
 * The controllers are FileAuditController and the controller of each report, such as OrphanedFilesController. The
 * template of each case is the case value with hyphens, in templates/.
 *
 * @internal
 */
#[Slots(bindPromotedProperties: TRUE)]
enum AuditFilesList: string implements ObjectListInterface {

  use ObjectListTrait;

  #[Definition(FileAudit::class)]
  case FileAudit = 'auditfiles_file_audit';

  #[Definition(OrphanedFilesPinto\OrphanedFilesReport::class)]
  case OrphanedFiles = 'auditfiles_orphaned_files';

  #[Definition(FilesNotOnDiskPinto\FilesNotOnDiskReport::class)]
  case FilesNotOnDisk = 'auditfiles_files_not_on_disk';

  #[Definition(MissingFilesPinto\MissingFilesReport::class)]
  case MissingFiles = 'auditfiles_missing_files';

  #[Definition(ManagedNotUsedPinto\ManagedNotUsedReport::class)]
  case ManagedNotUsed = 'auditfiles_managed_not_used';

  #[Definition(UsedNotManagedPinto\UsedNotManagedReport::class)]
  case UsedNotManaged = 'auditfiles_used_not_managed';

  #[Definition(UsedNotReferencedPinto\UsedNotReferencedReport::class)]
  case UsedNotReferenced = 'auditfiles_used_not_referenced';

  #[Definition(ReferencedNotUsedPinto\ReferencedNotUsedReport::class)]
  case ReferencedNotUsed = 'auditfiles_referenced_not_used';

  #[Definition(BrokenMediaPinto\BrokenMediaReport::class)]
  case BrokenMedia = 'auditfiles_broken_media';

  #[Definition(UnusedMediaPinto\UnusedMediaReport::class)]
  case UnusedMedia = 'auditfiles_unused_media';

  #[Definition(FilesOutsideMediaPinto\FilesOutsideMediaReport::class)]
  case FilesOutsideMedia = 'auditfiles_files_outside_media';

  #[Definition(SharedMediaFilesPinto\SharedMediaFilesReport::class)]
  case SharedMediaFiles = 'auditfiles_shared_media_files';

  #[Definition(MissingMediaPinto\MissingMediaReport::class)]
  case MissingMedia = 'auditfiles_missing_media';

  #[Definition(FileEntitiesPinto\FileEntitiesReport::class)]
  case FileEntities = 'auditfiles_file_entities';

  #[Definition(MediaFilesPinto\MediaFilesReport::class)]
  case MediaFiles = 'auditfiles_media_files';

  #[Definition(DiskFilesPinto\DiskFilesReport::class)]
  case DiskFiles = 'auditfiles_disk_files';

  #[Definition(WebformFilesPinto\WebformFilesReport::class)]
  case WebformFiles = 'auditfiles_webform_files';

  public function templateDirectory(): string {
    return '@auditfiles/templates';
  }

  public function cssDirectory(): string {
    // Pinto requires a path under DRUPAL_ROOT, so the path is the module path, not __DIR__. The module is a symlink to
    // src/AuditFilesModule in the monorepo, and __DIR__ is the real path, outside DRUPAL_ROOT.
    return \DRUPAL_ROOT . '/' . \Drupal::moduleHandler()->getModule('auditfiles')->getPath() . '/css';
  }

  public function jsDirectory(): string {
    // Pinto requires a path under DRUPAL_ROOT, so the path is the module path.
    return \DRUPAL_ROOT . '/' . \Drupal::moduleHandler()->getModule('auditfiles')->getPath() . '/js';
  }

}
