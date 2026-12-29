<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Plan;

use Drupal\node\Entity\Node;
use Drupal\bundle_class_generator\Plan\Accessor;
use Drupal\bundle_class_generator\Plan\Concept;
use Drupal\bundle_class_generator\Plan\Layer;
use Drupal\bundle_class_generator\Plan\Plan;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\Plan\PlanResolver;
use Drupal\bundle_class_generator\Plan\ResolvedBundle;
use Drupal\bundle_class_generator\Plan\ResolvedConcept;
use Drupal\bundle_class_generator\Registry\Bundle;
use Drupal\bundle_class_generator\Registry\FieldRegistry;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\BodyContractTrait;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\CaptionTrait;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\HandWrittenTrait;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\ImageCaptionTrait;
use Drupal\Tests\bundle_class_generator\Unit\Traits\PlanFixtureTrait;
use Drupal\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests resolving a plan against the fields of each layer's source.
 */
#[CoversClass(PlanResolver::class)]
#[Group('bundle_class_generator')]
class PlanResolverTest extends UnitTestCase {

  use PlanFixtureTrait;

  /**
   * Traits loaded from a file, 2 of them declared on 1 line.
   */
  protected const string TRAIT_IDENTITY_SOURCE = <<<'PHP'
    <?php

    namespace BcgTraitIdentity;

    trait SameLineCaptionTrait { public function getCaption(): string { return 'a'; } } trait SameLineLabelTrait { public function getCaption(): string { return 'b'; } }

    trait InnerCaptionTrait {
      public function getCaption(): string {
        return 'c';
      }
    }

    trait OuterCaptionTrait {
      use InnerCaptionTrait;
    }

    trait OuterLabelTrait {
      use InnerCaptionTrait;
    }

    PHP;

  /**
   * Tests every disagreement between a plan and its fields is reported.
   *
   * @param \Drupal\bundle_class_generator\Plan\Plan $plan
   *   The plan.
   * @param array<string, \Drupal\bundle_class_generator\Registry\FieldRegistry> $registries
   *   The registries, keyed by module.
   * @param string $expected
   *   An error the resolution reports.
   */
  #[DataProvider('dataProviderResolveErrors')]
  public function testResolveErrors(Plan $plan, array $registries, string $expected): void {
    // Prepare.
    $resolver = new PlanResolver();

    // Act.
    try {
      $resolver->resolve($plan, $registries);
      $this->fail('The plan resolved without errors.');
    }
    catch (PlanException $exception) {
      // Assert.
      $this->assertContains($expected, $exception->errors);
      $this->assertStringContainsString($expected, $exception->getMessage());
    }
  }

  /**
   * Data provider for testResolveErrors.
   */
  public static function dataProviderResolveErrors(): \Iterator {
    $upstream = self::upstreamRegistry();
    $site = self::siteRegistry();

    yield 'entity type not covered by the source' => [
      new Plan('concept_trait', [self::upstreamLayer(['entityTypes' => ['node' => ['field_n_'], 'paragraph' => ['field_p_'], 'media' => []]])]),
      ['ct' => $upstream],
      'Layer ct lists entity type media, which its source does not cover.',
    ];

    $related = self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_related', 'entity_reference', ['page'], -1, NodeInterface::class),
      self::field('paragraph.field_p_related', 'entity_reference', ['card'], -1, NodeInterface::class),
    ]);

    yield 'shared concept with an ID getter on 1 entity type' => [
      new Plan('concept_trait', [self::upstreamLayer([
        'concepts' => ['Related' => new Concept('Related', Concept::SHARED, 'related', ['Related' => ['node' => 'field_n_related', 'paragraph' => 'field_p_related']])],
        'idGetters' => ['field_n_related' => 'RelatedIds'],
      ])]),
      ['ct' => $related],
      'Concept Related gives Related an ID getter on some entity types only, or different ones. Give every mapped field the same ID getter.',
    ];

    yield 'plain methods that differ only in case' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['methodNames' => ['field_n_one' => 'Title2', 'field_n_two' => 'TITLE2']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_n_one', 'string', ['page']), self::field('node.field_n_two', 'string', ['page'])])],
      'node.page gets getTitle2() from field field_n_one and field field_n_two. Give the methods different names in the plan.',
    ];

    $odd_field = self::registry([self::nodeType()], [self::field("node.field_n_a'b", 'string', ['page'])]);

    yield 'plain field name that is not a machine name' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']])]),
      ['ct' => $odd_field],
      "node.field_n_a'b has a field name that is not a machine name, so generated code cannot hold it. Rename the field, or exclude it.",
    ];

    yield 'concept field name that is not a machine name' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['concepts' => ['Odd' => self::concept('Odd', Concept::SHARED, ['Odd' => ['node' => "field_n_a'b"]])]])]),
      ['ct' => $odd_field],
      "node.field_n_a'b has a field name that is not a machine name, so generated code cannot hold it. Rename the field, or exclude it.",
    ];

    yield 'plain method name that is not valid in PHP' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['methodNames' => ['field_n_one' => 'One()']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_n_one', 'string', ['page'])])],
      'node.field_n_one gets the method name One(), which is not valid in PHP. Give the field another name under "method_names" in layer ct.',
    ];

    yield 'ID getter that is not valid in PHP' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['idGetters' => ['field_n_tags' => 'Tag Ids']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_n_tags', 'entity_reference', ['page'], -1, TermInterface::class)])],
      'node.field_n_tags has the ID getter Tag Ids, which is not valid in PHP. Give it another name in the plan.',
    ];

    yield 'bundle name that is not a machine name' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_n_one', 'string', ["pa'ge"])])],
      "node.pa'ge has a bundle name that is not a machine name, so generated code cannot hold it. Rename the bundle.",
    ];

    yield 'bundle class name that is not valid in PHP' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_n_one', 'string', ['2col'])])],
      'node.2col gets the class 2col, which PHP cannot declare. Give the bundle another "class" under "bundles" in layer ct.',
    ];

    yield 'bundle class name that is a reserved word' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_n_one', 'string', ['list'])])],
      'node.list gets the class List, which PHP cannot declare. Give the bundle another "class" under "bundles" in layer ct.',
    ];

    yield 'override method replacing an inherited method of another field' => [
      new Plan('concept_trait', [self::upstreamLayer(), self::layer('site', ['node' => ['field_n_', 'field_s_']], ['methodNames' => ['field_s_client' => 'Body']])]),
      ['ct' => $upstream, 'site' => $site],
      'node.page gets getBody() from field field_s_client, which replaces the inherited method that reads field_n_body. Give the method another name in the plan.',
    ];

    $restored = self::registry([self::nodeType(), self::paragraphType()], [self::field('node.field_n_body', 'string', ['page'])]);

    yield 'upstream field stored differently in the site' => [
      new Plan('concept_trait', [self::upstreamLayer(), self::layer('site', ['node' => ['field_n_']])]),
      ['ct' => $upstream, 'site' => $restored],
      'node.field_n_body is stored differently in the sources of layers ct and site, so the inherited accessor has the wrong shape. Align the storage, or exclude the field in layer ct.',
    ];

    yield 'upstream field stored differently in the site that excludes it' => [
      new Plan('concept_trait', [self::upstreamLayer(), self::layer('site', ['node' => ['field_n_']], ['exclude' => ['field_n_body']])]),
      ['ct' => $upstream, 'site' => $restored],
      'node.field_n_body is stored differently in the sources of layers ct and site, so the inherited accessor has the wrong shape. Align the storage, or exclude the field in layer ct.',
    ];

    $single_tags = self::registry([self::nodeType()], [self::field('node.field_n_tags', 'entity_reference', ['page'], 1, TermInterface::class)]);
    $multi_tags = self::registry([self::nodeType()], [self::field('node.field_n_tags', 'entity_reference', ['page'], -1, TermInterface::class)]);

    yield 'field stored differently from the middle layer that reads it' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['exclude' => ['field_n_tags']]), self::layer('theme', ['node' => ['field_n_']]), self::layer('site', ['node' => ['field_n_']])]),
      ['ct' => $single_tags, 'theme' => $single_tags, 'site' => $multi_tags],
      'node.field_n_tags is stored differently in the sources of layers theme and site, so the inherited accessor has the wrong shape. Align the storage, or exclude the field in layer theme.',
    ];

    $single_related = self::registry([self::nodeType()], [self::field('node.field_n_related', 'entity_reference', ['event', 'page'], 1, NodeInterface::class)]);
    $multi_related = self::registry([self::nodeType()], [self::field('node.field_n_related', 'entity_reference', ['event', 'page'], -1, NodeInterface::class)]);

    yield 'lower concept adopted for a field stored differently' => [
      new Plan('concept_trait', [
        self::layer('ct', ['node' => ['field_n_']], ['concepts' => ['Related' => self::concept('Related', 'node', ['Related' => ['node' => 'field_n_related']])], 'exclude' => ['field_n_related']]),
        self::layer('site', ['node' => ['field_n_']]),
      ]),
      ['ct' => $single_related, 'site' => $multi_related],
      'node.field_n_related is stored differently in the sources of layers ct and site, so the accessor of concept Related has the wrong shape. Align the storage, or exclude the field in layer site.',
    ];

    yield 'concept mapping an entity type the layer does not list' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['concepts' => ['Caption' => self::concept('Caption', Concept::SHARED, ['Caption' => ['paragraph' => 'field_p_title']])]])]),
      ['ct' => $upstream],
      'Concept Caption maps Caption to paragraph.field_p_title, but layer ct does not list entity type paragraph. Add it under "entity_types", or remove the mapping.',
    ];

    yield 'bundles that differ only by a bundle prefix' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['bundlePrefixes' => ['site_']])]),
      ['ct' => self::registry([self::nodeType()], [], ['node.page', 'node.site_page'])],
      'node.page and node.site_page get the same class Page. Give all but 1 of them another "class" under "bundles" in layer ct.',
    ];

    yield 'bundle class named like the generated base class' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']])]),
      ['ct' => self::registry([self::nodeType()], [], ['node.abstract_node'])],
      'node.abstract_node gets the class AbstractNode, which layer ct generates for entity type node. Give the bundle another "class" under "bundles" in layer ct.',
    ];

    yield 'bundle class named like the generated entity interface' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['bundlePrefixes' => ['bcg_']])]),
      ['ct' => self::registry([self::nodeType()], [], ['node.bcg_node_interface'])],
      'node.bcg_node_interface gets the class NodeInterface, which layer ct generates for entity type node. Give the bundle another "class" under "bundles" in layer ct.',
    ];

    $subtitle = ['concepts' => ['Subtitle' => self::concept('Subtitle', 'node', ['Subtitle' => ['node' => 'field_n_subtitle']])]];
    $subtitle_registry = self::registry([self::nodeType()], [self::field('node.field_n_subtitle', 'string', ['article', 'subtitle_field_interface', 'subtitle_field_trait'])]);

    yield 'bundle class named like a concept trait' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], $subtitle)]),
      ['ct' => $subtitle_registry],
      'node.subtitle_field_trait gets the class SubtitleFieldTrait, which concept Subtitle generates for entity type node. Give the bundle another "class" under "bundles" in layer ct.',
    ];

    yield 'bundle class named like a concept interface' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], $subtitle)]),
      ['ct' => $subtitle_registry],
      'node.subtitle_field_interface gets the class SubtitleFieldInterface, which concept Subtitle generates for entity type node. Give the bundle another "class" under "bundles" in layer ct.',
    ];

    yield 'hand-written traits declaring the same method' => [
      new Plan('concept_trait', [self::upstreamLayer(['traits' => ['node.event' => [CaptionTrait::class, ImageCaptionTrait::class]]])]),
      ['ct' => $upstream],
      'node.event gets getCaption() from trait ' . CaptionTrait::class . ' and trait ' . ImageCaptionTrait::class . '. Rename the method in a hand-written trait, or give the accessor another name in the plan.',
    ];

    yield 'hand-written trait declaring a generated plain method' => [
      new Plan('concept_trait', [self::upstreamLayer(['traits' => ['node.page' => [CaptionTrait::class]]])]),
      ['ct' => $upstream],
      'node.page gets getBody() from field field_n_body and trait ' . CaptionTrait::class . '. Rename the method in a hand-written trait, or give the accessor another name in the plan.',
    ];

    yield 'hand-written trait declaring a generated concept method' => [
      new Plan('concept_trait', [self::upstreamLayer(['traits' => ['node.event' => [CaptionTrait::class]], 'concepts' => self::upstreamConcepts(['Summary' => self::concept('Summary', 'node', ['Caption' => ['node' => 'field_n_summary']])])])]),
      ['ct' => $upstream],
      'node.event gets getCaption() from concept Summary and trait ' . CaptionTrait::class . '. Rename the method in a hand-written trait, or give the accessor another name in the plan.',
    ];

    yield 'manual concept not declared' => [
      new Plan('concept_trait', [self::upstreamLayer(['manual' => ['Missing']])]),
      ['ct' => $upstream],
      'Layer ct marks concept Missing as manual, but declares no such concept.',
    ];

    yield 'concept declared twice across layers' => [
      new Plan('concept_trait', [self::upstreamLayer(), self::siteLayer(['concepts' => ['Summary' => self::concept('Summary', 'node', ['Tag' => ['node' => 'field_s_tag']])]])]),
      ['ct' => $upstream, 'site' => $site],
      'Layer site declares concept Summary, which layer ct already declares. Rename one of them.',
    ];

    yield 'bad scope' => [
      new Plan('concept_trait', [self::upstreamLayer(['concepts' => self::upstreamConcepts(['Summary' => self::concept('Summary', 'media', ['Summary' => ['node' => 'field_n_summary']])])])]),
      ['ct' => $upstream],
      'Concept Summary has scope media. Use "shared" or an entity type of layer ct.',
    ];

    yield 'concept field not shipped' => [
      new Plan('concept_trait', [self::upstreamLayer(['concepts' => self::upstreamConcepts(['Summary' => self::concept('Summary', 'node', ['Summary' => ['node' => 'field_n_summary'], 'Missing' => ['node' => 'field_n_missing']])])])]),
      ['ct' => $upstream],
      'Concept Summary names node.field_n_missing, which the source of layer ct does not ship. Remove it from the concept.',
    ];

    yield 'concept field owned by a lower layer' => [
      new Plan('concept_trait', [self::upstreamLayer(), self::siteLayer(['concepts' => self::siteConcepts(['SiteSummary' => self::concept('SiteSummary', 'node', ['SiteSummary' => ['node' => 'field_n_summary']])])])]),
      ['ct' => $upstream, 'site' => $site],
      'Concept SiteSummary names node.field_n_summary, which layer ct owns. Declare the concept in that layer.',
    ];

    $mixed = self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_weight', 'integer', ['event', 'page']),
      self::field('paragraph.field_p_weight', 'string', ['card', 'teaser']),
    ]);

    yield 'different field types across entity types' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_'], 'paragraph' => ['field_p_']], ['concepts' => ['Weight' => self::concept('Weight', Concept::SHARED, ['Weight' => ['node' => 'field_n_weight', 'paragraph' => 'field_p_weight']])]])]),
      ['ct' => $mixed],
      'Concept Weight reads Weight with different field types. Split it into a concept per entity type.',
    ];

    $targets = self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_parent', 'entity_reference', ['event', 'page'], 1, NodeInterface::class),
      self::field('paragraph.field_p_parent', 'entity_reference', ['card', 'teaser'], 1, TermInterface::class),
    ]);

    yield 'different reference targets across entity types' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_'], 'paragraph' => ['field_p_']], ['concepts' => ['Parent' => self::concept('Parent', Concept::SHARED, ['Parent' => ['node' => 'field_n_parent', 'paragraph' => 'field_p_parent']])]])]),
      ['ct' => $targets],
      'Concept Parent reads Parent with different field types. Split it into a concept per entity type.',
    ];

    yield 'shared field in no concept' => [
      new Plan('concept_trait', [self::upstreamLayer(['concepts' => self::upstreamConcepts(['Summary' => NULL])])]),
      ['ct' => $upstream],
      'node.field_n_summary is on 2 bundles but in no concept. Add it to a concept of layer ct.',
    ];

    yield 'partial concept carry' => [
      new Plan('concept_trait', [self::upstreamLayer(['concepts' => self::upstreamConcepts(['Summary' => self::concept('Summary', 'node', ['Summary' => ['node' => 'field_n_summary'], 'Body' => ['node' => 'field_n_body']])])])]),
      ['ct' => $upstream],
      'node.event carries only part of concept Summary: field_n_summary. Split the concept, or add the missing fields to the bundle.',
    ];

    yield 'core getter collision in a concept' => [
      new Plan('concept_trait', [self::upstreamLayer(['concepts' => self::upstreamConcepts(['Summary' => self::concept('Summary', 'node', ['Title' => ['node' => 'field_n_summary']])])])]),
      ['ct' => $upstream],
      Node::class . '::getTitle() exists. Give the method another name in the plan.',
    ];

    yield 'core setter collision in a concept' => [
      new Plan('concept_trait', [self::upstreamLayer(['concepts' => self::upstreamConcepts(['Summary' => self::concept('Summary', 'node', ['Title' => ['node' => 'field_n_summary']])])])]),
      ['ct' => $upstream],
      Node::class . '::setTitle() exists. Give the method another name in the plan.',
    ];

    yield 'shared concept mapping a method on 1 entity type only' => [
      new Plan('concept_trait', [self::upstreamLayer(['concepts' => self::upstreamConcepts(['Shared' => new Concept('Shared', Concept::SHARED, 'shared', ['Heading' => ['node' => 'field_n_summary'], 'Caption' => ['paragraph' => 'field_p_title']])])])]),
      ['ct' => $upstream],
      'Concept Shared maps Caption on some entity types but not on node. Map every method on every entity type, or split the concept.',
    ];

    yield 'ID getter replacing a core method' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['idGetters' => ['field_n_tags' => 'Title']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_n_tags', 'entity_reference', ['page'], -1, TermInterface::class)])],
      Node::class . '::getTitle() exists. Give the ID getter of node.field_n_tags another name in the plan.',
    ];

    yield 'core method collision on a plain method' => [
      new Plan('concept_trait', [self::upstreamLayer(['methodNames' => ['field_n_body' => 'Title']])]),
      ['ct' => $upstream],
      Node::class . '::getTitle() exists. Give the method another name in the plan.',
    ];

    yield 'default method name of a field trait helper' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => []])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_field_boolean', 'boolean', ['page'])])],
      'FieldTrait::getFieldBoolean() exists. Give the method of node.field_field_boolean another name in the plan.',
    ];

    yield 'explicit method name of a field trait helper in another letter case' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => []], ['methodNames' => ['field_dates' => 'FIELDdate']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_dates', 'datetime', ['page'])])],
      'FieldTrait::getFIELDdate() exists. Give the method of node.field_dates another name in the plan.',
    ];

    yield 'field trait helper collision in a concept' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => []], ['concepts' => ['Links' => self::concept('Links', 'node', ['FieldLinks' => ['node' => 'field_links']])]])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_links', 'link', ['event', 'page'], -1)])],
      'FieldTrait::getFieldLinks() exists. Give the method of node.field_links another name in the plan.',
    ];

    yield 'ID getter named like a field trait helper' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => []], ['idGetters' => ['field_tags' => 'FieldTargetIds']])]),
      ['ct' => self::registry([self::nodeType()], [self::field('node.field_tags', 'entity_reference', ['page'], -1, TermInterface::class)])],
      'FieldTrait::getFieldTargetIds() exists. Give the ID getter of node.field_tags another name in the plan.',
    ];

    $unknown = self::registry([self::nodeType()], [
      self::field('node.field_n_summary', 'geofield', ['event', 'page']),
      self::field('node.field_n_body', 'geofield', ['page']),
    ]);

    yield 'unknown field kind in a concept' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['concepts' => ['Summary' => self::concept('Summary', 'node', ['Summary' => ['node' => 'field_n_summary']])]])]),
      ['ct' => $unknown],
      'node.field_n_summary: Field type geofield has no accessor kind. Exclude the field, or add a kind for it.',
    ];

    yield 'unknown field kind on a plain field' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['concepts' => ['Summary' => self::concept('Summary', 'node', ['Summary' => ['node' => 'field_n_summary']])]])]),
      ['ct' => $unknown],
      'node.field_n_body: Field type geofield has no accessor kind. Exclude the field, or add a kind for it.',
    ];

    yield 'id getter on a concept field without target IDs' => [
      new Plan('concept_trait', [self::upstreamLayer(['idGetters' => ['field_n_summary' => 'SummaryIds']])]),
      ['ct' => $upstream],
      'node.field_n_summary has the ID getter SummaryIds, but only multi-value reference fields have one. Remove it from the plan.',
    ];

    yield 'id getter on a plain field without target IDs' => [
      new Plan('concept_trait', [self::upstreamLayer(['idGetters' => ['field_n_body' => 'BodyIds']])]),
      ['ct' => $upstream],
      'node.field_n_body has the ID getter BodyIds, but only multi-value reference fields have one. Remove it from the plan.',
    ];

    yield 'missing hand-written trait by short name' => [
      new Plan('concept_trait', [self::upstreamLayer(['traits' => ['node.page' => ['PageExtraTrait']]])]),
      ['ct' => $upstream],
      'node.page lists the hand-written trait Drupal\ct\Entity\Node\PageExtraTrait, which does not exist. Create it before generating.',
    ];

    yield 'missing hand-written trait by fully qualified name' => [
      new Plan('concept_trait', [self::upstreamLayer(['traits' => ['node.page' => ['\Drupal\ct\Missing\MissingTrait']]])]),
      ['ct' => $upstream],
      'node.page lists the hand-written trait Drupal\ct\Missing\MissingTrait, which does not exist. Create it before generating.',
    ];
  }

  /**
   * Tests plans that look close to an error resolve without one.
   *
   * @param \Drupal\bundle_class_generator\Plan\Plan $plan
   *   The plan.
   * @param array<string, \Drupal\bundle_class_generator\Registry\FieldRegistry> $registries
   *   The registries, keyed by module.
   */
  #[DataProvider('dataProviderResolveAccepted')]
  public function testResolveAccepted(Plan $plan, array $registries): void {
    // Act.
    $layers = (new PlanResolver())->resolve($plan, $registries);

    // Assert.
    $this->assertCount(count($plan->layers), $layers);
  }

  /**
   * Data provider for testResolveAccepted.
   */
  public static function dataProviderResolveAccepted(): \Iterator {
    $single_tags = self::registry([self::nodeType()], [self::field('node.field_n_tags', 'entity_reference', ['page'], 1, TermInterface::class)]);

    yield 'field the middle layer reads stored the same in the site' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['exclude' => ['field_n_tags']]), self::layer('theme', ['node' => ['field_n_']]), self::layer('site', ['node' => ['field_n_']])]),
      ['ct' => $single_tags, 'theme' => $single_tags, 'site' => $single_tags],
    ];

    yield 'hand-written trait requiring a generated plain method' => [
      new Plan('concept_trait', [self::upstreamLayer(['traits' => ['node.page' => [BodyContractTrait::class]]])]),
      ['ct' => self::upstreamRegistry()],
    ];

    yield 'bundle class named like a base class another layer generates' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']]), self::layer('site', ['node' => ['field_n_']])]),
      ['ct' => self::registry([self::nodeType()], [], ['node.page']), 'site' => self::registry([self::nodeType()], [], ['node.abstract_node'])],
    ];

    yield 'bundle prefix with a class name that tells the bundles apart' => [
      new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']], ['bundlePrefixes' => ['site_'], 'classNames' => ['node.site_page' => 'SitePage']])]),
      ['ct' => self::registry([self::nodeType()], [], ['node.page', 'node.site_page'])],
    ];
  }

  /**
   * Tests trait methods are told apart by the trait that declares them.
   *
   * The traits share 1 file, and 2 of them share 1 line.
   *
   * @param list<string> $traits
   *   The hand-written traits of node.event.
   * @param list<string> $expected
   *   The expected trait collision errors.
   */
  #[DataProvider('dataProviderResolveTraitIdentity')]
  public function testResolveTraitIdentity(array $traits, array $expected): void {
    // Prepare.
    if (!trait_exists('BcgTraitIdentity\SameLineCaptionTrait')) {
      $root = vfsStream::setup('root', NULL, ['traits.php' => self::TRAIT_IDENTITY_SOURCE]);
      require $root->url() . '/traits.php';
    }

    $plan = new Plan('concept_trait', [self::upstreamLayer(['traits' => ['node.event' => $traits]])]);

    // Act.
    try {
      (new PlanResolver())->resolve($plan, ['ct' => self::upstreamRegistry()]);
      $errors = [];
    }
    catch (PlanException $exception) {
      $errors = $exception->errors;
    }

    // Assert.
    $this->assertSame($expected, $errors);
  }

  /**
   * Data provider for testResolveTraitIdentity.
   */
  public static function dataProviderResolveTraitIdentity(): \Iterator {
    yield 'traits declared on 1 line' => [
      ['\BcgTraitIdentity\SameLineCaptionTrait', '\BcgTraitIdentity\SameLineLabelTrait'],
      ['node.event gets getCaption() from trait BcgTraitIdentity\SameLineCaptionTrait and trait BcgTraitIdentity\SameLineLabelTrait. Rename the method in a hand-written trait, or give the accessor another name in the plan.'],
    ];

    yield 'traits sharing 1 inner trait' => [
      ['\BcgTraitIdentity\OuterCaptionTrait', '\BcgTraitIdentity\OuterLabelTrait'],
      [],
    ];
  }

  /**
   * Tests every error is reported once, together with the others.
   */
  public function testResolveReportsEveryErrorOnce(): void {
    // Prepare.
    $layer = self::upstreamLayer([
      'manual' => ['Missing'],
      'concepts' => self::upstreamConcepts(['Summary' => self::concept('Summary', 'node', ['Title' => ['node' => 'field_n_summary']])]),
      'methodNames' => ['field_n_body' => 'Title'],
    ]);

    // Act.
    try {
      (new PlanResolver())->resolve(new Plan('concept_trait', [$layer]), ['ct' => self::upstreamRegistry()]);
      $this->fail('The plan resolved without errors.');
    }
    catch (PlanException $exception) {
      // Assert.
      $this->assertSame([
        'Layer ct marks concept Missing as manual, but declares no such concept.',
        Node::class . '::getTitle() exists. Give the method another name in the plan.',
        Node::class . '::setTitle() exists. Give the method another name in the plan.',
        'node.page gets getTitle() from concept Summary and field field_n_body. Give the methods different names in the plan.',
      ], $exception->errors);
    }
  }

  /**
   * Tests a plan whose layer has no registry is refused.
   */
  public function testResolveMissingRegistry(): void {
    // Assert.
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('No field registry was given for layer site.');

    // Act.
    (new PlanResolver())->resolve(new Plan('concept_trait', [self::upstreamLayer(), self::siteLayer()]), ['ct' => self::upstreamRegistry()]);
  }

  /**
   * Tests a partial concept carry is allowed when a full concept covers it.
   */
  public function testResolvePartialCarryCoveredByAnotherConcept(): void {
    // Prepare.
    $concepts = self::upstreamConcepts([
      'Banner' => self::concept('Banner', 'node', ['BannerSummary' => ['node' => 'field_n_summary'], 'Body' => ['node' => 'field_n_body']]),
      'Summary' => self::concept('Summary', 'node', ['Summary' => ['node' => 'field_n_summary']]),
    ]);

    // Act.
    $layers = (new PlanResolver())->resolve(new Plan('concept_trait', [self::upstreamLayer(['concepts' => $concepts])]), ['ct' => self::upstreamRegistry()]);

    // Assert.
    $bundles = self::describeBundles($layers[0]->bundles);
    $this->assertSame(['Summary'], $bundles['node.event']['concepts']);
    $this->assertSame(['Banner', 'Summary'], $bundles['node.page']['concepts']);
    $this->assertSame([], $bundles['node.page']['plain']);
  }

  /**
   * Tests an unsupported field in a concept is reported once.
   *
   * The supported mapping that follows is compared with nothing, so no
   * different-field-types error follows the unsupported one.
   */
  public function testResolveReportsUnsupportedKindOnce(): void {
    // Prepare.
    $registry = self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_price', 'decimal', ['page']),
      self::field('paragraph.field_p_price', 'string', ['card']),
    ]);
    $concept = new Concept('Price', Concept::SHARED, 'price', ['Price' => ['node' => 'field_n_price', 'paragraph' => 'field_p_price']]);

    // Act.
    try {
      (new PlanResolver())->resolve(new Plan('concept_trait', [self::upstreamLayer(['concepts' => ['Price' => $concept]])]), ['ct' => $registry]);
      $this->fail('The plan was accepted.');
    }
    catch (PlanException $exception) {
      // Assert.
      $this->assertSame(['node.field_n_price: Field type decimal has no accessor kind. Exclude the field, or add a kind for it.'], $exception->errors);
    }
  }

  /**
   * Tests an override reads an upstream field its parent class lacks.
   *
   * The site adds an upstream field to an upstream bundle that does not ship
   * it, so the field stays owned upstream but the parent class lacks a method.
   */
  public function testResolveOverrideCoversUpstreamFieldParentLacks(): void {
    // Prepare.
    $site = self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_summary', 'string_long', ['event', 'page']),
      self::field('node.field_n_body', 'text_long', ['event', 'page']),
      self::field('paragraph.field_p_title', 'string', ['card', 'teaser']),
    ]);
    $plan = new Plan('concept_trait', [self::upstreamLayer(), self::layer('site', ['node' => ['field_n_']], ['concepts' => []])]);

    // Act.
    $layers = (new PlanResolver())->resolve($plan, ['ct' => self::upstreamRegistry(), 'site' => $site]);

    // Assert.
    $this->assertSame(['node.event' => ['class' => 'Event', 'parent' => 'ct:Event', 'concepts' => [], 'plain' => ['field_n_body:Body:text:'], 'traits' => []]], self::describeBundles($layers[1]->bundles), 'The page class already reads the body, so only the event gets an override.');
  }

  /**
   * Tests a field the upstream layer excludes may change shape in the site.
   *
   * No upstream accessor reads the field, so the site generates its own.
   */
  public function testResolveExcludedUpstreamFieldStoredDifferently(): void {
    // Prepare.
    $site = self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_summary', 'string_long', ['event', 'page']),
      self::field('node.field_n_body', 'integer', ['page']),
      self::field('paragraph.field_p_title', 'string', ['card', 'teaser']),
    ]);
    $plan = new Plan('concept_trait', [self::upstreamLayer(['exclude' => ['field_n_body']]), self::layer('site', ['node' => ['field_n_']], ['concepts' => []])]);

    // Act.
    $layers = (new PlanResolver())->resolve($plan, ['ct' => self::upstreamRegistry(), 'site' => $site]);

    // Assert.
    $this->assertSame(['node.page' => ['class' => 'Page', 'parent' => 'ct:Page', 'concepts' => [], 'plain' => ['field_n_body:Body:int:'], 'traits' => []]], self::describeBundles($layers[1]->bundles));
  }

  /**
   * Tests a bundle field the source does not describe gets no accessor.
   */
  public function testResolveSkipsUndescribedField(): void {
    // Prepare.
    $registry = new FieldRegistry([self::nodeType()], [new Bundle('node', 'page', 'Page', ['field_n_body', 'field_n_ghost'])], [self::field('node.field_n_body', 'text_long', ['page'])]);

    // Act.
    $layers = (new PlanResolver())->resolve(new Plan('concept_trait', [self::layer('ct', ['node' => ['field_n_']])]), ['ct' => $registry]);

    // Assert.
    $this->assertSame(['node.page' => ['class' => 'Page', 'parent' => NULL, 'concepts' => [], 'plain' => ['field_n_body:Body:text:'], 'traits' => []]], self::describeBundles($layers[0]->bundles));
  }

  /**
   * Tests resolving a 1-layer plan.
   */
  public function testResolveSingleLayer(): void {
    // Prepare.
    $registry = self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_summary', 'string_long', ['event', 'page']),
      self::field('node.field_n_heading', 'string', ['event', 'page']),
      self::field('node.field_n_body', 'text_long', ['page']),
      self::field('node.field_n_related', 'entity_reference', ['page'], -1, NodeInterface::class),
      self::field('node.field_n_legacy', 'geofield', ['event', 'page']),
      self::field('paragraph.field_p_title', 'string', ['card', 'teaser']),
    ], ['node.landing']);
    $layer = self::layer('ct', ['node' => ['field_n_'], 'paragraph' => ['field_p_']], [
      'concepts' => [
        'Summary' => self::concept('Summary', 'node', ['Summary' => ['node' => 'field_n_summary']]),
        'Heading' => self::concept('Heading', Concept::SHARED, ['Heading' => ['paragraph' => 'field_p_title', 'node' => 'field_n_heading']]),
      ],
      'manual' => ['Summary'],
      'idGetters' => ['field_n_related' => 'RelatedIds'],
      'methodNames' => ['field_n_related' => 'RelatedContent'],
      'traits' => ['node.page' => ['\\' . HandWrittenTrait::class]],
      'classNames' => ['paragraph.teaser' => 'TeaserCard'],
      'exclude' => ['field_n_leg*'],
    ]);

    // Act.
    $layers = (new PlanResolver())->resolve(new Plan('concept_trait', [$layer]), ['ct' => $registry]);

    // Assert.
    $this->assertCount(1, $layers);
    $this->assertSame($layer, $layers[0]->layer);
    $this->assertSame($registry, $layers[0]->registry);
    $this->assertSame([
      'Summary' => ['module' => 'ct', 'manual' => TRUE, 'accessors' => ['node' => ['field_n_summary:Summary:string:']]],
      'Heading' => ['module' => 'ct', 'manual' => FALSE, 'accessors' => ['paragraph' => ['field_p_title:Heading:string:'], 'node' => ['field_n_heading:Heading:string:']]],
    ], array_map(self::describeConcept(...), $layers[0]->concepts));
    $this->assertSame([
      'node.event' => ['class' => 'Event', 'parent' => NULL, 'concepts' => ['Heading', 'Summary'], 'plain' => [], 'traits' => []],
      'node.landing' => ['class' => 'Landing', 'parent' => NULL, 'concepts' => [], 'plain' => [], 'traits' => []],
      'node.page' => [
        'class' => 'Page',
        'parent' => NULL,
        'concepts' => ['Heading', 'Summary'],
        'plain' => ['field_n_body:Body:text:', 'field_n_related:RelatedContent:entities:RelatedIds'],
        'traits' => [HandWrittenTrait::class],
      ],
      'paragraph.card' => ['class' => 'Card', 'parent' => NULL, 'concepts' => ['Heading'], 'plain' => [], 'traits' => []],
      'paragraph.teaser' => ['class' => 'TeaserCard', 'parent' => NULL, 'concepts' => ['Heading'], 'plain' => [], 'traits' => []],
    ], self::describeBundles($layers[0]->bundles));
  }

  /**
   * Tests resolving a 2-layer plan.
   *
   * @param array<string, mixed> $options
   *   Site layer options.
   * @param array<string, array<string, mixed>> $expected_event
   *   The expected description of the site event bundle, keyed by bundle key,
   *   or empty when the site layer skips it.
   */
  #[DataProvider('dataProviderResolveTwoLayers')]
  public function testResolveTwoLayers(array $options, array $expected_event): void {
    // Prepare.
    $plan = new Plan('concept_trait', [self::upstreamLayer(['manual' => ['Summary']]), self::siteLayer($options)]);

    // Act.
    $layers = (new PlanResolver())->resolve($plan, ['ct' => self::upstreamRegistry(), 'site' => self::siteRegistry()]);

    // Assert.
    $this->assertCount(2, $layers);
    $this->assertSame([
      'node.event' => ['class' => 'Event', 'parent' => NULL, 'concepts' => ['Summary'], 'plain' => [], 'traits' => []],
      'node.page' => ['class' => 'Page', 'parent' => NULL, 'concepts' => ['Summary'], 'plain' => ['field_n_body:Body:text:'], 'traits' => []],
      'paragraph.card' => ['class' => 'Card', 'parent' => NULL, 'concepts' => ['Title'], 'plain' => [], 'traits' => []],
      'paragraph.teaser' => ['class' => 'Teaser', 'parent' => NULL, 'concepts' => ['Title'], 'plain' => [], 'traits' => []],
    ], self::describeBundles($layers[0]->bundles));
    $this->assertTrue($layers[0]->concepts['Summary']->manual);
    $this->assertSame(['Tagged'], array_keys($layers[1]->concepts));
    $this->assertSame('site', $layers[1]->concepts['Tagged']->module);
    $this->assertSame($expected_event + [
      'node.page' => ['class' => 'Page', 'parent' => 'ct:Page', 'concepts' => ['Tagged'], 'plain' => ['field_s_client:Client:string:'], 'traits' => []],
      'node.project' => ['class' => 'Project', 'parent' => NULL, 'concepts' => ['Summary', 'Tagged'], 'plain' => ['field_n_body:Body:text:'], 'traits' => []],
    ], self::describeBundles($layers[1]->bundles));
  }

  /**
   * Data provider for testResolveTwoLayers.
   */
  public static function dataProviderResolveTwoLayers(): \Iterator {
    yield 'upstream bundle without site fields is skipped' => [
      [],
      [],
    ];

    yield 'upstream bundle kept for a hand-written trait' => [
      ['traits' => ['node.event' => [HandWrittenTrait::class]]],
      ['node.event' => ['class' => 'Event', 'parent' => 'ct:Event', 'concepts' => [], 'plain' => [], 'traits' => [HandWrittenTrait::class]]],
    ];

    yield 'upstream bundle not kept for a class name alone' => [
      ['classNames' => ['node.event' => 'SiteEvent']],
      [],
    ];
  }

  /**
   * Gets the fields of the upstream source.
   */
  protected static function upstreamRegistry(): FieldRegistry {
    return self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_summary', 'string_long', ['event', 'page']),
      self::field('node.field_n_body', 'text_long', ['page']),
      self::field('paragraph.field_p_title', 'string', ['card', 'teaser']),
    ]);
  }

  /**
   * Gets the fields of the site source, which also ships upstream fields.
   */
  protected static function siteRegistry(): FieldRegistry {
    return self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_n_summary', 'string_long', ['event', 'page', 'project']),
      self::field('node.field_n_body', 'text_long', ['page', 'project']),
      self::field('node.field_s_client', 'string', ['page']),
      self::field('node.field_s_tag', 'string', ['page', 'project']),
      self::field('node.field_s_internal', 'string', ['event', 'page']),
      self::field('paragraph.field_p_title', 'string', ['card', 'teaser']),
    ]);
  }

  /**
   * Gets the upstream concepts, with some replaced or removed.
   *
   * @param array<string, \Drupal\bundle_class_generator\Plan\Concept|null> $overrides
   *   Concepts keyed by name; NULL removes the concept.
   *
   * @return array<string, \Drupal\bundle_class_generator\Plan\Concept>
   *   The concepts.
   */
  protected static function upstreamConcepts(array $overrides = []): array {
    $concepts = $overrides + [
      'Summary' => self::concept('Summary', 'node', ['Summary' => ['node' => 'field_n_summary']]),
      'Title' => self::concept('Title', 'paragraph', ['Title' => ['paragraph' => 'field_p_title']]),
    ];

    return array_filter($concepts);
  }

  /**
   * Gets the site concepts, with some added.
   *
   * @param array<string, \Drupal\bundle_class_generator\Plan\Concept> $additions
   *   Concepts keyed by name.
   *
   * @return array<string, \Drupal\bundle_class_generator\Plan\Concept>
   *   The concepts.
   */
  protected static function siteConcepts(array $additions = []): array {
    return ['Tagged' => self::concept('Tagged', 'node', ['Tag' => ['node' => 'field_s_tag']])] + $additions;
  }

  /**
   * Builds the upstream layer.
   *
   * @param array<string, mixed> $options
   *   Constructor arguments that replace the defaults.
   */
  protected static function upstreamLayer(array $options = []): Layer {
    return self::layer('ct', ['node' => ['field_n_'], 'paragraph' => ['field_p_']], $options + ['concepts' => self::upstreamConcepts()]);
  }

  /**
   * Builds the site layer.
   *
   * @param array<string, mixed> $options
   *   Constructor arguments that replace the defaults.
   */
  protected static function siteLayer(array $options = []): Layer {
    return self::layer('site', ['node' => ['field_n_', 'field_s_']], $options + ['concepts' => self::siteConcepts(), 'exclude' => ['field_s_internal']]);
  }

  /**
   * Describes resolved bundles, keyed by bundle key.
   *
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedBundle> $bundles
   *   The bundles.
   *
   * @return array<string, array<string, mixed>>
   *   The descriptions.
   */
  protected static function describeBundles(array $bundles): array {
    $descriptions = [];

    foreach ($bundles as $bundle) {
      $descriptions[$bundle->bundle->key()] = self::describeBundle($bundle);
    }

    return $descriptions;
  }

  /**
   * Describes a resolved bundle.
   *
   * @return array<string, mixed>
   *   The class name, parent, concept names, plain accessors and traits.
   */
  protected static function describeBundle(ResolvedBundle $bundle): array {
    return [
      'class' => $bundle->className,
      'parent' => $bundle->parent instanceof ResolvedBundle ? $bundle->parent->module . ':' . $bundle->parent->className : NULL,
      'concepts' => array_map(static fn(ResolvedConcept $concept): string => $concept->concept->name, $bundle->concepts),
      'plain' => array_map(self::describeAccessor(...), $bundle->plain),
      'traits' => $bundle->traits,
    ];
  }

  /**
   * Describes a resolved concept.
   *
   * @return array<string, mixed>
   *   The module, the manual flag and the accessors by entity type.
   */
  protected static function describeConcept(ResolvedConcept $concept): array {
    return [
      'module' => $concept->module,
      'manual' => $concept->manual,
      'accessors' => array_map(static fn(array $accessors): array => array_map(self::describeAccessor(...), $accessors), $concept->accessors),
    ];
  }

  /**
   * Describes an accessor as 'field:method:kind:id getter'.
   */
  protected static function describeAccessor(Accessor $accessor): string {
    return implode(':', [$accessor->field->name, $accessor->method, $accessor->kind, (string) $accessor->idGetter]);
  }

}
