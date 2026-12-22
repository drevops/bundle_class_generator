<?php

declare(strict_types=1);

namespace Drupal\Tests\harbour_entity\Unit;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\datetime_range\Plugin\Field\FieldType\DateRangeItem;
use Drupal\file\FileInterface;
use Drupal\harbour_entity\Entity\BlockContent\ContactCard as BlockContentContactCard;
use Drupal\harbour_entity\Entity\BlockContent\Promo as BlockContentPromo;
use Drupal\harbour_entity\Entity\Node\Article as NodeArticle;
use Drupal\harbour_entity\Entity\Node\Event as NodeEvent;
use Drupal\harbour_entity\Entity\Node\Venue as NodeVenue;
use Drupal\image\Plugin\Field\FieldType\ImageItem;
use Drupal\link\LinkItemInterface;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Tests the accessors of the generated harbour_entity bundle classes.
 */
#[CoversClass(BlockContentContactCard::class)]
#[CoversClass(BlockContentPromo::class)]
#[CoversClass(NodeArticle::class)]
#[CoversClass(NodeEvent::class)]
#[CoversClass(NodeVenue::class)]
#[Group('harbour_entity')]
class HarbourEntityFieldAccessorTest extends UnitTestCase {

  /**
   * Tests a getter that returns the value its typed reader resolves.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $getter
   *   The getter under test.
   * @param non-empty-string $reader
   *   The typed reader the getter delegates to.
   * @param string $field_name
   *   The field the getter reads.
   * @param mixed $value
   *   The value the reader returns.
   */
  #[DataProvider('dataProviderValueGetter')]
  public function testValueGetter(string $class, string $getter, string $reader, string $field_name, mixed $value): void {
    $entity = $this->mockEntity($class, [$reader]);
    $entity->expects($this->once())->method($reader)->with($field_name)->willReturn($value);

    $this->assertSame($value, $entity->{$getter}());
  }

  /**
   * Data provider for testValueGetter.
   */
  public static function dataProviderValueGetter(): \Iterator {
    yield 'BlockContentContactCard::Location' => [BlockContentContactCard::class, 'getLocation', 'getFieldString', 'field_location', '[TEST] Value'];
    yield 'NodeArticle::Featured' => [NodeArticle::class, 'getFeatured', 'getFieldBoolean', 'field_featured', TRUE];
    yield 'NodeArticle::Subtitle' => [NodeArticle::class, 'getSubtitle', 'getFieldString', 'field_subtitle', '[TEST] Value'];
    yield 'NodeEvent::EventType' => [NodeEvent::class, 'getEventType', 'getFieldString', 'field_type', '[TEST] Value'];
    yield 'NodeEvent::HeroCaption' => [NodeEvent::class, 'getHeroCaption', 'getFieldString', 'field_hero_caption', '[TEST] Value'];
    yield 'NodeVenue::Address' => [NodeVenue::class, 'getAddress', 'getFieldString', 'field_address', '[TEST] Value'];
    yield 'NodeVenue::Capacity' => [NodeVenue::class, 'getCapacity', 'getFieldInteger', 'field_capacity', 3];
  }

  /**
   * Tests a single-link getter returns the first link item.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $getter
   *   The getter under test.
   * @param string $field_name
   *   The field the getter reads.
   */
  #[DataProvider('dataProviderLinkGetter')]
  public function testLinkGetter(string $class, string $getter, string $field_name): void {
    $link = $this->createMock(LinkItemInterface::class);

    $entity = $this->mockEntity($class, ['getFieldLinks']);
    $entity->method('getFieldLinks')->with($field_name)->willReturnOnConsecutiveCalls([$link], []);

    $this->assertSame($link, $entity->{$getter}());
    $this->assertNull($entity->{$getter}(), 'An empty field resolves to NULL.');
  }

  /**
   * Data provider for testLinkGetter.
   */
  public static function dataProviderLinkGetter(): \Iterator {
    yield 'BlockContentPromo::Link' => [BlockContentPromo::class, 'getLink', 'field_link'];
  }

  /**
   * Tests a date range getter returns only a filled item.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $getter
   *   The getter under test.
   * @param string $field_name
   *   The field the getter reads.
   */
  #[DataProvider('dataProviderDateRangeGetter')]
  public function testDateRangeGetter(string $class, string $getter, string $field_name): void {
    $filled = $this->createMock(DateRangeItem::class);
    $filled->method('isEmpty')->willReturn(FALSE);
    $empty = $this->createMock(DateRangeItem::class);
    $empty->method('isEmpty')->willReturn(TRUE);
    $filled_list = $this->createMock(FieldItemListInterface::class);
    $filled_list->method('first')->willReturn($filled);
    $empty_list = $this->createMock(FieldItemListInterface::class);
    $empty_list->method('first')->willReturn($empty);

    $entity = $this->mockEntity($class, ['getFieldItems']);
    $entity->method('getFieldItems')->with($field_name)->willReturnOnConsecutiveCalls($filled_list, $empty_list, NULL);

    $this->assertSame($filled, $entity->{$getter}());
    $this->assertNull($entity->{$getter}(), 'An empty item resolves to NULL.');
    $this->assertNull($entity->{$getter}(), 'A missing field resolves to NULL.');
  }

  /**
   * Data provider for testDateRangeGetter.
   */
  public static function dataProviderDateRangeGetter(): \Iterator {
    yield 'NodeEvent::EventDates' => [NodeEvent::class, 'getEventDates', 'field_event_dates'];
  }

  /**
   * Tests a date range setter refuses a start without an end.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $setter
   *   The setter under test.
   */
  #[DataProvider('dataProviderDateRangeSetterRejectsMissingEnd')]
  public function testDateRangeSetterRejectsMissingEnd(string $class, string $setter): void {
    $entity = $this->mockEntity($class, ['set']);
    $entity->expects($this->never())->method('set');

    $this->expectException(\InvalidArgumentException::class);

    $entity->{$setter}('2026-01-01T10:00:00');
  }

  /**
   * Data provider for testDateRangeSetterRejectsMissingEnd.
   */
  public static function dataProviderDateRangeSetterRejectsMissingEnd(): \Iterator {
    yield 'NodeEvent::EventDates' => [NodeEvent::class, 'setEventDates'];
  }

  /**
   * Tests an image getter returns only a filled item.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $getter
   *   The getter under test.
   * @param string $field_name
   *   The field the getter reads.
   */
  #[DataProvider('dataProviderImageGetter')]
  public function testImageGetter(string $class, string $getter, string $field_name): void {
    $filled = $this->createMock(ImageItem::class);
    $filled->method('isEmpty')->willReturn(FALSE);
    $empty = $this->createMock(ImageItem::class);
    $empty->method('isEmpty')->willReturn(TRUE);
    $filled_list = $this->createMock(FieldItemListInterface::class);
    $filled_list->method('first')->willReturn($filled);
    $empty_list = $this->createMock(FieldItemListInterface::class);
    $empty_list->method('first')->willReturn($empty);

    $entity = $this->mockEntity($class, ['getFieldItems']);
    $entity->method('getFieldItems')->with($field_name)->willReturnOnConsecutiveCalls($filled_list, $empty_list, NULL);

    $this->assertSame($filled, $entity->{$getter}());
    $this->assertNull($entity->{$getter}(), 'An empty item resolves to NULL.');
    $this->assertNull($entity->{$getter}(), 'A missing field resolves to NULL.');
  }

  /**
   * Data provider for testImageGetter.
   */
  public static function dataProviderImageGetter(): \Iterator {
    yield 'NodeEvent::HeroImage' => [NodeEvent::class, 'getHeroImage', 'field_hero_image'];
  }

  /**
   * Tests an image setter writes the file and its alternative text.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $setter
   *   The setter under test.
   * @param string $field_name
   *   The field the setter writes.
   */
  #[DataProvider('dataProviderImageSetter')]
  public function testImageSetter(string $class, string $setter, string $field_name): void {
    $file = $this->createMock(FileInterface::class);

    $expected = [['entity' => $file, 'alt' => '[TEST] Alt'], NULL];

    $entity = $this->mockEntity($class, ['set']);
    $entity->expects($this->exactly(2))->method('set')->willReturnCallback(function (string $name, mixed $value) use ($entity, $field_name, &$expected): MockObject {
      $this->assertSame($field_name, $name);
      $this->assertSame(array_shift($expected), $value);

      return $entity;
    });

    $this->assertSame($entity, $entity->{$setter}($file, '[TEST] Alt'));
    $this->assertSame($entity, $entity->{$setter}(NULL));
  }

  /**
   * Data provider for testImageSetter.
   */
  public static function dataProviderImageSetter(): \Iterator {
    yield 'NodeEvent::HeroImage' => [NodeEvent::class, 'setHeroImage', 'field_hero_image'];
  }

  /**
   * Tests a single-reference getter keeps only an entity of its own type.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $getter
   *   The getter under test.
   * @param string $field_name
   *   The field the getter reads.
   * @param class-string<\Drupal\Core\Entity\EntityInterface> $type
   *   The entity type the getter returns.
   */
  #[DataProvider('dataProviderEntityGetter')]
  public function testEntityGetter(string $class, string $getter, string $field_name, string $type): void {
    $expected = $this->createMock($type);
    // A getter typed to EntityInterface accepts every entity, so it has no
    // entity of another type to drop.
    $others = $type === EntityInterface::class ? [] : [$this->createMock(EntityInterface::class)];

    $entity = $this->mockEntity($class, ['getFieldReferencedEntity']);
    $entity->method('getFieldReferencedEntity')->with($field_name)->willReturnOnConsecutiveCalls(...[$expected, ...$others, NULL]);

    $this->assertSame($expected, $entity->{$getter}());

    if ($others !== []) {
      $this->assertNull($entity->{$getter}(), 'An entity of another type is dropped.');
    }

    $this->assertNull($entity->{$getter}(), 'An empty field resolves to NULL.');
  }

  /**
   * Data provider for testEntityGetter.
   */
  public static function dataProviderEntityGetter(): \Iterator {
    yield 'NodeEvent::Location' => [NodeEvent::class, 'getLocation', 'field_location', NodeInterface::class];
  }

  /**
   * Tests a single-reference setter writes the entity it receives.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $setter
   *   The setter under test.
   * @param string $field_name
   *   The field the setter writes.
   * @param class-string<\Drupal\Core\Entity\EntityInterface> $type
   *   The entity type the setter accepts.
   */
  #[DataProvider('dataProviderEntitySetter')]
  public function testEntitySetter(string $class, string $setter, string $field_name, string $type): void {
    $value = $this->createMock($type);

    $entity = $this->mockEntity($class, ['set']);
    $entity->expects($this->once())->method('set')->with($field_name, $value)->willReturnSelf();

    $this->assertSame($entity, $entity->{$setter}($value));
  }

  /**
   * Data provider for testEntitySetter.
   */
  public static function dataProviderEntitySetter(): \Iterator {
    yield 'NodeEvent::Location' => [NodeEvent::class, 'setLocation', 'field_location', NodeInterface::class];
  }

  /**
   * Tests a multi-reference getter keeps only entities of its own type.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $getter
   *   The getter under test.
   * @param string $field_name
   *   The field the getter reads.
   * @param class-string<\Drupal\Core\Entity\EntityInterface> $type
   *   The entity type the getter returns.
   */
  #[DataProvider('dataProviderEntitiesGetter')]
  public function testEntitiesGetter(string $class, string $getter, string $field_name, string $type): void {
    $first = $this->createMock($type);
    $last = $this->createMock($type);
    $entities = $type === EntityInterface::class ? [0 => $first, 2 => $last] : [0 => $first, 1 => $this->createMock(EntityInterface::class), 2 => $last];

    $entity = $this->mockEntity($class, ['getFieldReferencedEntities']);
    $entity->method('getFieldReferencedEntities')->with($field_name)->willReturn($entities);

    $this->assertSame([0 => $first, 2 => $last], $entity->{$getter}());
  }

  /**
   * Data provider for testEntitiesGetter.
   */
  public static function dataProviderEntitiesGetter(): \Iterator {
    yield 'NodeArticle::Topics' => [NodeArticle::class, 'getTopics', 'field_topics', TermInterface::class];
  }

  /**
   * Tests a multi-reference setter writes the entities it receives in order.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $setter
   *   The setter under test.
   * @param string $field_name
   *   The field the setter writes.
   * @param class-string<\Drupal\Core\Entity\EntityInterface> $type
   *   The entity type the setter accepts.
   */
  #[DataProvider('dataProviderEntitiesSetter')]
  public function testEntitiesSetter(string $class, string $setter, string $field_name, string $type): void {
    $first = $this->createMock($type);
    $last = $this->createMock($type);

    $entity = $this->mockEntity($class, ['set']);
    $entity->expects($this->once())->method('set')->with($field_name, [$first, $last])->willReturnSelf();

    $this->assertSame($entity, $entity->{$setter}([3 => $first, 7 => $last]));
  }

  /**
   * Data provider for testEntitiesSetter.
   */
  public static function dataProviderEntitiesSetter(): \Iterator {
    yield 'NodeArticle::Topics' => [NodeArticle::class, 'setTopics', 'field_topics', TermInterface::class];
  }

  /**
   * Tests a setter writes the value it receives to its field.
   *
   * @param class-string<\Drupal\Core\Entity\ContentEntityBase> $class
   *   The bundle class.
   * @param string $setter
   *   The setter under test.
   * @param array $arguments
   *   The arguments passed to the setter.
   * @param string $field_name
   *   The field the setter writes.
   * @param mixed $expected
   *   The value written to the field.
   */
  #[DataProvider('dataProviderSetter')]
  public function testSetter(string $class, string $setter, array $arguments, string $field_name, mixed $expected): void {
    $entity = $this->mockEntity($class, ['set']);
    $entity->expects($this->once())->method('set')->with($field_name, $expected)->willReturnSelf();

    $this->assertSame($entity, $entity->{$setter}(...$arguments));
  }

  /**
   * Data provider for testSetter.
   */
  public static function dataProviderSetter(): \Iterator {
    yield 'BlockContentContactCard::Location' => [BlockContentContactCard::class, 'setLocation', ['[TEST] Value'], 'field_location', '[TEST] Value'];
    yield 'BlockContentPromo::Link' => [BlockContentPromo::class, 'setLink', ['https://example.com', '[TEST] Link'], 'field_link', ['uri' => 'https://example.com', 'title' => '[TEST] Link']];
    yield 'NodeArticle::Featured' => [NodeArticle::class, 'setFeatured', [TRUE], 'field_featured', TRUE];
    yield 'NodeArticle::Subtitle' => [NodeArticle::class, 'setSubtitle', ['[TEST] Value'], 'field_subtitle', '[TEST] Value'];
    yield 'NodeArticle::Topics' => [NodeArticle::class, 'setTopics', [[]], 'field_topics', []];
    yield 'NodeEvent::EventDates' => [NodeEvent::class, 'setEventDates', ['2026-01-01T10:00:00', '2026-01-02T10:00:00'], 'field_event_dates', ['value' => '2026-01-01T10:00:00', 'end_value' => '2026-01-02T10:00:00']];
    yield 'NodeEvent::EventDates cleared' => [NodeEvent::class, 'setEventDates', [NULL], 'field_event_dates', NULL];
    yield 'NodeEvent::EventType' => [NodeEvent::class, 'setEventType', ['[TEST] Value'], 'field_type', '[TEST] Value'];
    yield 'NodeEvent::HeroCaption' => [NodeEvent::class, 'setHeroCaption', ['[TEST] Value'], 'field_hero_caption', '[TEST] Value'];
    yield 'NodeEvent::Location' => [NodeEvent::class, 'setLocation', [NULL], 'field_location', NULL];
    yield 'NodeVenue::Address' => [NodeVenue::class, 'setAddress', ['[TEST] Value'], 'field_address', '[TEST] Value'];
    yield 'NodeVenue::Capacity' => [NodeVenue::class, 'setCapacity', [3], 'field_capacity', 3];
  }

  /**
   * Creates a bundle class mock that stubs only the given methods.
   *
   * @param class-string<T> $class
   *   The bundle class.
   * @param list<non-empty-string> $methods
   *   The methods to stub.
   *
   * @return T&\PHPUnit\Framework\MockObject\MockObject
   *   The mock.
   *
   * @template T of object
   */
  protected function mockEntity(string $class, array $methods): MockObject {
    return $this->getMockBuilder($class)->disableOriginalConstructor()->onlyMethods($methods)->getMock();
  }

}
