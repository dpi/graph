<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\file\FileInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\graph\Traits\WebformCreationTrait;
use Drupal\webform\WebformInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that webforms lead to the submissions, and submissions to the uploaded files.
 */
#[CoversClass(Bridge\Source\EventListener\WebformListener::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class WebformSubmissionsTest extends KernelTestBase {

  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use WebformCreationTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'graph',
  ];

  protected WebformInterface $webform;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'file']);
    $this->installWebform();
    $this->enableFeatures();
    $this->webform = $this->createApplyWebform();
  }

  /**
   * Tests the edges of a submission with a file in each managed file element.
   *
   * The webform is a node, with an edge to the submission that is derived from the submission. The submission has an
   * edge to each file, with the element key as `field`. A file of a composite element has the composite element key.
   */
  public function testSubmission(): void {
    [$cv, $front, $side, $letter] = [$this->upload('cv.pdf'), $this->upload('front.jpg'), $this->upload('side.jpg'), $this->upload('letter.pdf')];
    $submission = $this->submit($this->webform, [
      'name' => 'Ada',
      'cv' => $cv->id(),
      'photos' => [$front->id(), $side->id()],
      'referees' => [
        ['name' => 'Alan', 'letter' => $letter->id()],
        ['name' => 'Grace', 'letter' => ''],
      ],
    ]);
    // Without an upload, a submission leads only to the webform.
    $empty = $this->submit($this->webform, ['name' => 'Grace']);

    $this->build(['file', 'webform_submission']);

    $webformNode = Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('webform', 'apply'));
    $props = $this->graph->loadNode($webformNode)?->props->toArray() ?? [];
    self::assertSame('Apply', $props['label'] ?? NULL);
    self::assertSame('webform', $props['type'] ?? NULL);
    // Derived from each submission.
    self::assertEqualsCanonicalizing([self::nodeId($submission)->value, self::nodeId($empty)->value], $props['origins'] ?? NULL);

    $edges = $this->edges();
    $file = static fn (FileInterface $file): string => self::fileNode($file)->value;
    self::assertSame([
      $webformNode->value . ' > ' . self::nodeId($submission)->value => ['webform-submission', 'webform_id'],
      $webformNode->value . ' > ' . self::nodeId($empty)->value => ['webform-submission', 'webform_id'],
      self::nodeId($submission)->value . ' > ' . $file($cv) => ['reference', 'cv'],
      self::nodeId($submission)->value . ' > ' . $file($front) => ['reference', 'photos'],
      self::nodeId($submission)->value . ' > ' . $file($side) => ['reference', 'photos'],
      self::nodeId($submission)->value . ' > ' . $file($letter) => ['reference', 'referees'],
    ], $edges);
    // The edge to the submission is derived from the submission, so a sync of the submission keeps or removes it.
    $origins = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      if ($edge->from->id() == $webformNode) {
        $origins[$edge->to->id()->value] = $edgeProps->toArray()['origins'] ?? NULL;
      }
    }
    self::assertSame([self::nodeId($submission)->value], $origins[self::nodeId($submission)->value] ?? NULL);
  }

  /**
   * Tests that a submission by an anonymous visitor has the same edges as a submission by a logged in user.
   */
  public function testAnonymous(): void {
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    $cv = $this->upload('cv.pdf');
    $submission = $this->submit($this->webform, ['cv' => $cv->id()]);
    self::assertSame(0, (int) $submission->getOwnerId());

    $this->build(['file', 'webform_submission']);

    $webformNode = Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('webform', 'apply'));
    self::assertSame([
      $webformNode->value . ' > ' . self::nodeId($submission)->value => ['webform-submission', 'webform_id'],
      self::nodeId($submission)->value . ' > ' . self::fileNode($cv)->value => ['reference', 'cv'],
    ], $this->edges());
  }

  /**
   * Tests that the manifest of a submission has the webform node and the edges, and a deleted submission has none.
   */
  public function testManifest(): void {
    $cv = $this->upload('cv.pdf');
    $submission = $this->submit($this->webform, ['cv' => $cv->id()]);
    $source = $this->container->get(Bridge\Source\EntityGraphSource::class);

    $manifest = $source->manifestOf(self::nodeId($submission));
    $webformNode = Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('webform', 'apply'));
    self::assertNotNull($manifest->node($webformNode));
    self::assertNotNull($manifest->edge($webformNode, self::nodeId($submission)));
    self::assertNotNull($manifest->edge(self::nodeId($submission), self::fileNode($cv)));

    $id = self::nodeId($submission);
    $submission->delete();
    $manifest = $source->manifestOf($id);
    self::assertNull($manifest->node($webformNode));
  }

  /**
   * Tests that a submission of a file that no longer exists keeps the edge, to the node of the missing file.
   */
  public function testMissingFile(): void {
    $cv = $this->upload('cv.pdf');
    $submission = $this->submit($this->webform, ['cv' => $cv->id()]);
    $fileNode = self::fileNode($cv);
    $cv->delete();

    $this->build(['file', 'webform_submission']);

    self::assertSame(['reference', 'cv'], $this->edges()[self::nodeId($submission)->value . ' > ' . $fileNode->value] ?? NULL);
    self::assertNotSame(TRUE, $this->graph->loadNode($fileNode)?->props->toArray()['present'] ?? NULL);
  }

  /**
   * Tests that without the feature, the webform has no node, and the submission has no edge to the files.
   */
  public function testDisabled(): void {
    $this->disableFeatures([Bridge\Source\EventListener\WebformListener::ID]);
    $this->submit($this->webform, ['cv' => $this->upload('cv.pdf')->id()]);

    $this->build(['file', 'webform_submission']);

    self::assertNull($this->graph->loadNode(Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('webform', 'apply'))));
    self::assertSame([], $this->edges());
  }

  /**
   * Gets the edges of the webform and the submissions.
   *
   * @return array<string, array{string, string|null}>
   *   The relation and the field, keyed "from > to", in key order.
   */
  private function edges(): array {
    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      $from = $edge->from->id()->value;
      if (\str_starts_with($from, 'drupal:config:webform:') || \str_starts_with($from, 'drupal:entity:webform_submission:')) {
        $edges[$from . ' > ' . $edge->to->id()->value] = [(string) $edgeProps->string('relation'), $edgeProps->string('field')];
      }
    }
    \ksort($edges);

    return $edges;
  }

  private static function fileNode(FileInterface $file): Id\NodeId {
    return Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('file', (string) $file->id()));
  }

}
