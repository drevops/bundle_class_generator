<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Plan;

use Drupal\bundle_class_generator\Plan\Layer;
use Drupal\bundle_class_generator\Plan\Naming;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests deriving method and class names.
 */
#[CoversClass(Naming::class)]
#[Group('bundle_class_generator')]
class NamingTest extends UnitTestCase {

  /**
   * Tests matching names against patterns with wildcards.
   *
   * @param string $name
   *   The name.
   * @param list<string> $patterns
   *   The patterns.
   * @param bool $expected
   *   Whether any pattern matches.
   */
  #[DataProvider('dataProviderMatches')]
  public function testMatches(string $name, array $patterns, bool $expected): void {
    $this->assertSame($expected, Naming::matches($name, $patterns));
  }

  /**
   * Data provider for testMatches.
   */
  public static function dataProviderMatches(): \Iterator {
    yield 'no patterns' => ['field_a', [], FALSE];
    yield 'exact name' => ['field_a', ['field_b', 'field_a'], TRUE];
    yield 'star wildcard' => ['field_n_metatags', ['field_n_meta*'], TRUE];
    yield 'question mark wildcard' => ['field_a', ['field_?'], TRUE];
    yield 'question mark matches 1 character only' => ['field_ab', ['field_?'], FALSE];
    yield 'regex characters are literal' => ['fieldXa', ['field.a'], FALSE];
  }

  /**
   * Tests checking class names.
   */
  #[DataProvider('dataProviderIsClassName')]
  public function testIsClassName(string $name, bool $expected): void {
    $this->assertSame($expected, Naming::isClassName($name));
  }

  /**
   * Data provider for testIsClassName.
   */
  public static function dataProviderIsClassName(): \Iterator {
    yield 'PascalCase' => ['Story', TRUE];
    yield 'leading underscore' => ['_Story', TRUE];
    yield 'non-ASCII' => ['Café', TRUE];
    yield 'reserved word as a prefix' => ['MatchResult', TRUE];
    yield 'empty' => ['', FALSE];
    yield 'leading digit' => ['2col', FALSE];
    yield 'trailing newline' => ["Story\n", FALSE];
    yield 'slash' => ['../Story', FALSE];
    yield 'backslash' => ['Drupal\Story', FALSE];
    yield 'quote' => ["Sto'ry", FALSE];
    yield 'reserved word' => ['Match', FALSE];
    yield 'reserved type name' => ['STRING', FALSE];
  }

  /**
   * Tests checking namespaces.
   */
  #[DataProvider('dataProviderIsNamespace')]
  public function testIsNamespace(string $namespace, bool $expected): void {
    $this->assertSame($expected, Naming::isNamespace($namespace));
  }

  /**
   * Data provider for testIsNamespace.
   */
  public static function dataProviderIsNamespace(): \Iterator {
    yield '1 segment' => ['Drupal', TRUE];
    yield 'several segments' => ['Drupal\foo\Entity', TRUE];
    yield 'non-ASCII segment' => ['Drupal\foo\Café', TRUE];
    yield 'empty' => ['', FALSE];
    yield 'empty segment' => ['Drupal\\\\foo', FALSE];
    yield 'leading backslash' => ['\Drupal\foo', FALSE];
    yield 'trailing backslash' => ['Drupal\foo\\', FALSE];
    yield 'parent segment' => ['Drupal\foo\..\x', FALSE];
    yield 'slash' => ['Drupal/foo', FALSE];
    yield 'trailing newline' => ["Drupal\\foo\n", FALSE];
  }

  /**
   * Tests checking namespaces against a module.
   */
  #[DataProvider('dataProviderIsInModule')]
  public function testIsInModule(string $namespace, bool $expected): void {
    $this->assertSame($expected, Naming::isInModule($namespace, 'foo'));
  }

  /**
   * Data provider for testIsInModule.
   */
  public static function dataProviderIsInModule(): \Iterator {
    yield 'module root' => ['Drupal\foo', TRUE];
    yield 'sub-namespace' => ['Drupal\foo\Entity', TRUE];
    yield 'another module' => ['Drupal\bar\Entity', FALSE];
    yield 'module name as a prefix' => ['Drupal\foobar\Entity', FALSE];
    yield 'module name in another letter case' => ['Drupal\Foo\Entity', FALSE];
    yield 'no module' => ['Drupal', FALSE];
    yield 'module name without the Drupal prefix' => ['foo\Entity', FALSE];
    yield 'empty' => ['', FALSE];
  }

  /**
   * Tests checking parts of names.
   */
  #[DataProvider('dataProviderIsNamePart')]
  public function testIsNamePart(string $name, bool $expected): void {
    $this->assertSame($expected, Naming::isNamePart($name));
  }

  /**
   * Data provider for testIsNamePart.
   */
  public static function dataProviderIsNamePart(): \Iterator {
    yield 'machine name' => ['field_n_body', TRUE];
    yield 'leading digit' => ['2col', TRUE];
    yield 'non-ASCII' => ['Café', TRUE];
    yield 'empty' => ['', FALSE];
    yield 'quote' => ["field_a'b", FALSE];
    yield 'parenthesis' => ['One()', FALSE];
    yield 'space' => ['Tag Ids', FALSE];
    yield 'trailing newline' => ["field_a\n", FALSE];
  }

  /**
   * Tests checking names against the methods of the generated field trait.
   */
  #[DataProvider('dataProviderIsFieldTraitMethod')]
  public function testIsFieldTraitMethod(string $name, bool $expected): void {
    $this->assertSame($expected, Naming::isFieldTraitMethod($name));
  }

  /**
   * Data provider for testIsFieldTraitMethod.
   */
  public static function dataProviderIsFieldTraitMethod(): \Iterator {
    yield 'helper' => ['getFieldBoolean', TRUE];
    yield 'helper in another letter case' => ['GETfieldBOOLEAN', TRUE];
    yield 'setter' => ['setFieldBoolean', FALSE];
    yield 'helper name as a prefix' => ['getFieldBooleanField', FALSE];
    yield 'name without a verb' => ['FieldBoolean', FALSE];
    yield 'empty' => ['', FALSE];
  }

  /**
   * Tests converting snake_case to PascalCase.
   */
  #[DataProvider('dataProviderCamel')]
  public function testCamel(string $name, string $expected): void {
    $this->assertSame($expected, Naming::camel($name));
  }

  /**
   * Data provider for testCamel.
   */
  public static function dataProviderCamel(): \Iterator {
    yield 'empty' => ['', ''];
    yield 'single word' => ['title', 'Title'];
    yield 'several words' => ['field_banner_type', 'FieldBannerType'];
    yield 'digits' => ['item_2_value', 'Item2Value'];
    yield 'already PascalCase' => ['Title', 'Title'];
  }

  /**
   * Tests converting PascalCase to snake_case.
   */
  #[DataProvider('dataProviderSnake')]
  public function testSnake(string $name, string $expected): void {
    $this->assertSame($expected, Naming::snake($name));
  }

  /**
   * Data provider for testSnake.
   */
  public static function dataProviderSnake(): \Iterator {
    yield 'empty' => ['', ''];
    yield 'single word' => ['Title', 'title'];
    yield 'several words' => ['BannerType', 'banner_type'];
    yield 'camelCase' => ['bannerType', 'banner_type'];
    yield 'leading acronym' => ['HTMLParser', 'html_parser'];
    yield 'trailing acronym' => ['getURL', 'get_url'];
    yield 'digits' => ['Item2Value', 'item2_value'];
    yield 'already snake_case' => ['banner_type', 'banner_type'];
  }

  /**
   * Tests removing the longest matching prefix.
   *
   * @param string $name
   *   The name.
   * @param list<string> $prefixes
   *   The candidate prefixes.
   * @param string $expected
   *   The expected name.
   */
  #[DataProvider('dataProviderStrip')]
  public function testStrip(string $name, array $prefixes, string $expected): void {
    $this->assertSame($expected, Naming::strip($name, $prefixes));
  }

  /**
   * Data provider for testStrip.
   */
  public static function dataProviderStrip(): \Iterator {
    yield 'no prefixes' => ['field_title', [], 'field_title'];
    yield 'matching prefix' => ['field_title', ['field_'], 'title'];
    yield 'no matching prefix' => ['body', ['field_'], 'body'];
    yield 'longest prefix wins' => ['field_c_n_title', ['field_', 'field_c_n_'], 'title'];
    yield 'longest prefix wins in any order' => ['field_c_n_title', ['field_c_n_', 'field_'], 'title'];
    yield 'name equal to the prefix is kept' => ['field_', ['field_'], 'field_'];
    yield 'shorter prefix when the longer equals the name' => ['field_c_', ['field_c_', 'field_'], 'c_'];
    yield 'empty prefix is ignored' => ['title', [''], 'title'];
  }

  /**
   * Tests the method name base of a field.
   */
  #[DataProvider('dataProviderMethodName')]
  public function testMethodName(string $entity_type_id, string $field_name, string $expected): void {
    // Prepare.
    $layer = new Layer('site_entity', 'Drupal\\site_entity\\Entity', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, ['node' => ['field_n_'], 'paragraph' => ['field_c_p_', 'field_c_']], methodNames: ['field_n_legacy' => 'Summary']);

    // Act.
    $method = Naming::methodName($layer, $entity_type_id, $field_name);

    // Assert.
    $this->assertSame($expected, $method);
  }

  /**
   * Data provider for testMethodName.
   */
  public static function dataProviderMethodName(): \Iterator {
    yield 'explicit name' => ['node', 'field_n_legacy', 'Summary'];
    yield 'entity type prefix' => ['node', 'field_n_banner_type', 'BannerType'];
    yield 'longest entity type prefix' => ['paragraph', 'field_c_p_title', 'Title'];
    yield 'generic field prefix' => ['node', 'field_subtitle', 'Subtitle'];
    yield 'entity type without prefixes' => ['media', 'field_media_image', 'MediaImage'];
    yield 'no prefix' => ['node', 'body', 'Body'];
  }

  /**
   * Tests the short class name of a bundle.
   */
  #[DataProvider('dataProviderClassName')]
  public function testClassName(string $entity_type_id, string $bundle, string $expected): void {
    // Prepare.
    $layer = new Layer('site_entity', 'Drupal\\site_entity\\Entity', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, ['node' => []], ['civictheme_', 'do_'], classNames: ['node.do_page' => 'BasicPage']);

    // Act.
    $class = Naming::className($layer, $entity_type_id, $bundle);

    // Assert.
    $this->assertSame($expected, $class);
  }

  /**
   * Data provider for testClassName.
   */
  public static function dataProviderClassName(): \Iterator {
    yield 'explicit name' => ['node', 'do_page', 'BasicPage'];
    yield 'explicit name on another entity type is ignored' => ['paragraph', 'do_page', 'Page'];
    yield 'prefix stripped' => ['paragraph', 'civictheme_promo_card', 'PromoCard'];
    yield 'no prefix' => ['node', 'event', 'Event'];
  }

}
