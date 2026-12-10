<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use function Safe\file_put_contents;

/**
 * Creates a webform with file uploads, and submissions of the webform, in a kernel test.
 *
 * The `apply` webform has a managed file element of one file (`cv`), a managed file element of several files
 * (`photos`), and a composite element of several referees, each with a name and a managed file (`referees`). The
 * uploads are in the public file system by default, so a kernel test needs no private file system.
 */
trait WebformCreationTrait {

  /**
   * Enables the webform module, with the tables of the webforms and the submissions.
   */
  protected function installWebform(): void {
    $this->enableModules(['webform']);
    $this->installSchema('webform', ['webform']);
    $this->installEntitySchema('webform_submission');
    // The default submission label, such as "Apply: Submission #1".
    $this->installConfig(['webform']);
  }

  /**
   * Creates the `apply` webform.
   *
   * @param string $scheme
   *   The file system of the uploads: `public`, or `private` when the test has a private file system.
   */
  protected function createApplyWebform(string $scheme = 'public'): WebformInterface {
    $file = static fn (string $title, bool $multiple = FALSE): array => [
      '#type' => 'managed_file',
      '#title' => $title,
      '#uri_scheme' => $scheme,
      '#multiple' => $multiple,
    ];
    $webform = Webform::create(['id' => 'apply', 'title' => 'Apply']);
    $webform->setElements([
      'name' => ['#type' => 'textfield', '#title' => 'Name'],
      'cv' => $file('CV'),
      'photos' => $file('Photos', TRUE),
      'referees' => [
        '#type' => 'webform_custom_composite',
        '#title' => 'Referees',
        '#multiple' => TRUE,
        '#element' => [
          'name' => ['#type' => 'textfield', '#title' => 'Name'],
          'letter' => $file('Letter'),
        ],
      ],
    ]);
    $webform->save();

    return $webform;
  }

  /**
   * Creates a temporary file in the `_sid_` folder of the `apply` webform, the same as an upload to the form.
   *
   * @param string $name
   *   The file name, such as `cv.pdf`.
   * @param string $scheme
   *   The file system of the element: `public` or `private`.
   */
  protected function upload(string $name, string $scheme = 'public'): FileInterface {
    $folder = $scheme . '://webform/apply/_sid_';
    $this->container->get('file_system')->prepareDirectory($folder, FileSystemInterface::CREATE_DIRECTORY);
    file_put_contents($folder . '/' . $name, $name);
    // Owned by the current user, the same as an upload.
    $file = File::create(['uri' => $folder . '/' . $name, 'filename' => $name, 'uid' => $this->container->get('current_user')->id()]);
    $file->setTemporary();
    $file->save();

    return $file;
  }

  /**
   * Saves a submission of a webform, which moves the uploads into the folder of the submission.
   *
   * @phpstan-param array<string, mixed> $data
   */
  protected function submit(WebformInterface $webform, array $data): WebformSubmissionInterface {
    $submission = WebformSubmission::create(['webform_id' => $webform->id(), 'data' => $data]);
    $submission->save();

    return $submission;
  }

}
