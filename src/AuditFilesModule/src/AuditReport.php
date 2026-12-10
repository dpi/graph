<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A file audit report, either a check or a listing.
 *
 * A check finds something in one record that is missing from another record, such as a file on disk with no file
 * entity. Each check is an arrow on the File audit diagram and an entry on the status report. A listing lists every
 * item of one record, such as every file entity.
 *
 * The `reports` setting of auditfiles.settings enables each report. AuditfilesServiceProvider builds the setting into
 * the ENABLED container parameter. A disabled report has no route, menu link, export or service.
 *
 * @internal
 */
enum AuditReport: string {

  case OrphanedFiles = 'orphaned-files';
  case FilesNotOnDisk = 'files-not-on-disk';
  case BrokenFileLinks = 'broken-file-links';
  case UnusedFiles = 'unused-files';
  case DanglingUsage = 'dangling-usage';
  case StaleUsage = 'stale-usage';
  case UntrackedFiles = 'untracked-files';
  case BrokenMedia = 'broken-media';
  case UnusedMedia = 'unused-media';
  case FilesOutsideMedia = 'files-outside-media';
  case SharedMediaFiles = 'shared-media-files';
  case MissingMedia = 'missing-media';
  case FileEntities = 'file-entities';
  case MediaFiles = 'media-files';
  case DiskFiles = 'disk-files';
  case WebformFiles = 'webform-files';

  /**
   * The container parameter of the enabled report keys, in the order of the cases.
   */
  public const ENABLED = 'auditfiles.reports';

  /**
   * Gets the enabled report keys from the auditfiles.settings config.
   *
   * @param mixed $settings
   *   The auditfiles.settings config, as read from a config storage. FALSE or NULL when the storage has no config.
   *
   * @return list<string>
   *   The enabled report keys, in the order of the cases.
   */
  public static function enabledBySettings(mixed $settings): array {
    $chosen = \is_array($settings) && \is_array($settings['reports'] ?? NULL) ? $settings['reports'] : [];
    $enabled = [];
    foreach (self::cases() as $report) {
      $choice = $chosen[$report->value] ?? NULL;
      if (\is_bool($choice) ? $choice : $report->enabledByDefault()) {
        $enabled[] = $report->value;
      }
    }

    return $enabled;
  }

  /**
   * Checks whether the report is enabled when the settings do not choose.
   *
   * The settings do not choose when the report value is NULL or missing.
   */
  public function enabledByDefault(): bool {
    return TRUE;
  }

  /**
   * Checks whether the report is a check, rather than a listing.
   *
   * A check finds something in one record that is missing from another record. A listing lists every item of one
   * record.
   */
  public function isCheck(): bool {
    return !\in_array($this, [self::FileEntities, self::MediaFiles, self::DiskFiles, self::WebformFiles], TRUE);
  }

  /**
   * Gets the record the report is about.
   *
   * For a check, the record is where the arrow on the File audit diagram starts. For a listing, the record is what the
   * listing lists. The record is one of `disk`, `file-entity`, `usage`, `references` and `media`.
   */
  public function record(): string {
    return match ($this) {
      self::OrphanedFiles, self::DiskFiles => 'disk',
      self::FilesNotOnDisk, self::UnusedFiles, self::FilesOutsideMedia, self::FileEntities => 'file-entity',
      self::DanglingUsage, self::StaleUsage => 'usage',
      self::BrokenFileLinks, self::UntrackedFiles, self::MissingMedia, self::WebformFiles => 'references',
      self::BrokenMedia, self::UnusedMedia, self::SharedMediaFiles, self::MediaFiles => 'media',
    };
  }

  /**
   * Gets the route name of the report page.
   *
   * The route name is also the id of the report menu link.
   */
  public function route(): string {
    return 'auditfiles.' . \str_replace('-', '_', $this->value);
  }

  /**
   * Gets the class of the report service.
   *
   * @return class-string<Reports\FileReportInterface<Reports\EntryCollection<object>>>
   *   The class, which is also the service id.
   */
  public function service(): string {
    return match ($this) {
      self::OrphanedFiles => Reports\OrphanedFiles\OrphanedFiles::class,
      self::FilesNotOnDisk => Reports\FilesNotOnDisk\FilesNotOnDisk::class,
      self::BrokenFileLinks => Reports\MissingFiles\MissingFiles::class,
      self::UnusedFiles => Reports\ManagedNotUsed\ManagedNotUsed::class,
      self::DanglingUsage => Reports\UsedNotManaged\UsedNotManaged::class,
      self::StaleUsage => Reports\UsedNotReferenced\UsedNotReferenced::class,
      self::UntrackedFiles => Reports\ReferencedNotUsed\ReferencedNotUsed::class,
      self::BrokenMedia => Reports\BrokenMedia\BrokenMedia::class,
      self::UnusedMedia => Reports\UnusedMedia\UnusedMedia::class,
      self::FilesOutsideMedia => Reports\FilesOutsideMedia\FilesOutsideMedia::class,
      self::SharedMediaFiles => Reports\SharedMediaFiles\SharedMediaFiles::class,
      self::MissingMedia => Reports\MissingMedia\MissingMedia::class,
      self::FileEntities => Reports\FileEntities\FileEntities::class,
      self::MediaFiles => Reports\MediaFiles\MediaFiles::class,
      self::DiskFiles => Reports\DiskFiles\DiskFiles::class,
      self::WebformFiles => Reports\WebformFiles\WebformFiles::class,
    };
  }

  /**
   * Gets the class of the report page controller.
   *
   * @return class-string<Reports\Controller\FileReportControllerBase>
   *   The class, which is also the service id.
   */
  public function controller(): string {
    return match ($this) {
      self::OrphanedFiles => Reports\OrphanedFiles\Controller\OrphanedFilesController::class,
      self::FilesNotOnDisk => Reports\FilesNotOnDisk\Controller\FilesNotOnDiskController::class,
      self::BrokenFileLinks => Reports\MissingFiles\Controller\MissingFilesController::class,
      self::UnusedFiles => Reports\ManagedNotUsed\Controller\ManagedNotUsedController::class,
      self::DanglingUsage => Reports\UsedNotManaged\Controller\UsedNotManagedController::class,
      self::StaleUsage => Reports\UsedNotReferenced\Controller\UsedNotReferencedController::class,
      self::UntrackedFiles => Reports\ReferencedNotUsed\Controller\ReferencedNotUsedController::class,
      self::BrokenMedia => Reports\BrokenMedia\Controller\BrokenMediaController::class,
      self::UnusedMedia => Reports\UnusedMedia\Controller\UnusedMediaController::class,
      self::FilesOutsideMedia => Reports\FilesOutsideMedia\Controller\FilesOutsideMediaController::class,
      self::SharedMediaFiles => Reports\SharedMediaFiles\Controller\SharedMediaFilesController::class,
      self::MissingMedia => Reports\MissingMedia\Controller\MissingMediaController::class,
      self::FileEntities => Reports\FileEntities\Controller\FileEntitiesController::class,
      self::MediaFiles => Reports\MediaFiles\Controller\MediaFilesController::class,
      self::DiskFiles => Reports\DiskFiles\Controller\DiskFilesController::class,
      self::WebformFiles => Reports\WebformFiles\Controller\WebformFilesController::class,
    };
  }

  /**
   * Gets the services that only this report uses.
   *
   * @return list<string>
   *   The service ids: the report service, the page controller, and any other service that only this report reads.
   */
  public function services(): array {
    return match ($this) {
      self::MissingMedia => [$this->service(), $this->controller(), 'auditfiles.broken_references'],
      default => [$this->service(), $this->controller()],
    };
  }

  /**
   * Gets the report label, which is also the title of the report page.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::OrphanedFiles => new TranslatableMarkup('Orphaned files'),
      self::FilesNotOnDisk => new TranslatableMarkup('Files not on disk'),
      self::BrokenFileLinks => new TranslatableMarkup('Broken file links'),
      self::UnusedFiles => new TranslatableMarkup('Unused files'),
      self::DanglingUsage => new TranslatableMarkup('Dangling usage'),
      self::StaleUsage => new TranslatableMarkup('Stale usage'),
      self::UntrackedFiles => new TranslatableMarkup('Untracked files'),
      self::BrokenMedia => new TranslatableMarkup('Broken media'),
      self::UnusedMedia => new TranslatableMarkup('Unused media'),
      self::FilesOutsideMedia => new TranslatableMarkup('Files outside media'),
      self::SharedMediaFiles => new TranslatableMarkup('Shared media files'),
      self::MissingMedia => new TranslatableMarkup('Missing media'),
      self::FileEntities => new TranslatableMarkup('File entities'),
      self::MediaFiles => new TranslatableMarkup('Media files'),
      self::DiskFiles => new TranslatableMarkup('Files on disk'),
      self::WebformFiles => new TranslatableMarkup('Webform files'),
    };
  }

  /**
   * Gets the report description, which is also the description of the report menu link.
   */
  public function description(): TranslatableMarkup {
    return match ($this) {
      self::OrphanedFiles => new TranslatableMarkup('Files on disk or in Flysystem that no file entity has.'),
      self::FilesNotOnDisk => new TranslatableMarkup('File entities whose file is not on disk or in Flysystem.'),
      self::BrokenFileLinks => new TranslatableMarkup('Links in content to files that are not on disk or in Flysystem.'),
      self::UnusedFiles => new TranslatableMarkup('File entities Drupal records no usage of, which a clean up of unused files may delete.'),
      self::DanglingUsage => new TranslatableMarkup('Usage Drupal records of file ids that no file entity has.'),
      self::StaleUsage => new TranslatableMarkup('Usage Drupal records of files that no content references.'),
      self::UntrackedFiles => new TranslatableMarkup('Files content references that Drupal records no usage of, which a clean up of unused files may delete.'),
      self::BrokenMedia => new TranslatableMarkup('Self-hosted media whose file entity was deleted, or whose file is not on disk or in Flysystem.'),
      self::UnusedMedia => new TranslatableMarkup('Self-hosted media that no content references or embeds.'),
      self::FilesOutsideMedia => new TranslatableMarkup('File entities no self-hosted media item is of: files uploaded to a file or image field rather than to the media library.'),
      self::SharedMediaFiles => new TranslatableMarkup('File entities two or more self-hosted media items are of, where deleting one media item may delete the file of the others.'),
      self::MissingMedia => new TranslatableMarkup('References and embeds in content of media items that no longer exist.'),
      self::FileEntities => new TranslatableMarkup('Every file entity.'),
      self::MediaFiles => new TranslatableMarkup('Every self-hosted media item: media of a file the site stores, not remote media such as a YouTube video.'),
      self::DiskFiles => new TranslatableMarkup('Every file on disk or in Flysystem, or the files of one directory.'),
      self::WebformFiles => new TranslatableMarkup('Every file uploaded with a webform submission, with the webform, who made the submission and the element of the upload.'),
    };
  }

}
