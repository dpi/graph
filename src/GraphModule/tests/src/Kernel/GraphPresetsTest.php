<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Url;
use Drupal\graph\Entity\Form\GraphPresetForm;
use Drupal\graph\Entity\GraphPreset;
use Drupal\graph\Settings\Event\CollectPresetsEvent;
use Drupal\graph\Settings\EventListener\PresetEntitiesListener;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\GraphTabCounts;
use Drupal\graph\Settings\GraphTabLayout;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Settings\PresetConditions;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\GraphPresetTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests how the Graph tab settings for a node are chosen.
 *
 * The presets are collected for the node, including the installed preset. The presets are read once and kept until a
 * preset is saved. A preset applies when the node props match the preset conditions. The preset with the lowest weight
 * is used, whoever added the preset. The defaults are used when no preset is collected.
 */
#[CoversClass(GraphPresets::class)]
#[CoversClass(CollectPresetsEvent::class)]
#[CoversClass(PresetEntitiesListener::class)]
#[CoversClass(Preset::class)]
#[CoversClass(PresetConditions::class)]
#[CoversClass(GraphPreset::class)]
#[CoversClass(GraphPresetForm::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphPresetsTest extends KernelTestBase {

  use GraphPresetTrait;
  use GraphStoreTrait;

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);
  }

  /**
   * The installed preset is chosen, and kept.
   */
  public function testInstalledPreset(): void {
    $preset = $this->presetFor(self::node());
    self::assertSame('default', $preset->id);
    self::assertEquals(Preset::defaults()->usedByAnchors, $preset->usedByAnchors);
    self::assertEquals(Preset::defaults()->usesCarriers, $preset->usesCarriers);
    self::assertTrue($preset->mapEnabled());
    // Edited on the preset form.
    self::assertSame('entity.graph_preset.edit_form', $preset->editUrl?->getRouteName());
    self::assertSame(['graph_preset' => 'default'], $preset->editUrl->getRouteParameters());
    // Read once.
    self::assertSame($preset, $this->presetFor(self::node()));

    // Saving a preset clears the presets read.
    $this->setPreset(['uses-reach' => 'full', 'used-by-count-reach' => 'full', 'uses-count-reach' => 'direct', 'layout' => GraphTabLayout::fromText('used-by | uses')->toConfig()]);
    $changed = $this->presetFor(self::node());
    self::assertNotSame($preset, $changed);
    self::assertSame(Bridge\Usage\Reach::Full, $changed->usesReach);
    self::assertSame(Bridge\Usage\Reach::Full, $changed->usedByCountReach);
    self::assertSame(Bridge\Usage\Reach::Direct, $changed->usesCountReach);
    self::assertFalse($changed->mapEnabled());
  }

  /**
   * Tests that the count settings, with hyphens in the keys, default to direct, and are saved and read back as saved.
   */
  public function testCountSettings(): void {
    GraphPreset::create(['id' => 'plain', 'label' => 'Plain'])->save();
    $saved = $this->config('graph.preset.plain');
    self::assertSame('direct', $saved->get('used-by-count-reach'));
    self::assertSame('direct', $saved->get('uses-count-reach'));
    self::assertSame('none', $saved->get('tab-counts'));

    $plain = GraphPreset::load('plain');
    self::assertInstanceOf(GraphPreset::class, $plain);
    $plain->set('used-by-count-reach', 'full')->save();
    self::assertSame('full', $this->config('graph.preset.plain')->get('used-by-count-reach'));
    $plain = GraphPreset::load('plain');
    self::assertInstanceOf(GraphPreset::class, $plain);
    self::assertSame(Bridge\Usage\Reach::Full, Preset::fromEntity($plain)->usedByCountReach);
    self::assertSame(Bridge\Usage\Reach::Direct, Preset::fromEntity($plain)->usesCountReach);
  }

  /**
   * The first enabled preset by weight is chosen.
   */
  public function testWeight(): void {
    GraphPreset::create(['id' => 'first', 'label' => 'First', 'weight' => -1, 'used-by-reach' => 'full'])->save();
    self::assertSame('first', $this->presetFor(self::node())->id);
    self::assertSame(Bridge\Usage\Reach::Full, $this->presetFor(self::node())->usedByReach);

    $this->preset()->set('weight', -2)->save();
    self::assertSame('default', $this->presetFor(self::node())->id);

    $this->preset()->disable()->save();
    self::assertSame('first', $this->presetFor(self::node())->id);
  }

  /**
   * Tests that the conditions choose the preset.
   *
   * A preset applies to the nodes that match the preset conditions, joined by AND or OR, by the node props in the
   * graph. A preset without conditions applies to every node. A node the graph does not have matches no condition.
   */
  public function testConditions(): void {
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $article = new Node\Node(Id\NodeId::of('article'));
    $page = new Node\Node(Id\NodeId::of('page'));
    $event = new Node\Node(Id\NodeId::of('event'));
    $this->graph->upsertNode($article->id(), Props\NodeProps::of(['type' => 'node', 'bundle' => 'article', 'published' => TRUE]));
    $this->graph->upsertNode($page->id(), Props\NodeProps::of(['type' => 'node', 'bundle' => 'page', 'published' => FALSE]));
    $this->graph->upsertNode($event->id(), Props\NodeProps::of(['type' => 'node', 'bundle' => 'event', 'published' => TRUE]));

    GraphPreset::create([
      'id' => 'published-articles',
      'label' => 'Published articles',
      'weight' => -2,
      'conditions' => [
        'conjunction' => 'and',
        'conditions' => [['property' => 'bundle', 'value' => 'article'], ['property' => 'published', 'value' => TRUE]],
        'groups' => [],
      ],
    ])->save();
    GraphPreset::create([
      'id' => 'articles-or-pages',
      'label' => 'Articles or pages',
      'weight' => -1,
      'conditions' => [
        'conjunction' => 'or',
        'conditions' => [['property' => 'bundle', 'value' => 'article'], ['property' => 'bundle', 'value' => 'page']],
        'groups' => [],
      ],
    ])->save();

    self::assertSame('published-articles', $this->presetFor($article)->id);
    self::assertSame('articles-or-pages', $this->presetFor($page)->id);
    // No condition of either preset matches, so the installed preset, without conditions, is used.
    self::assertSame('default', $this->presetFor($event)->id);
    self::assertSame('default', $this->presetFor(self::node())->id);

    // When unpublished, the article matches one condition of the AND preset, not both, and still matches one condition
    // of the OR preset.
    $this->graph->upsertNode($article->id(), Props\NodeProps::of(['type' => 'node', 'bundle' => 'article', 'published' => FALSE]));
    self::assertSame('articles-or-pages', $this->presetFor($article)->id);
  }

  /**
   * Tests that the form saves the conditions.
   *
   * Each condition is a pair, with the value typed as in YAML, and empty items are skipped. The saved conditions are
   * shown as the field text, and as the starting tags of the field.
   */
  public function testFormConditions(): void {
    $form_state = (new FormState())->setValues([
      'conjunction' => 'or',
      'conditions' => "bundle: article, , published :true,id: '12', title: 'a, b'",
      'used-by-reach' => 'direct',
      'uses-reach' => 'direct',
      'used-by-count-reach' => 'full',
      'uses-count-reach' => 'full',
      'tab-counts' => 'used-by',
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);

    self::assertSame([], $form_state->getErrors());
    self::assertSame('direct', $this->preset()->get('used-by-reach'));
    self::assertSame('direct', $this->preset()->get('uses-reach'));
    self::assertSame('full', $this->preset()->get('used-by-count-reach'));
    self::assertSame('full', $this->preset()->get('uses-count-reach'));
    self::assertSame('used-by', $this->preset()->get('tab-counts'));
    self::assertSame([
      'conjunction' => 'or',
      'conditions' => [
        ['property' => 'bundle', 'value' => 'article'],
        ['property' => 'published', 'value' => TRUE],
        ['property' => 'id', 'value' => '12'],
        ['property' => 'title', 'value' => 'a, b'],
      ],
      'groups' => [],
    ], $this->preset()->get('conditions'));

    $form = $this->container->get('form_builder')->getForm($this->presetForm());
    self::assertSame('or', $form['selection']['conjunction']['#default_value']);
    $field = $form['selection']['conditions'];
    self::assertSame("bundle: article, published: true, id: '12', title: 'a, b'", $field['#value']);
    $rendered = $this->container->get('renderer')->renderInIsolation($field);
    self::assertStringContainsString(\htmlspecialchars(Json::encode([
      ['value' => 'bundle: article', 'text' => 'bundle: article'],
      ['value' => 'published: true', 'text' => 'published: true'],
      ['value' => "id: '12'", 'text' => "id: '12'"],
      ['value' => "title: 'a, b'", 'text' => "title: 'a, b'"],
    ])), (string) $rendered);
  }

  /**
   * Tests that each condition item must be a pair.
   *
   * A pair is a property name, a colon and a value that is a string, number or boolean. The error names the item, and
   * nothing is saved.
   */
  public function testFormInvalidConditions(): void {
    foreach ([': article', 'not valid: x', 'bundle: [a', 'bundle', 'type:'] as $invalid) {
      $form_state = (new FormState())->setValues([
        'conjunction' => 'and',
        'conditions' => "type: node, {$invalid}",
        'used-by-reach' => 'direct',
        'uses-reach' => 'direct',
        'op' => 'Save',
      ]);
      $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);

      self::assertSame(['conditions'], \array_keys($form_state->getErrors()), $invalid);
      self::assertStringContainsString($invalid, (string) $form_state->getErrors()['conditions']);
      self::assertSame(['conjunction' => 'and', 'conditions' => [], 'groups' => []], $this->preset()->get('conditions'));
    }
  }

  /**
   * Tests that nested groups are kept.
   *
   * The schema allows a group to contain groups, at any depth. The form keeps the groups as saved, as the form does not
   * edit groups yet.
   */
  public function testGroups(): void {
    $groups = [
      [
        'conjunction' => 'and',
        'conditions' => [['property' => 'type', 'value' => 'node'], ['property' => 'bundle', 'value' => 'article']],
        'groups' => [
          ['conjunction' => 'or', 'conditions' => [['property' => 'published', 'value' => TRUE]], 'groups' => []],
        ],
      ],
    ];
    // Saved against the schema. A kernel test fails on config that does not match the schema.
    $this->setPreset(['conditions' => ['conjunction' => 'or', 'conditions' => [['property' => 'type', 'value' => 'media']], 'groups' => $groups]]);

    $form_state = (new FormState())->setValues([
      'conjunction' => 'or',
      'conditions' => 'type: file',
      'used-by-reach' => 'direct',
      'uses-reach' => 'direct',
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);

    self::assertSame([], $form_state->getErrors());
    self::assertSame([
      'conjunction' => 'or',
      'conditions' => [['property' => 'type', 'value' => 'file']],
      'groups' => $groups,
    ], $this->preset()->get('conditions'));
  }

  /**
   * Tests that the form duplicates presets.
   *
   * The duplicate is a new preset with the settings of the original, named "Duplicate of" the original, with the
   * highest weight. So the original stays the preset of the node. The original is unchanged.
   */
  public function testDuplicate(): void {
    $this->setPreset([
      'conditions' => ['conjunction' => 'or', 'conditions' => [['property' => 'type', 'value' => 'media']], 'groups' => []],
      'uses-reach' => 'full',
      'used-by-count-reach' => 'full',
      'layout' => GraphTabLayout::fromText('used-by | uses')->toConfig(),
    ]);
    GraphPreset::create(['id' => 'heavy', 'label' => 'Heavy', 'weight' => 5])->save();
    $original = $this->preset()->toArray();
    $form_object = fn (): EntityFormInterface => $this->container->get('entity_type.manager')->getFormObject('graph_preset', 'duplicate')->setEntity($this->preset());

    $form = $this->container->get('form_builder')->getForm($form_object());
    self::assertSame('Duplicate of Default', $form['label']['#default_value']);
    self::assertNull($form['id']['#default_value']);
    self::assertFalse($form['id']['#disabled']);

    $form_state = (new FormState())->setValues(['label' => 'Copy', 'id' => 'copy', 'op' => 'Save']);
    $this->container->get('form_builder')->submitForm($form_object(), $form_state);
    self::assertSame([], $form_state->getErrors());

    $copy = GraphPreset::load('copy');
    self::assertInstanceOf(GraphPreset::class, $copy);
    self::assertSame('Copy', $copy->label());
    self::assertSame(6, $copy->getWeight());
    self::assertNotSame($original['uuid'], $copy->uuid());
    // The form saves the selectors of a role in the order of the form rows.
    $roles = ['used-by-anchors', 'used-by-carriers', 'uses-anchors', 'uses-carriers'];
    $sorted = static function (mixed $selectors): array {
      self::assertIsArray($selectors);
      \usort($selectors, static fn (mixed $a, mixed $b): int => \serialize($a) <=> \serialize($b));
      return $selectors;
    };
    foreach ($roles as $role) {
      self::assertSame($sorted($original[$role]), $sorted($copy->get($role)));
    }
    $settings = static fn (array $values): array => \array_diff_key($values, \array_flip(['uuid', 'id', 'label', 'weight', ...$roles]));
    self::assertSame($settings($original), $settings($copy->toArray()));
    self::assertSame($original, $this->preset()->toArray());
  }

  /**
   * Tests that the preset of a listener is used when the preset has the lowest weight.
   *
   * The event gives the listener the node.
   */
  public function testListener(): void {
    $added = new Preset('added', [], [], [], [], Bridge\Usage\Reach::Full, Bridge\Usage\Reach::Full, Bridge\Usage\Reach::Full, Bridge\Usage\Reach::Full, GraphTabCounts::None, GraphTabLayout::defaults());
    $nodes = [];
    $this->container->get('event_dispatcher')->addListener(CollectPresetsEvent::class, static function (CollectPresetsEvent $event) use ($added, &$nodes): void {
      $nodes[] = $event->node;
      $event->add($added, 10, Url::fromRoute('<front>'));
    });

    // The installed preset has a weight of 0.
    self::assertSame('default', $this->presetFor(self::node())->id);
    $this->preset()->set('weight', 11)->save();
    $chosen = $this->presetFor(self::node());
    self::assertSame('added', $chosen->id);
    self::assertSame('<front>', $chosen->editUrl?->getRouteName());
    self::assertNull($added->editUrl);
    self::assertEquals([self::node(), self::node()], $nodes);

    // With no preset saved, the preset of the listener is used.
    $this->preset()->delete();
    self::assertSame('added', $this->presetFor(self::node())->id);
    // The defaults have no edit URL.
    self::assertNull(Preset::defaults()->editUrl);
  }

  /**
   * Tests that the presets are sorted by weight, lowest first, and presets with equal weights stay in the order added.
   */
  public function testEventOrder(): void {
    $preset = static fn (string $id): Preset => new Preset($id, [], [], [], [], Bridge\Usage\Reach::Direct, Bridge\Usage\Reach::Direct, Bridge\Usage\Reach::Direct, Bridge\Usage\Reach::Direct, GraphTabCounts::None, GraphTabLayout::defaults());
    $event = new CollectPresetsEvent(self::node());
    self::assertNull($event->first());

    $event->add($preset('heavy'), 5);
    $event->add($preset('first-zero'));
    $event->add($preset('light'), -5);
    $event->add($preset('second-zero'), 0);
    self::assertSame(['light', 'first-zero', 'second-zero', 'heavy'], \array_map(static fn (Preset $preset): ?string => $preset->id, $event->presets()));
    self::assertSame('light', $event->first()?->id);
  }

  /**
   * Tests that the defaults are used when no preset is chosen, with the same settings as the installed preset.
   */
  public function testNoPreset(): void {
    $this->preset()->delete();
    $preset = $this->presetFor(self::node());
    self::assertNull($preset->id);
    self::assertEquals(Preset::defaults(), $preset);

    GraphPreset::create(['id' => 'disabled', 'label' => 'Disabled', 'status' => FALSE])->save();
    self::assertNull($this->presetFor(self::node())->id);
  }

  private static function node(): Bridge\Node\UrlNode {
    return new Bridge\Node\UrlNode('https://example.com/', 'https://example.com/');
  }

}
