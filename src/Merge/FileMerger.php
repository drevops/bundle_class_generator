<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Merge;

/**
 * Merges a new render with the file on disk, member by member.
 *
 * Each member takes the render or the disk version by its state and the
 * policy. The render supplies the layout, so a file with only current and
 * stale members comes out identical to the render.
 */
final readonly class FileMerger {

  /**
   * Takes the new render.
   */
  private const string RENDER = 'render';

  /**
   * Takes the disk version.
   */
  private const string DISK = 'disk';

  /**
   * Leaves the member or file out.
   */
  private const string NONE = 'none';

  /**
   * Stops on the member or file.
   */
  private const string FAIL = 'fail';

  /**
   * Key prefixes of members whose names PHP matches without regard to case.
   */
  private const array CASE_INSENSITIVE = ['method ', 'implements ', 'trait '];

  public function __construct(
    protected MemberSplitter $memberSplitter = new MemberSplitter(),
  ) {}

  /**
   * Merges a file the plan produces.
   *
   * @param string $render
   *   The new render.
   * @param string|null $disk
   *   The file on disk, or NULL when it is absent.
   * @param array{hash: string, members: array<string, string>}|null $record
   *   The hashes recorded when the file was last generated, or NULL.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   The policy.
   */
  public function merge(string $render, ?string $disk, ?array $record, MergePolicy $policy): Merged {
    $state = (string) MemberState::of($disk === NULL ? NULL : Members::hash($disk), $record['hash'] ?? NULL, Members::hash($render));
    $decision = $this->decide($state, $policy);

    if ($state !== MemberState::STALE && !MemberState::isEdit($state)) {
      return new Merged($state, $decision === self::NONE ? NULL : $render);
    }

    $new = $this->memberSplitter->split($render);
    $old = $this->memberSplitter->split((string) $disk);

    if (!$new instanceof Members || !$old instanceof Members) {
      return new Merged($state, $decision === self::RENDER ? $render : $disk, [], $decision === self::FAIL ? ['(file) is ' . $state] : []);
    }

    // A stale file matches its recorded hash, so each member on disk is the
    // recorded one, even when the record lists no hash for it.
    $recorded = $state === MemberState::STALE ? $old->hashes() : $record['members'] ?? [];

    return $this->mergeMembers($state, $new, $old, $recorded, $policy);
  }

  /**
   * Decides what happens to a file the plan no longer produces.
   *
   * @param string $disk
   *   The file on disk.
   * @param array{hash: string, members: array<string, string>} $record
   *   The hashes recorded when the file was last generated.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   The policy.
   */
  public function retire(string $disk, array $record, MergePolicy $policy): Merged {
    $state = (string) MemberState::of(Members::hash($disk), $record['hash'], NULL);
    $decision = $this->decide($state, $policy);

    return new Merged($state, $decision === self::NONE ? NULL : $disk, [], $decision === self::FAIL ? ['(file) is ' . $state] : []);
  }

  /**
   * Merges 2 parsed versions of a file.
   *
   * @param string $state
   *   The state of the whole file.
   * @param \Drupal\bundle_class_generator\Merge\Members $new
   *   The new render.
   * @param \Drupal\bundle_class_generator\Merge\Members $old
   *   The file on disk.
   * @param array<string, string> $recorded
   *   The recorded member hashes.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   The policy.
   */
  protected function mergeMembers(string $state, Members $new, Members $old, array $recorded, MergePolicy $policy): Merged {
    $recorded = $this->alignKeys($recorded, array_keys($new->ranges));
    $ranges = $this->alignKeys($old->ranges, array_keys($new->ranges + $recorded));
    $old = new Members($old->code, $ranges, $old->importsAt, $old->implementsAt, $old->hasImplements, $old->implementsSeparator, $old->bodyEnd);
    $render_hashes = $new->hashes();
    $disk_hashes = $old->hashes();
    $states = [];
    $failures = [];
    $choices = [];

    foreach (array_keys($render_hashes + $disk_hashes) as $key) {
      $key = (string) $key;
      $member_state = (string) MemberState::of($disk_hashes[$key] ?? NULL, $recorded[$key] ?? NULL, $render_hashes[$key] ?? NULL);
      $choices[$key] = $this->decide($member_state, $policy);

      if ($member_state !== MemberState::CURRENT) {
        $states[$key] = $member_state;
      }

      if ($choices[$key] === self::FAIL) {
        $failures[] = $key . ' is ' . $member_state;
        $choices[$key] = self::DISK;
      }
    }

    $choices = $this->keepUsedImports($choices, $old);
    $edits = [];
    $imports = [];
    $interfaces = [];
    $body = [];

    foreach ($choices as $key => $choice) {
      $kind = explode(' ', $key, 2)[0];
      $in_render = isset($new->ranges[$key]);
      $text = $choice === self::DISK ? $old->text($key) : ($in_render ? $new->text($key) : '');

      if ($kind === 'import' && $choice !== self::NONE) {
        $imports[$key] = $text;
      }

      if ($kind === 'implements' && $choice !== self::NONE) {
        $interfaces[$key] = $text;
      }

      if ($kind === 'import' || $kind === 'implements') {
        continue;
      }

      if (!$in_render) {
        if ($choice === self::DISK) {
          $body[$key] = $text;
        }

        continue;
      }

      [$start, $end] = $new->ranges[$key];

      if ($choice === self::NONE) {
        $edits[] = $this->removal($new->code, $start, $end);
      }
      elseif ($choice === self::DISK) {
        $edits[] = [$start, $end, $text];
      }
    }

    $failures = [...$failures, ...$this->importClashes($imports)];
    $this->importEdits($new, $imports, $edits);
    $this->implementsEdits($new, $interfaces, $edits);
    $header = array_intersect_key($body, ['doc' => TRUE, 'attributes' => TRUE]);
    $this->headerEdits($new, $header, $edits);
    usort($edits, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
    $content = $new->code;

    foreach ($edits as [$start, $end, $text]) {
      $content = substr_replace($content, $text, $start, $end - $start);
    }

    // Every edit ends at or before the end of the body, so the text after it
    // keeps its length.
    $body_end = strlen($content) - strlen($new->code) + $new->bodyEnd;
    $content = $this->appendMembers($content, $body_end, array_diff_key($body, $header));

    return new Merged($state, $content, $states, $failures);
  }

  /**
   * Renames members to the keys they match in PHP.
   *
   * @param array<string, T> $members
   *   The members, keyed by member key.
   * @param list<string> $keys
   *   The member keys to match, the preferred spelling first.
   *
   * @return array<string, T>
   *   The members, with each key spelled as in $keys where the 2 differ only
   *   in the case of a name PHP matches without regard to case.
   *
   * @template T
   */
  protected function alignKeys(array $members, array $keys): array {
    $canonical = [];

    foreach ($keys as $key) {
      if (array_filter(self::CASE_INSENSITIVE, static fn(string $prefix): bool => str_starts_with($key, $prefix)) !== []) {
        $canonical[strtolower($key)] ??= $key;
      }
    }

    $aligned = [];

    foreach ($members as $key => $member) {
      $match = $canonical[strtolower($key)] ?? $key;
      $aligned[isset($members[$match]) ? $key : $match] = $member;
    }

    return $aligned;
  }

  /**
   * Builds the edit that removes a range of the render.
   *
   * The newline ending the range goes with it, and further newlines after it
   * go until at most 1 blank line remains at the join.
   *
   * @return array{int, int, string}
   *   The edit.
   */
  protected function removal(string $code, int $start, int $end): array {
    $before = 0;

    while ($before < 2 && $start - $before > 0 && $code[$start - $before - 1] === "\n") {
      $before++;
    }

    $after = strspn($code, "\n", $end);

    return [$start, $end + min($after, max(1, $before + $after - 2)), ''];
  }

  /**
   * Lists kept imports that bind the same name.
   *
   * @param array<string, string> $imports
   *   The import statements to keep, keyed by member key.
   *
   * @return list<string>
   *   A failure for each name bound twice.
   */
  protected function importClashes(array $imports): array {
    $bound = [];
    $failures = [];

    foreach ($imports as $key => $text) {
      $kind = $this->importKind($text);

      foreach (explode(', ', substr($key, strlen('import '))) as $import) {
        $name = (string) preg_replace('/^.* as |^.*\\\\/', '', $import);
        $local = $kind . ' ' . ($kind === 'const' ? $name : strtolower($name));

        if (isset($bound[$local])) {
          $failures[] = sprintf('imports %s and %s both bind %s', $bound[$local], $import, $name);

          continue;
        }

        $bound[$local] = $import;
      }
    }

    return $failures;
  }

  /**
   * Finds what an import statement binds.
   *
   * @param string $text
   *   The statement, with the comments above it.
   *
   * @return string
   *   'function', 'const' or 'class'.
   */
  protected function importKind(string $text): string {
    // A comment can hold a line that reads like an import.
    $matched = preg_match('~^(?:\s|(?://|#)[^\r\n]*|/\*.*?\*/)*+use\s+(function|const)\b~is', $text, $matches);

    return $matched === 1 ? strtolower($matches[1]) : 'class';
  }

  /**
   * Keeps a dropped disk import that a member kept from disk still names.
   *
   * @param array<string, string> $choices
   *   The version each member takes, keyed by member key.
   * @param \Drupal\bundle_class_generator\Merge\Members $old
   *   The file on disk.
   *
   * @return array<string, string>
   *   The choices, with those imports taken from disk.
   */
  protected function keepUsedImports(array $choices, Members $old): array {
    $kept = '';

    foreach ($choices as $key => $choice) {
      if ($choice === self::DISK && !str_starts_with($key, 'import ')) {
        $kept .= $old->text($key) . "\n";
      }
    }

    foreach ($choices as $key => $choice) {
      if ($choice !== self::NONE || !str_starts_with($key, 'import ') || !isset($old->ranges[$key])) {
        continue;
      }

      // Only constant names are case-sensitive in PHP.
      $flags = $this->importKind($old->text($key)) === 'const' ? '' : 'i';

      foreach (explode(', ', substr($key, strlen('import '))) as $import) {
        $name = (string) preg_replace('/^.* as |^.*\\\\/', '', $import);

        if (preg_match('/\b' . preg_quote($name, '/') . '\b/' . $flags, $kept) === 1) {
          $choices[$key] = self::DISK;
        }
      }
    }

    return $choices;
  }

  /**
   * Adds the edit that rewrites the imports.
   *
   * @param \Drupal\bundle_class_generator\Merge\Members $new
   *   The new render.
   * @param array<string, string> $imports
   *   The import statements to keep, keyed by member key.
   * @param list<array{int, int, string}> $edits
   *   The edits, extended in place.
   */
  protected function importEdits(Members $new, array $imports, array &$edits): void {
    $rendered = array_values(array_filter(array_keys($new->ranges), static fn(string $key): bool => str_starts_with($key, 'import ')));

    if (array_keys($imports) === $rendered && array_values($imports) === array_map($new->text(...), $rendered)) {
      return;
    }

    if (array_diff(array_keys($imports), $rendered) !== []) {
      uksort($imports, strcasecmp(...));
    }

    if ($rendered === []) {
      $edits[] = [$new->importsAt, $new->importsAt, "\n\n" . implode("\n", $imports)];

      return;
    }

    $start = $new->ranges[$rendered[0]][0];
    $end = $new->ranges[$rendered[array_key_last($rendered)]][1];
    $edits[] = $imports === [] ? $this->removal($new->code, $start, $end) : [$start, $end, implode("\n", $imports)];
  }

  /**
   * Adds the edit that rewrites the implemented interfaces.
   *
   * @param \Drupal\bundle_class_generator\Merge\Members $new
   *   The new render.
   * @param array<string, string> $interfaces
   *   The interface names to keep, keyed by member key.
   * @param list<array{int, int, string}> $edits
   *   The edits, extended in place.
   */
  protected function implementsEdits(Members $new, array $interfaces, array &$edits): void {
    $rendered = array_values(array_filter(array_keys($new->ranges), static fn(string $key): bool => str_starts_with($key, 'implements ')));

    if (array_keys($interfaces) === $rendered && array_values($interfaces) === array_map($new->text(...), $rendered)) {
      return;
    }

    $declaration_end = $new->ranges['declaration'][1];

    if ($rendered === []) {
      $edits[] = [$declaration_end, $declaration_end, ' implements ' . implode(', ', $interfaces)];

      return;
    }

    $first = $new->ranges[$rendered[0]][0];
    $prefix = substr($new->code, $declaration_end, $first - $declaration_end);
    $clause = $interfaces === [] ? '' : $prefix . implode($new->implementsSeparator, $interfaces);
    $edits[] = [$declaration_end, $new->implementsAt, $clause];
  }

  /**
   * Adds the edits that insert header members the render does not have.
   *
   * @param \Drupal\bundle_class_generator\Merge\Members $new
   *   The new render.
   * @param array<string, string> $header
   *   The texts of the docblock and the attributes, keyed by member key.
   * @param list<array{int, int, string}> $edits
   *   The edits, extended in place.
   */
  protected function headerEdits(Members $new, array $header, array &$edits): void {
    $order = ['doc', 'attributes', 'declaration'];
    $inserts = [];

    // A header member goes before the next header member the render has, so
    // the docblock stays above the attributes.
    foreach (['doc', 'attributes'] as $index => $key) {
      if (isset($header[$key])) {
        $next = array_values(array_intersect(array_slice($order, $index + 1), array_keys($new->ranges)))[0];
        $at = $new->ranges[$next][0];
        $inserts[$at] = ($inserts[$at] ?? '') . $header[$key] . "\n";
      }
    }

    foreach ($inserts as $at => $text) {
      $edits[] = [$at, $at, $text];
    }
  }

  /**
   * Appends members to a body, with 1 blank line above and below each.
   *
   * @param string $code
   *   The code.
   * @param int $body_end
   *   The position where the body ends.
   * @param array<string, string> $members
   *   The member texts, keyed by member key.
   */
  protected function appendMembers(string $code, int $body_end, array $members): string {
    if ($members === []) {
      return $code;
    }

    // The body can end with or without a blank line.
    $before = substr($code, 0, $body_end);
    $newlines = substr_count($before, "\n", strlen(rtrim($before)));

    return $before . str_repeat("\n", max(0, 2 - $newlines)) . implode("\n\n", $members) . "\n\n" . substr($code, $body_end);
  }

  /**
   * Decides which version a state takes under a policy.
   *
   * @return string
   *   'render', 'disk', 'none' or 'fail'.
   */
  protected function decide(string $state, MergePolicy $policy): string {
    return match ($state) {
      MemberState::CUSTOM => self::DISK,
      MemberState::MISSING => $policy->missing === MergePolicy::RESTORE ? self::RENDER : self::NONE,
      MemberState::OBSOLETE => $policy->obsolete === MergePolicy::DELETE ? self::NONE : self::DISK,
      MemberState::MODIFIED, MemberState::CONFLICT => match ($policy->modified) {
        MergePolicy::KEEP => self::DISK,
        MergePolicy::OVERWRITE => self::RENDER,
        default => self::FAIL,
      },
      MemberState::OBSOLETE_MODIFIED => match ($policy->modified) {
        MergePolicy::KEEP => self::DISK,
        MergePolicy::OVERWRITE => self::NONE,
        default => self::FAIL,
      },
      default => self::RENDER,
    };
  }

}
