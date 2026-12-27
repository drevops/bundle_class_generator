<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Merge;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Const_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\PropertyItem;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\UseItem;
use PhpParser\ParserFactory;

/**
 * Splits a PHP file holding 1 class, interface or trait into members.
 *
 * A member is the header, an import, the docblock, the attributes, the
 * declaration, 1 implemented interface, or 1 statement of the body: a trait
 * use, a constant, a property or a method. The header is everything up to the
 * namespace name, and a comment belongs to the member below it. Member keys
 * stay the same while the text changes, so 2 versions of a file can be compared
 * member by member.
 */
final class MemberSplitter {

  /**
   * The key of the member holding everything up to the namespace name.
   */
  public const string HEADER = 'header';

  /**
   * Splits code into members.
   *
   * @return \Drupal\bundle_class_generator\Merge\Members|null
   *   The members, or NULL when the code does not parse, does not hold
   *   exactly 1 class, interface or trait in 1 namespace, groups imports,
   *   holds other code or a comment outside every member, or holds 2 members
   *   with 1 key.
   */
  public function split(string $code): ?Members {
    try {
      $statements = (new ParserFactory())->createForHostVersion()->parse($code) ?? [];
    }
    catch (Error) {
      return NULL;
    }

    $namespaces = array_values(array_filter($statements, static fn(Node $node): bool => $node instanceof Namespace_));

    if (count($namespaces) !== 1 || !$namespaces[0]->name instanceof Name) {
      return NULL;
    }

    $namespace = $namespaces[0];
    $classes = array_values(array_filter($namespace->stmts, static fn(Node $node): bool => $node instanceof ClassLike));

    if (count($classes) !== 1 || !$classes[0]->name instanceof Identifier || $classes[0] instanceof Enum_) {
      return NULL;
    }

    // A grouped import has no member key and code outside the class belongs
    // to no member, so such a file merges as a whole.
    $outside = [
      ...array_filter($statements, static fn(Node $node): bool => !$node instanceof Namespace_ && !$node instanceof Declare_),
      ...array_filter($namespace->stmts, static fn(Node $node): bool => !$node instanceof Use_ && !$node instanceof ClassLike),
    ];

    if ($outside !== []) {
      return NULL;
    }

    $class = $classes[0];
    $name_end = $namespace->name->getEndFilePos() + 1;
    $ranges = [self::HEADER => [0, $name_end]];
    $imports_at = $name_end + strcspn($code, ';{', $name_end) + 1;

    foreach ($namespace->stmts as $statement) {
      if ($statement instanceof Use_) {
        $names = array_map(static fn(UseItem $item): string => $item->name->toString() . ($item->alias instanceof Identifier ? ' as ' . $item->alias->toString() : ''), $statement->uses);
        $start = $this->memberStart($code, $this->commentStart($statement));
        $key = 'import ' . implode(', ', $names);

        // A second range would replace the first, so a merge would drop it.
        if (isset($ranges[$key])) {
          return NULL;
        }

        $ranges[$key] = [$start, $statement->getEndFilePos() + 1];
        $imports_at = $statement->getEndFilePos() + 1;
      }
    }

    $comments = $class->getComments();

    if ($comments !== []) {
      $doc_end = $comments[array_key_last($comments)]->getEndFilePos() + 1;
      $ranges['doc'] = [$this->memberStart($code, $comments[0]->getStartFilePos()), $doc_end];
    }

    $declaration_start = $class->getStartFilePos();

    if ($class->attrGroups !== []) {
      $last = $class->attrGroups[array_key_last($class->attrGroups)];
      $start = $this->memberStart($code, $class->attrGroups[0]->getStartFilePos());
      $ranges['attributes'] = [$start, $last->getEndFilePos() + 1];
      $declaration_start = max($declaration_start, $last->getEndFilePos() + 1);
      $declaration_start += strspn($code, " \t\r\n", $declaration_start);
    }

    $parents = match (TRUE) {
      $class instanceof Class_ => $class->extends instanceof Name ? [$class->extends] : [],
      $class instanceof Interface_ => $class->extends,
      default => [],
    };
    $declaration_end = ($parents === [] ? $class->name->getEndFilePos() : $parents[array_key_last($parents)]->getEndFilePos()) + 1;
    $ranges['declaration'] = [$declaration_start, $declaration_end];
    $implements_at = $declaration_end;
    $interfaces = $class instanceof Class_ ? $class->implements : [];
    $separator = ', ';

    foreach ($interfaces as $index => $interface) {
      $ranges['implements ' . $interface->toString()] = [$interface->getStartFilePos(), $interface->getEndFilePos() + 1];
      $implements_at = $interface->getEndFilePos() + 1;

      if ($index === 1) {
        $previous = $interfaces[0]->getEndFilePos() + 1;
        $separator = substr($code, $previous, $interface->getStartFilePos() - $previous);
      }
    }

    foreach ($class->stmts as $index => $statement) {
      $key = match (TRUE) {
        $statement instanceof TraitUse => 'trait ' . implode(', ', array_map(static fn(Name $name): string => $name->toString(), $statement->traits)),
        $statement instanceof ClassConst => 'const ' . implode(', ', array_map(static fn(Const_ $const): string => $const->name->toString(), $statement->consts)),
        $statement instanceof Property => 'property ' . implode(', ', array_map(static fn(PropertyItem $item): string => $item->name->toString(), $statement->props)),
        $statement instanceof ClassMethod => 'method ' . $statement->name->toString(),
        default => 'statement ' . $index,
      };

      if (isset($ranges[$key])) {
        return NULL;
      }

      $ranges[$key] = [$this->memberStart($code, $this->commentStart($statement)), $statement->getEndFilePos() + 1];
    }

    // A merge copies members only, so it would drop any other text.
    if (!$this->isCovered($code, $ranges)) {
      return NULL;
    }

    return new Members($code, $ranges, $imports_at, $implements_at, $interfaces !== [], $separator, $this->memberStart($code, $class->getEndFilePos()));
  }

  /**
   * Checks whether only punctuation is left outside the members.
   *
   * @param string $code
   *   The code.
   * @param array<string, array{int, int}> $ranges
   *   The range of each member, keyed by member key.
   */
  protected function isCovered(string $code, array $ranges): bool {
    usort($ranges, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
    $rest = '';
    $position = 0;

    foreach ($ranges as [$start, $end]) {
      $rest .= substr($code, $position, max(0, $start - $position)) . ' ';
      $position = max($position, $end);
    }

    return preg_match('/^(?:[\s,;{}]|\bimplements\b)*+$/iD', $rest . substr($code, $position)) === 1;
  }

  /**
   * Finds where a statement and the comments above it start.
   */
  protected function commentStart(Node $statement): int {
    $comments = $statement->getComments();

    return $comments === [] ? $statement->getStartFilePos() : $comments[0]->getStartFilePos();
  }

  /**
   * Finds where a member starting at a position begins.
   *
   * A member includes its indentation, but not code that shares its line.
   */
  protected function memberStart(string $code, int $position): int {
    $line_start = $this->lineStart($code, $position);

    return trim(substr($code, $line_start, $position - $line_start)) === '' ? $line_start : $position;
  }

  /**
   * Finds the start of the line holding a position.
   */
  protected function lineStart(string $code, int $position): int {
    // strrpos() throws for a negative offset before the start of the code.
    if ($position === 0) {
      return 0;
    }

    $newline = strrpos($code, "\n", $position - strlen($code) - 1);

    return $newline === FALSE ? 0 : $newline + 1;
  }

}
