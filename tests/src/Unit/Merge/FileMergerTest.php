<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Merge;

use Drupal\bundle_class_generator\Merge\FileMerger;
use Drupal\bundle_class_generator\Merge\MemberSplitter;
use Drupal\bundle_class_generator\Merge\MemberState;
use Drupal\bundle_class_generator\Merge\Members;
use Drupal\bundle_class_generator\Merge\Merged;
use Drupal\bundle_class_generator\Merge\MergePolicy;
use Drupal\Tests\UnitTestCase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests merging a new render with the file on disk.
 */
#[CoversClass(FileMerger::class)]
#[CoversClass(Merged::class)]
#[Group('bundle_class_generator')]
class FileMergerTest extends UnitTestCase {

  /**
   * Tests merging a file the plan produces.
   *
   * @param string $render
   *   The new render.
   * @param string|null $disk
   *   The file on disk.
   * @param string|null $recorded
   *   The file the record was taken from, or NULL for no record.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   The policy.
   * @param string $state
   *   The expected file state.
   * @param string|null $content
   *   The expected content.
   * @param array<string, string> $members
   *   The expected member states.
   * @param list<string> $failures
   *   The expected failures.
   */
  #[DataProvider('dataProviderMerge')]
  public function testMerge(string $render, ?string $disk, ?string $recorded, MergePolicy $policy, string $state, ?string $content, array $members = [], array $failures = []): void {
    // Prepare.
    $record = $recorded === NULL ? NULL : self::record($recorded);

    // Act.
    $merged = (new FileMerger())->merge($render, $disk, $record, $policy);

    // Assert.
    $this->assertSame($state, $merged->state);
    $this->assertSame($content, $merged->content);
    $this->assertSame($members, $merged->members);
    $this->assertSame($failures, $merged->failures);
  }

  /**
   * Data provider for testMerge.
   */
  public static function dataProviderMerge(): \Iterator {
    $base = self::build();
    $edited = self::build(['members' => [self::method('getA', 'edited')]]);
    $changed = self::build(['members' => [self::method('getA', 'changed')]]);
    $two = self::build(['members' => [self::method('getA', 'a'), self::method('getB', 'b')]]);
    $edited_two = self::build(['members' => [self::method('getA', 'edited'), self::method('getB', 'b')]]);
    $edited_both = self::build(['members' => [self::method('getA', 'edited'), self::method('getB', 'edited')]]);
    $keep = new MergePolicy();
    $overwrite = new MergePolicy(MergePolicy::OVERWRITE);
    $fail = new MergePolicy(MergePolicy::FAIL);
    $keep_deleted = new MergePolicy(missing: MergePolicy::KEEP_DELETED);
    $keep_obsolete = new MergePolicy(obsolete: MergePolicy::KEEP);
    $unparsable = "<?php\n\nreturn 1;\n";
    $user = "  public function getUser(): ?UserInterface {\n    return NULL;\n  }";
    $user_edited = "  public function getUser(): ?UserInterface {\n    return \$this->user;\n  }";
    $with_user = self::build(['imports' => ['Drupal\x\A', UserInterface::class], 'members' => [self::method('getA', 'a'), $user]]);
    $with_user_edited = self::build(['imports' => ['Drupal\x\A', UserInterface::class], 'members' => [self::method('getA', 'a'), $user_edited]]);
    $kept_user = self::build(['imports' => [UserInterface::class, 'Drupal\x\A'], 'members' => [self::method('getA', 'a'), $user_edited]]);

    yield 'obsolete import kept for a kept method' => [$base, $with_user_edited, $with_user, $keep, MemberState::CONFLICT, $kept_user, ['import Drupal\user\UserInterface' => MemberState::OBSOLETE, 'method getUser' => MemberState::OBSOLETE_MODIFIED]];

    $loose = str_replace('strict_types=1', 'strict_types=0', $base);
    $enum = "<?php\n\nnamespace Drupal\\x;\n\nenum Page: string implements AInterface {\n\n  case A = 'a';\n\n}\n";
    $commented = str_replace(["use Drupal\\x\\A;", "/**\n * Doc."], ["// Import note.\nuse Drupal\\x\\A;", "// Class note.\n/**\n * Doc."], $base);
    $trailing = $base . "\n// Closing note.\n";

    yield 'current' => [$base, $base, $base, $keep, MemberState::CURRENT, $base];
    yield 'trailing whitespace is an edit' => [$base, str_replace('{', "{  ", $base), NULL, $keep, MemberState::MODIFIED, str_replace('getA(): string {', 'getA(): string {  ', $base), ['method getA' => MemberState::MODIFIED]];
    yield 'stale' => [$changed, $base, $base, $keep, MemberState::STALE, $changed, ['method getA' => MemberState::STALE]];
    yield 'stale with a new member' => [$two, $base, $base, $fail, MemberState::STALE, $two, ['method getB' => MemberState::NEW]];
    yield 'stale with an obsolete member, deleted' => [$changed, $two, $two, $keep, MemberState::STALE, $changed, ['method getA' => MemberState::STALE, 'method getB' => MemberState::OBSOLETE]];
    yield 'stale with an obsolete member, kept' => [$base, $two, $two, $keep_obsolete, MemberState::STALE, $two, ['method getB' => MemberState::OBSOLETE]];
    yield 'stale header' => [$loose, $base, $base, $keep, MemberState::STALE, $loose, ['header' => MemberState::STALE]];
    yield 'edited header, kept' => [$base, $loose, $base, $keep, MemberState::MODIFIED, $loose, ['header' => MemberState::MODIFIED]];
    yield 'edited header, overwritten' => [$base, $loose, $base, $overwrite, MemberState::MODIFIED, $base, ['header' => MemberState::MODIFIED]];
    yield 'edited header, failed' => [$base, $loose, $base, $fail, MemberState::MODIFIED, $loose, ['header' => MemberState::MODIFIED], ['header is modified']];
    yield 'enum, kept' => [$base, $enum, NULL, $keep, MemberState::MODIFIED, $enum];
    yield 'enum, failed' => [$base, $enum, NULL, $fail, MemberState::MODIFIED, $enum, [], ['(file) is modified']];
    yield 'comments on an import and the class, kept' => [$base, $commented, $base, $keep, MemberState::MODIFIED, $commented, ['import Drupal\x\A' => MemberState::MODIFIED, 'doc' => MemberState::MODIFIED]];
    yield 'comment after the last member, kept' => [$changed, $trailing, $base, $keep, MemberState::CONFLICT, $trailing];
    yield 'stale and unparsable' => [$base, $unparsable, $unparsable, $fail, MemberState::STALE, $base];
    yield 'new' => [$base, NULL, NULL, $keep, MemberState::NEW, $base];
    yield 'missing, restored' => [$base, NULL, $base, $keep, MemberState::MISSING, $base];
    yield 'missing, kept deleted' => [$base, NULL, $base, $keep_deleted, MemberState::MISSING, NULL];

    yield 'modified without record, kept' => [$base, $edited, NULL, $keep, MemberState::MODIFIED, $edited, ['method getA' => MemberState::MODIFIED]];
    yield 'modified, kept' => [$base, $edited, $base, $keep, MemberState::MODIFIED, $edited, ['method getA' => MemberState::MODIFIED]];
    yield 'modified, overwritten' => [$base, $edited, $base, $overwrite, MemberState::MODIFIED, $base, ['method getA' => MemberState::MODIFIED]];
    yield 'modified, failed' => [$base, $edited, $base, $fail, MemberState::MODIFIED, $edited, ['method getA' => MemberState::MODIFIED], ['method getA is modified']];
    yield 'conflict, kept' => [$changed, $edited, $base, $keep, MemberState::CONFLICT, $edited, ['method getA' => MemberState::CONFLICT]];
    yield 'conflict, overwritten' => [$changed, $edited, $base, $overwrite, MemberState::CONFLICT, $changed, ['method getA' => MemberState::CONFLICT]];
    yield 'conflict, failed' => [$changed, $edited, $base, $fail, MemberState::CONFLICT, $edited, ['method getA' => MemberState::CONFLICT], ['method getA is conflict']];

    yield 'stale member beside an edit' => [
      self::build(['members' => [self::method('getA', 'a'), self::method('getB', 'changed')]]),
      $edited_two,
      $two,
      $keep,
      MemberState::CONFLICT,
      self::build(['members' => [self::method('getA', 'edited'), self::method('getB', 'changed')]]),
      ['method getA' => MemberState::MODIFIED, 'method getB' => MemberState::STALE],
    ];
    yield 'custom member' => [
      $base,
      $two,
      $base,
      $keep,
      MemberState::MODIFIED,
      $two,
      ['method getB' => MemberState::CUSTOM],
    ];
    yield 'custom member in an empty body' => [
      self::build(['members' => []]),
      self::build(['members' => [self::method('getB', 'b')]]),
      NULL,
      $keep,
      MemberState::MODIFIED,
      self::build(['members' => [self::method('getB', 'b')]]),
      ['method getB' => MemberState::CUSTOM],
    ];
    yield 'missing member, restored' => [$two, $base, $two, $keep, MemberState::MODIFIED, $two, ['method getB' => MemberState::MISSING]];
    yield 'missing member, kept deleted' => [$two, $base, $two, $keep_deleted, MemberState::MODIFIED, $base, ['method getB' => MemberState::MISSING]];
    yield 'obsolete member, deleted' => [$base, $edited_two, $two, $keep, MemberState::CONFLICT, $edited, ['method getA' => MemberState::MODIFIED, 'method getB' => MemberState::OBSOLETE]];
    yield 'obsolete member, kept' => [$base, $edited_two, $two, $keep_obsolete, MemberState::CONFLICT, $edited_two, ['method getA' => MemberState::MODIFIED, 'method getB' => MemberState::OBSOLETE]];
    yield 'obsolete edited member, kept' => [$base, $edited_both, $two, $keep, MemberState::CONFLICT, $edited_both, ['method getA' => MemberState::MODIFIED, 'method getB' => MemberState::OBSOLETE_MODIFIED]];
    yield 'obsolete edited member, overwritten' => [$base, $edited_both, $two, $overwrite, MemberState::CONFLICT, $base, ['method getA' => MemberState::MODIFIED, 'method getB' => MemberState::OBSOLETE_MODIFIED]];
    yield 'obsolete edited member, failed' => [
      $base,
      $edited_both,
      $two,
      $fail,
      MemberState::CONFLICT,
      $edited_both,
      ['method getA' => MemberState::MODIFIED, 'method getB' => MemberState::OBSOLETE_MODIFIED],
      ['method getA is modified', 'method getB is obsolete-modified'],
    ];

    yield 'custom import, sorted in' => [
      self::build(['imports' => ['Drupal\x\B']]),
      self::build(['imports' => ['Drupal\x\A', 'Drupal\x\B']]),
      NULL,
      $keep,
      MemberState::MODIFIED,
      self::build(['imports' => ['Drupal\x\A', 'Drupal\x\B']]),
      ['import Drupal\x\A' => MemberState::CUSTOM],
    ];
    yield 'custom import into a file without imports' => [
      self::build(['imports' => []]),
      self::build(['imports' => ['Drupal\y\C']]),
      NULL,
      $keep,
      MemberState::MODIFIED,
      self::build(['imports' => ['Drupal\y\C']]),
      ['import Drupal\y\C' => MemberState::CUSTOM],
    ];
    yield 'new import' => [
      self::build(['imports' => ['Drupal\x\A', 'Drupal\x\B']]),
      $edited,
      $base,
      $keep,
      MemberState::CONFLICT,
      self::build(['imports' => ['Drupal\x\A', 'Drupal\x\B'], 'members' => [self::method('getA', 'edited')]]),
      ['import Drupal\x\B' => MemberState::NEW, 'method getA' => MemberState::MODIFIED],
    ];
    yield 'every import kept deleted' => [
      $base,
      self::build(['imports' => []]),
      $base,
      $keep_deleted,
      MemberState::MODIFIED,
      self::build(['imports' => []]),
      ['import Drupal\x\A' => MemberState::MISSING],
    ];

    yield 'custom interface, appended' => [
      $base,
      self::build(['implements' => ['AInterface', 'CInterface']]),
      $base,
      $keep,
      MemberState::MODIFIED,
      self::build(['implements' => ['AInterface', 'CInterface']]),
      ['implements CInterface' => MemberState::CUSTOM],
    ];
    yield 'custom interface on a class without interfaces' => [
      self::build(['implements' => []]),
      self::build(['implements' => ['CInterface']]),
      NULL,
      $keep,
      MemberState::MODIFIED,
      self::build(['implements' => ['CInterface']]),
      ['implements CInterface' => MemberState::CUSTOM],
    ];
    yield 'every interface kept deleted' => [
      $base,
      self::build(['implements' => []]),
      $base,
      $keep_deleted,
      MemberState::MODIFIED,
      self::build(['implements' => []]),
      ['implements AInterface' => MemberState::MISSING],
    ];

    yield 'docblock kept from disk' => [
      self::build(['doc' => NULL, 'attributes' => '#[Attr]']),
      self::build(['attributes' => '#[Attr]']),
      NULL,
      $keep,
      MemberState::MODIFIED,
      self::build(['attributes' => '#[Attr]']),
      ['doc' => MemberState::CUSTOM],
    ];
    yield 'attributes kept from disk' => [
      $base,
      self::build(['attributes' => '#[Attr]']),
      $base,
      $keep,
      MemberState::MODIFIED,
      self::build(['attributes' => '#[Attr]']),
      ['attributes' => MemberState::CUSTOM],
    ];
    yield 'docblock and attributes kept from disk' => [
      self::build(['doc' => NULL]),
      self::build(['attributes' => '#[Attr]']),
      NULL,
      $keep,
      MemberState::MODIFIED,
      self::build(['attributes' => '#[Attr]']),
      ['doc' => MemberState::CUSTOM, 'attributes' => MemberState::CUSTOM],
    ];
    yield 'edited docblock' => [
      $base,
      self::build(['doc' => "/**\n * Edited.\n */"]),
      $base,
      $keep,
      MemberState::MODIFIED,
      self::build(['doc' => "/**\n * Edited.\n */"]),
      ['doc' => MemberState::MODIFIED],
    ];

    $user_lower = "  public function getUser(): ?userInterface {\n    return \$this->user;\n  }";
    $limit = "  public function getLimit(): string {\n    return 'limit';\n  }";

    yield 'obsolete import kept for a reference in another case' => [
      $base,
      self::build(['imports' => ['Drupal\x\A', UserInterface::class], 'members' => [self::method('getA', 'a'), $user_lower]]),
      $with_user,
      $keep,
      MemberState::CONFLICT,
      self::build(['imports' => [UserInterface::class, 'Drupal\x\A'], 'members' => [self::method('getA', 'a'), $user_lower]]),
      ['import Drupal\user\UserInterface' => MemberState::OBSOLETE, 'method getUser' => MemberState::OBSOLETE_MODIFIED],
    ];
    yield 'obsolete constant import dropped for a reference in another case' => [
      $base,
      self::build(['imports' => ['Drupal\x\A', 'const Drupal\x\LIMIT'], 'members' => [self::method('getA', 'a'), $limit]]),
      self::build(['imports' => ['Drupal\x\A', 'const Drupal\x\LIMIT'], 'members' => [self::method('getA', 'a'), self::method('getLimit', 'x')]]),
      $keep,
      MemberState::CONFLICT,
      self::build(['members' => [self::method('getA', 'a'), $limit]]),
      ['import Drupal\x\LIMIT' => MemberState::OBSOLETE, 'method getLimit' => MemberState::OBSOLETE_MODIFIED],
    ];
    yield 'edited import text, kept' => [
      $base,
      self::build(['imports' => ['\Drupal\x\A']]),
      $base,
      $keep,
      MemberState::MODIFIED,
      self::build(['imports' => ['\Drupal\x\A']]),
      ['import Drupal\x\A' => MemberState::MODIFIED],
    ];
    yield 'new import clashes with a custom import' => [
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A']]),
      self::build(['imports' => ['Drupal\x\A', 'Site\Legacy\FileInterface']]),
      $base,
      $keep,
      MemberState::CONFLICT,
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A', 'Site\Legacy\FileInterface']]),
      ['import Drupal\file\FileInterface' => MemberState::NEW, 'import Site\Legacy\FileInterface' => MemberState::CUSTOM],
      ['imports Drupal\file\FileInterface and Site\Legacy\FileInterface both bind FileInterface'],
    ];
    yield 'new import clashes with a custom alias in another case' => [
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A']]),
      self::build(['imports' => ['Drupal\x\A', 'Site\Legacy\File as fileInterface']]),
      $base,
      $keep,
      MemberState::CONFLICT,
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A', 'Site\Legacy\File as fileInterface']]),
      ['import Drupal\file\FileInterface' => MemberState::NEW, 'import Site\Legacy\File as fileInterface' => MemberState::CUSTOM],
      ['imports Drupal\file\FileInterface and Site\Legacy\File as fileInterface both bind fileInterface'],
    ];
    yield 'commented function import beside a class import of the same name' => [
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A']]),
      str_replace('use function', "// Note.\nuse function", self::build(['imports' => ['Drupal\x\A', 'function Site\Legacy\FileInterface']])),
      $base,
      $keep,
      MemberState::CONFLICT,
      str_replace('use function', "// Note.\nuse function", self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A', 'function Site\Legacy\FileInterface']])),
      ['import Drupal\file\FileInterface' => MemberState::NEW, 'import Site\Legacy\FileInterface' => MemberState::CUSTOM],
    ];
    yield 'function import with a comment on its line beside a class import of the same name' => [
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A']]),
      str_replace('use function', '/* Note. */ use function', self::build(['imports' => ['Drupal\x\A', 'function Site\Legacy\FileInterface']])),
      $base,
      $keep,
      MemberState::CONFLICT,
      str_replace('use function', '/* Note. */ use function', self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A', 'function Site\Legacy\FileInterface']])),
      ['import Drupal\file\FileInterface' => MemberState::NEW, 'import Site\Legacy\FileInterface' => MemberState::CUSTOM],
    ];
    yield 'class import clash below a comment that reads like a function import' => [
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A']]),
      str_replace('use Site', "/*\nuse function helper;\n*/\nuse Site", self::build(['imports' => ['Drupal\x\A', 'Site\Legacy\FileInterface']])),
      $base,
      $keep,
      MemberState::CONFLICT,
      str_replace('use Site', "/*\nuse function helper;\n*/\nuse Site", self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A', 'Site\Legacy\FileInterface']])),
      ['import Drupal\file\FileInterface' => MemberState::NEW, 'import Site\Legacy\FileInterface' => MemberState::CUSTOM],
      ['imports Drupal\file\FileInterface and Site\Legacy\FileInterface both bind FileInterface'],
    ];
    yield 'function import beside a class import of the same name' => [
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A']]),
      self::build(['imports' => ['Drupal\x\A', 'function Site\Legacy\FileInterface']]),
      $base,
      $keep,
      MemberState::CONFLICT,
      self::build(['imports' => ['Drupal\file\FileInterface', 'Drupal\x\A', 'function Site\Legacy\FileInterface']]),
      ['import Drupal\file\FileInterface' => MemberState::NEW, 'import Site\Legacy\FileInterface' => MemberState::CUSTOM],
    ];

    yield 'method renamed in another case, kept' => [
      $base,
      self::build(['members' => [self::method('geta', 'a')]]),
      $base,
      $keep,
      MemberState::MODIFIED,
      self::build(['members' => [self::method('geta', 'a')]]),
      ['method getA' => MemberState::MODIFIED],
    ];

    $uppercase = self::build(['members' => [self::method('GETA', 'a')]]);

    yield 'method uppercase in the render, obsolete kept' => [$uppercase, $base, $base, $keep_obsolete, MemberState::STALE, $uppercase, ['method GETA' => MemberState::STALE]];
    yield 'method uppercase in the render, obsolete deleted' => [$uppercase, $base, $base, $keep, MemberState::STALE, $uppercase, ['method GETA' => MemberState::STALE]];
    yield 'edited method uppercase in the render, kept once' => [$uppercase, $edited, $base, $keep, MemberState::CONFLICT, $edited, ['method GETA' => MemberState::CONFLICT]];

    yield 'interface renamed in another case, kept' => [
      $base,
      self::build(['implements' => ['ainterface']]),
      $base,
      $keep,
      MemberState::MODIFIED,
      self::build(['implements' => ['ainterface']]),
      ['implements AInterface' => MemberState::MODIFIED],
    ];

    $nowdoc = "  public function getC(): string {\n    return <<<'TXT'\n      a\n\n\n      b\n      TXT;\n  }";

    yield 'blank lines in a kept member survive a removal' => [
      $two,
      self::build(['members' => [self::method('getA', 'a'), $nowdoc]]),
      $two,
      $keep_deleted,
      MemberState::MODIFIED,
      self::build(['members' => [self::method('getA', 'a'), $nowdoc]]),
      ['method getB' => MemberState::MISSING, 'method getC' => MemberState::CUSTOM],
    ];

    $brace = "<?php\n\nnamespace Drupal\\x;\n\nclass Page {\n  public function getA(): string {\n    return 'a';\n  }}\n";
    $empty = "<?php\n\nnamespace Drupal\\x;\n\nclass Page {\n}\n";

    yield 'member removed before the closing brace on its line' => [$brace, $empty, $brace, $keep_deleted, MemberState::MODIFIED, $empty, ['method getA' => MemberState::MISSING]];

    $outside = $base . "\nfunction helper(): void {\n}\n";

    yield 'code outside the class, kept' => [$base, $outside, $base, $keep, MemberState::MODIFIED, $outside];
    yield 'code outside the class, failed' => [$base, $outside, $base, $fail, MemberState::MODIFIED, $outside, [], ['(file) is modified']];

    $spaced = static fn(string $code): string => str_replace('namespace Drupal\x;', 'namespace Drupal\x ;', $code);

    yield 'custom import into a namespace with a space before the semicolon' => [
      $spaced(self::build(['imports' => []])),
      $spaced(self::build(['imports' => ['Drupal\y\C']])),
      NULL,
      $keep,
      MemberState::MODIFIED,
      $spaced(self::build(['imports' => ['Drupal\y\C']])),
      ['import Drupal\y\C' => MemberState::CUSTOM],
    ];

    yield 'unparsable render, kept' => [$unparsable, $base, NULL, $keep, MemberState::MODIFIED, $base];
    yield 'unparsable disk, overwritten' => [$base, $unparsable, NULL, $overwrite, MemberState::MODIFIED, $base];
    yield 'unparsable disk, failed' => [$base, $unparsable, $base, $fail, MemberState::MODIFIED, $unparsable, [], ['(file) is modified']];
  }

  /**
   * Tests a custom member gets exactly 1 blank line above it.
   *
   * @param string $body
   *   The rendered interface body, braces included.
   * @param string $expected
   *   The expected text between the opening brace and the custom member.
   */
  #[DataProvider('dataProviderMergeCustomMemberSpacing')]
  public function testMergeCustomMemberSpacing(string $body, string $expected): void {
    // Prepare.
    $merger = new FileMerger();
    $policy = new MergePolicy(MergePolicy::FAIL, MergePolicy::KEEP_DELETED);
    $declaration = "<?php\n\nnamespace Drupal\\x;\n\ninterface PageInterface extends Base ";
    $render = $declaration . $body . "\n";
    $custom = "  /**\n   * Gets B.\n   */\n  public function getB(): string;";
    $content = $declaration . '{' . $expected . $custom . "\n\n}\n";

    // Act.
    $spaced = $merger->merge($render, $content, self::record($render), $policy);
    $unspaced = $merger->merge($render, str_replace("\n\n  /**", "\n  /**", $content), self::record($render), $policy);

    // Assert.
    $this->assertSame($content, $spaced->content);
    $this->assertSame(MemberState::CUSTOM, $spaced->members['method getB']);
    $this->assertSame([], $spaced->failures);
    $this->assertSame($content, $unspaced->content);
  }

  /**
   * Data provider for testMergeCustomMemberSpacing.
   */
  public static function dataProviderMergeCustomMemberSpacing(): \Iterator {
    $method = '  public function getA(): string;';

    yield 'empty body with a blank line' => ["{\n\n}", "\n\n"];
    yield 'empty body without a blank line' => ["{\n}", "\n\n"];
    yield 'empty body on 1 line' => ['{}', "\n\n"];
    yield 'member with a blank line below it' => ["{\n\n" . $method . "\n\n}", "\n\n" . $method . "\n\n"];
    yield 'member without a blank line below it' => ["{\n\n" . $method . "\n}", "\n\n" . $method . "\n\n"];
    yield 'deleted member with a blank line below it' => ["{\n\n" . $method . "\n\n}", "\n\n"];
    yield 'deleted member without a blank line below it' => ["{\n\n" . $method . "\n}", "\n\n"];
    yield 'deleted member without a blank line around it' => ["{\n" . $method . "\n}", "\n\n"];
  }

  /**
   * Tests a stale file whose record lists no members takes the render.
   */
  public function testMergeStaleWithoutRecordedMembers(): void {
    // Prepare.
    $disk = self::build();
    $render = self::build(['members' => [self::method('getA', 'changed')]]);

    // Act.
    $merged = (new FileMerger())->merge($render, $disk, ['hash' => Members::hash($disk), 'members' => []], new MergePolicy(MergePolicy::FAIL));

    // Assert.
    $this->assertSame($render, $merged->content);
    $this->assertSame(['method getA' => MemberState::STALE], $merged->members);
    $this->assertSame([], $merged->failures);
  }

  /**
   * Tests retiring a file the plan no longer produces.
   */
  #[DataProvider('dataProviderRetire')]
  public function testRetire(string $disk, MergePolicy $policy, string $state, ?string $content, array $failures): void {
    // Act.
    $merged = (new FileMerger(new MemberSplitter()))->retire($disk, self::record(self::build()), $policy);

    // Assert.
    $this->assertSame($state, $merged->state);
    $this->assertSame($content, $merged->content);
    $this->assertSame([], $merged->members);
    $this->assertSame($failures, $merged->failures);
  }

  /**
   * Data provider for testRetire.
   */
  public static function dataProviderRetire(): \Iterator {
    $base = self::build();
    $edited = self::build(['members' => [self::method('getA', 'edited')]]);

    yield 'unedited, deleted' => [$base, new MergePolicy(), MemberState::OBSOLETE, NULL, []];
    yield 'unedited, kept' => [$base, new MergePolicy(obsolete: MergePolicy::KEEP), MemberState::OBSOLETE, $base, []];
    yield 'edited, kept' => [$edited, new MergePolicy(), MemberState::OBSOLETE_MODIFIED, $edited, []];
    yield 'edited, overwritten' => [$edited, new MergePolicy(MergePolicy::OVERWRITE), MemberState::OBSOLETE_MODIFIED, NULL, []];
    yield 'edited, failed' => [$edited, new MergePolicy(MergePolicy::FAIL), MemberState::OBSOLETE_MODIFIED, $edited, ['(file) is obsolete-modified']];
  }

  /**
   * Builds a file in the layout the templates render.
   *
   * @param array<string, mixed> $overrides
   *   Parts that differ from the defaults: 'imports', 'doc', 'attributes',
   *   'implements' and 'members'.
   */
  protected static function build(array $overrides = []): string {
    $parts = $overrides + [
      'imports' => ['Drupal\x\A'],
      'doc' => "/**\n * Doc.\n */",
      'attributes' => NULL,
      'implements' => ['AInterface'],
      'members' => [self::method('getA', 'a')],
    ];
    $code = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Drupal\\x;\n\n";

    if ($parts['imports'] !== []) {
      $code .= implode('', array_map(static fn(string $import): string => 'use ' . $import . ";\n", $parts['imports'])) . "\n";
    }

    $code .= $parts['doc'] === NULL ? '' : $parts['doc'] . "\n";
    $code .= $parts['attributes'] === NULL ? '' : $parts['attributes'] . "\n";
    $code .= 'class Page extends Base' . ($parts['implements'] === [] ? '' : ' implements ' . implode(', ', $parts['implements'])) . " {\n";
    $code .= $parts['members'] === [] ? '' : "\n" . implode("\n\n", $parts['members']) . "\n\n";

    return $code . "}\n";
  }

  /**
   * Builds a method returning a string.
   */
  protected static function method(string $name, string $value): string {
    return sprintf("  public function %s(): string {\n    return '%s';\n  }", $name, $value);
  }

  /**
   * Records the hashes of a file.
   *
   * @return array{hash: string, members: array<string, string>}
   *   The record.
   */
  protected static function record(string $code): array {
    return ['hash' => Members::hash($code), 'members' => (new MemberSplitter())->split($code)?->hashes() ?? []];
  }

}
