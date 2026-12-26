<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the users who own and make an entity.
 *
 * The owner comes from OwnerListener. AuthorshipListener reads from the revisions who created the entity, who last
 * modified the entity, and who revised the entity, in each language.
 *
 * Every user here is in the graph. The first user, uid 1, is reserved.
 */
#[CoversClass(Bridge\Source\EventListener\OwnerListener::class)]
#[CoversClass(Bridge\Source\EventListener\AuthorshipListener::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class AuthorshipTest extends KernelTestBase {

  use GraphFeaturesTrait;

  use GraphStoreTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'text',
    'filter',
    'language',
    'content_translation',
    'graph',
  ];

  /**
   * The reserved first user. Three more users follow.
   */
  private UserInterface $admin;

  private UserInterface $ann;

  private UserInterface $bea;

  private UserInterface $cy;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'node', 'filter', 'language', 'content_translation']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container. The owner
    // feature is also enabled, as the feature is disabled by default.
    $this->enableFeatures([...Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), Bridge\Source\EventListener\OwnerListener::ID]);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $this->container->get('content_translation.manager')->setEnabled('node', 'article', TRUE);
    $this->letVisitorsView();

    [$this->admin, $this->ann, $this->bea, $this->cy] = \array_map(static function (string $name): UserInterface {
      $user = User::create(['name' => $name, 'status' => 1]);
      $user->save();
      return $user;
    }, ['admin', 'ann', 'bea', 'cy']);
    self::assertSame('1', (string) $this->admin->id());
  }

  /**
   * Tests that the owner is a separate edge, `owner`.
   *
   * The edge is in each language of the translations. The owner field is not a separate reference, and the reserved
   * user has no edge.
   */
  public function testOwner(): void {
    $article = Node::create(['type' => 'article', 'title' => 'Hello', 'uid' => $this->ann->id()]);
    $article->save();
    $article->addTranslation('fr', ['title' => 'Bonjour', 'uid' => $this->bea->id()])->save();
    $page = Node::create(['type' => 'article', 'title' => 'By the admin', 'uid' => $this->admin->id()]);
    $page->save();

    $this->build(['node', 'user']);

    self::assertSame([
      self::nodeId($this->ann)->value => ['owner:uid:en:current'],
      self::nodeId($this->bea)->value => ['owner:uid:fr:current'],
    ], $this->references($article));
    self::assertSame(Bridge\Source\Edge\Relation::OWNER, $this->edge($article, $this->ann)['relation'] ?? NULL, 'No `uid` reference');
    self::assertSame('uid', $this->edge($article, $this->ann)['field'] ?? NULL, 'The owner field');
    self::assertSame([], $this->references($page), 'The reserved user has no node');
    self::assertNull($this->path(self::nodeId($article), self::nodeId($this->bea), FALSE, 'en'), 'Owner in French only');
    self::assertSame(Id\NodeId::list([self::nodeId($article), self::nodeId($this->bea)]), $this->path(self::nodeId($article), self::nodeId($this->bea), FALSE, 'fr'));
  }

  /**
   * Tests that with the owner turned off, there is no edge to the owner, neither `owner` nor `uid`.
   */
  public function testOwnerOff(): void {
    $this->setEnabled(Bridge\Source\EventListener\OwnerListener::ID, FALSE);
    $article = Node::create(['type' => 'article', 'title' => 'Hello', 'uid' => $this->ann->id()]);
    $article->save();

    $this->build(['node', 'user']);

    self::assertSame([], $this->references($article));
  }

  /**
   * Tests that authorship is off until turned on.
   */
  public function testAuthorshipDefault(): void {
    $article = $this->create($this->ann);
    $this->revise($article, 'en', $this->bea);

    $this->build(['node', 'user']);

    self::assertSame([self::nodeId($this->ann)->value => ['owner:uid:*:past+current']], $this->references($article));
  }

  /**
   * Tests that authorship follows the history of each language.
   *
   * The edges show who made the first revision, the last revision, and every revision, once per user however many
   * revisions the user made. A revision counts for the translations the revision changed. In each language, one user is
   * `created-by` and one user is `last-modified-by`.
   */
  public function testAuthorshipLanguages(): void {
    $this->setEnabled(Bridge\Source\EventListener\AuthorshipListener::ID, TRUE);
    $this->setEnabled(Bridge\Source\EventListener\OwnerListener::ID, FALSE);
    $article = $this->create($this->ann);
    $this->revise($article, 'en', $this->bea);
    $this->translate($article, $this->cy);
    $this->revise($article, 'fr', $this->bea);
    $this->revise($article, 'en', $this->ann);
    $this->revise($article, 'en', $this->ann);
    // Another entity in the chunk, with a separate history.
    $other = $this->create($this->cy);

    $this->build(['node', 'user']);

    // The past revisions are recorded too, with each language as it was in each past revision.
    $both = 'current';
    $all = 'past+current';
    self::assertSame([
      self::nodeId($this->ann)->value => ["created-by::en:$all", 'created-by::fr:past', "last-modified-by::en:$all", 'last-modified-by::fr:past', "revised-by::en:$all", 'revised-by::fr:past'],
      self::nodeId($this->bea)->value => ['last-modified-by::en:past', "last-modified-by::fr:$all", "revised-by::*:$all"],
      self::nodeId($this->cy)->value => ["created-by::fr:$all", 'last-modified-by::fr:past', "revised-by::fr:$all"],
    ], $this->references($article));
    self::assertSame([
      self::nodeId($this->cy)->value => ["created-by::*:$both", "last-modified-by::*:$both", "revised-by::*:$both"],
    ], $this->references($other), 'In every language: the only translation');
    $this->assertOneUserEach($article);
  }

  /**
   * Tests that the history of a future revision is future only.
   *
   * The user who last modified the entity is separate for the current and the future revision. A user who only made
   * the future revision revised the entity in the future only. The future revision keeps the earlier users.
   */
  public function testForwardRevision(): void {
    $this->setEnabled(Bridge\Source\EventListener\AuthorshipListener::ID, TRUE);
    $this->setEnabled(Bridge\Source\EventListener\OwnerListener::ID, FALSE);
    $article = $this->create($this->ann);
    $this->revise($article, 'en', $this->bea);
    $this->revise($article, 'en', $this->cy, FALSE);

    $this->build(['node', 'user']);

    self::assertSame([
      self::nodeId($this->ann)->value => ['created-by::*:past+current+future', 'last-modified-by::*:past', 'revised-by::*:past+current+future'],
      self::nodeId($this->bea)->value => ['last-modified-by::*:current', 'revised-by::*:current+future'],
      self::nodeId($this->cy)->value => ['last-modified-by::*:future', 'revised-by::*:future'],
    ], $this->references($article));
    self::assertNull($this->path(self::nodeId($article), self::nodeId($this->cy)), 'Not live');
    self::assertNotNull($this->path(self::nodeId($article), self::nodeId($this->cy), TRUE));
    $this->assertOneUserEach($article);
  }

  /**
   * Tests that the graph synced from the manifest of one entity has the same authorship.
   */
  public function testManifest(): void {
    $this->setEnabled(Bridge\Source\EventListener\AuthorshipListener::ID, TRUE);
    $article = $this->create($this->ann);
    $this->translate($article, $this->bea);
    $this->revise($article, 'en', $this->cy);

    $this->build(['node', 'user']);
    $expected = $this->references($article);

    // The manifest records every revision state, the same as the graph that was built.
    $manifest = $this->container->get(Bridge\Source\EntityGraphSource::class)
      ->withEntitySettings(new Bridge\Source\EntitySettings(revisions: Bridge\Revision\RevisionStates::all()))
      ->manifest(Bridge\Entity\EntityId::fromEntity($article));
    $references = [];
    foreach ($manifest->edges() as $edge => $edgeProps) {
      [$to, $props] = [$edge->to->id(), $edgeProps->toArray()];
      if (\str_starts_with($to->value, 'drupal:entity:user:')) {
        $references[$to->value] = $props['references'] ?? NULL;
      }
    }
    \ksort($references);
    self::assertSame($expected, $references);
  }

  /**
   * Asserts that in each language and revision, one user created the entity and one user last modified the entity.
   *
   * The past state covers every past revision, so the past state can have several users of each kind.
   */
  private function assertOneUserEach(NodeInterface $entity): void {
    $users = [];
    foreach ($this->references($entity) as $user => $references) {
      foreach ($references as $reference) {
        [$relation, , $langcode, $revisions] = \explode(':', $reference);
        foreach (\explode('+', $revisions) as $revision) {
          $users["$relation:$langcode:$revision"][] = $user;
        }
      }
    }
    foreach ($users as $key => $holders) {
      if (!\str_starts_with($key, Bridge\Source\Edge\Relation::REVISED_BY) && !\str_ends_with($key, ':' . Bridge\Revision\RevisionState::Past->prop())) {
        self::assertCount(1, $holders, $key);
      }
    }
  }

  /**
   * Creates an article in English, created and owned by a user.
   */
  private function create(UserInterface $user): NodeInterface {
    $article = Node::create(['type' => 'article', 'title' => 'Hello', 'uid' => $user->id(), 'revision_uid' => $user->id()]);
    $article->save();
    return $article;
  }

  /**
   * Adds a French translation, created and owned by a user.
   */
  private function translate(NodeInterface $article, UserInterface $user): void {
    $french = $this->latest($article)->addTranslation('fr', ['title' => 'Bonjour', 'uid' => $user->id()]);
    $french->setNewRevision();
    $french->setRevisionUserId((int) $user->id());
    $french->save();
  }

  /**
   * Adds a new revision of one translation, by a user, as the default revision or a newer draft.
   */
  private function revise(NodeInterface $article, string $langcode, UserInterface $user, bool $default = TRUE): void {
    $revision = $this->container->get('entity_type.manager')->getStorage('node')->createRevision($this->latest($article)->getTranslation($langcode), $default);
    $revision->setTitle($revision->getTitle() . '!');
    $revision->setRevisionUserId((int) $user->id());
    $revision->save();
  }

  /**
   * Loads the latest revision of an article again, from storage.
   */
  private function latest(NodeInterface $article): NodeInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $id = $article->id();
    self::assertNotNull($id);
    $revisionId = $storage->getLatestRevisionId($id);
    self::assertNotNull($revisionId);
    $latest = $storage->loadRevision($revisionId);
    self::assertInstanceOf(NodeInterface::class, $latest);
    return $latest;
  }

  /**
   * Gets the references of each edge from an entity to a user, by user node.
   *
   * @return array<string, list<string>>
   *   The `references` of each edge, keyed by the node id of the user the edge leads to.
   */
  private function references(NodeInterface $entity): array {
    $references = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      if ($from === self::nodeId($entity) && \str_starts_with($to->value, 'drupal:entity:user:')) {
        $references[$to->value] = \is_array($props['references'] ?? NULL) ? \array_values(\array_filter($props['references'], 'is_string')) : [];
      }
    }
    \ksort($references);
    return $references;
  }

  /**
   * Gets the props of the edge from an entity to a user.
   *
   * @return array<string, mixed>|null
   *   The edge props, or NULL when there is no edge.
   */
  private function edge(NodeInterface $entity, UserInterface $user): ?array {
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      if ($from === self::nodeId($entity) && $to === self::nodeId($user)) {
        return $props;
      }
    }
    return NULL;
  }

  /**
   * Enables or disables a feature.
   */
  private function setEnabled(string $id, bool $enabled): void {
    $this->setFeature($id, $enabled);
  }

}
