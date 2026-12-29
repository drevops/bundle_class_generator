<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Generator;

use Drupal\bundle_class_generator\Merge\FileMerger;
use Drupal\bundle_class_generator\Merge\MemberSplitter;
use Drupal\bundle_class_generator\Merge\Members;
use Drupal\bundle_class_generator\Merge\Merged;
use Drupal\bundle_class_generator\Merge\MergePolicy;
use Drupal\bundle_class_generator\Scheme\GeneratedFile;
use Drupal\bundle_class_generator\Scheme\HierarchySchemeInterface;
use DrupalCodeGenerator\Helper\Renderer\TwigRenderer;
use DrupalCodeGenerator\Twig\TwigEnvironment;
use Psr\Log\NullLogger;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Loader\FilesystemLoader;

/**
 * Renders the files a scheme lists and merges them with the files on disk.
 *
 * The same files and variables always render the same content. What reaches
 * the disk also depends on the recorded hashes and the merge policy.
 */
final readonly class Generator {

  /**
   * The directory holding the module's templates.
   */
  protected string $templateDirectory;

  public function __construct(
    ?string $template_directory = NULL,
    protected Filesystem $filesystem = new Filesystem(),
    protected FileMerger $fileMerger = new FileMerger(),
    protected MemberSplitter $memberSplitter = new MemberSplitter(),
  ) {
    $this->templateDirectory = $template_directory ?? dirname(__DIR__, 2) . '/templates';
  }

  /**
   * Renders files and merges each with the file on disk.
   *
   * A recorded file the scheme no longer lists is retired: deleted when it
   * is unedited, or kept by the policy when it was edited.
   *
   * On a case-insensitive filesystem, a recorded path can name the same file
   * as a listed one. That file is merged and renamed, and not retired. Neither
   * is a listed file that the filesystem finds under another spelling.
   *
   * @param \Drupal\bundle_class_generator\Scheme\HierarchySchemeInterface $scheme
   *   The scheme that listed the files.
   * @param list<\Drupal\bundle_class_generator\Scheme\GeneratedFile> $files
   *   The files.
   * @param array<string, string> $destinations
   *   The directory of each module.
   * @param string|null $templates
   *   A directory whose templates take precedence over the module's own.
   * @param array<string, array<string, array{hash: string, members: array<string, string>}>> $records
   *   The hashes recorded when the files were last generated, keyed by module
   *   and path.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   What to do with edited, deleted and obsolete code.
   *
   * @return list<\Drupal\bundle_class_generator\Generator\FileResult>
   *   The results, in file order, followed by retired files.
   *
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When a file on disk cannot be read, or a path below a module directory
   *   passes through a symbolic link.
   */
  public function compare(HierarchySchemeInterface $scheme, array $files, array $destinations, ?string $templates = NULL, array $records = [], MergePolicy $policy = new MergePolicy()): array {
    $renderer = $this->renderer($scheme, $templates);
    $results = [];
    $produced = [];

    foreach ($files as $file) {
      $directory = $destinations[$file->module] ?? throw new \InvalidArgumentException(sprintf('No destination was given for module %s.', $file->module));
      $absolute = $directory . '/' . $file->path;
      LinkGuard::check($directory, $file->path);
      $old = is_file($absolute) ? $this->filesystem->readFile($absolute) : NULL;
      $disk_path = $old === NULL ? $file->path : $this->diskPath($directory, $file->path);
      $produced[$file->module][$file->path] = TRUE;
      $produced[$file->module][$disk_path] = TRUE;
      $new = $this->render($renderer, $file);
      $module_records = $records[$file->module] ?? [];
      $previous = $module_records[$file->path] ?? ($old === NULL ? NULL : $this->recordOf($module_records, $directory, $disk_path));
      $merged = $this->fileMerger->merge($new, $old, $previous, $policy);
      $results[] = $this->result($file->module, $file->path, $absolute, $old, $merged, $this->keepObsolete($this->record($new), $merged->content, $previous), $disk_path);
    }

    foreach ($records as $module => $module_records) {
      foreach ($module_records as $path => $record) {
        $absolute = ($destinations[$module] ?? '') . '/' . $path;

        if (isset($produced[$module][$path]) || !isset($destinations[$module]) || !is_file($absolute)) {
          continue;
        }

        LinkGuard::check($destinations[$module], $path);

        if (isset($produced[$module][$this->diskPath($destinations[$module], $path)]) || $this->isProducedFile($absolute, $destinations[$module], $produced[$module] ?? [])) {
          continue;
        }

        $old = $this->filesystem->readFile($absolute);
        $merged = $this->fileMerger->retire($old, $record, $policy);
        $results[] = $this->result($module, $path, $absolute, $old, $merged, $merged->content === NULL ? NULL : $record);
      }
    }

    return $results;
  }

  /**
   * Spells the path of an existing file as the directories list it.
   *
   * On a case-insensitive filesystem, a file is found under any letter case
   * of its name.
   *
   * @param string $directory
   *   The module directory.
   * @param string $path
   *   The path relative to the module directory.
   */
  protected function diskPath(string $directory, string $path): string {
    $spelled = [];

    foreach (explode('/', $path) as $segment) {
      $parent = implode('/', [$directory, ...$spelled]);
      $names = is_readable($parent) ? (scandir($parent) ?: []) : [];

      if (!in_array($segment, $names, TRUE)) {
        $matches = array_filter($names, static fn(string $name): bool => mb_strtolower($name) === mb_strtolower($segment));
        $segment = reset($matches) ?: $segment;
      }

      $spelled[] = $segment;
    }

    return implode('/', $spelled);
  }

  /**
   * Checks whether an existing file is the file of a produced path.
   *
   * A filesystem can match names that differ in more than letter case, such as
   * 2 Unicode normalization forms, so the files are compared by device and
   * inode.
   *
   * @param string $absolute
   *   The absolute path of the file.
   * @param string $directory
   *   The module directory.
   * @param array<string, true> $produced
   *   The produced paths relative to the module directory, as keys.
   */
  protected function isProducedFile(string $absolute, string $directory, array $produced): bool {
    $stat = stat($absolute);

    // A filesystem without inodes reports 0 for every file.
    if ($stat === FALSE || $stat['ino'] === 0) {
      return FALSE;
    }

    foreach (array_keys($produced) as $path) {
      $other = is_file($directory . '/' . $path) ? stat($directory . '/' . $path) : FALSE;

      if ($other !== FALSE && $other['ino'] === $stat['ino'] && $other['dev'] === $stat['dev']) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Finds the record of a file that is recorded in another letter case.
   *
   * @param array<string, array{hash: string, members: array<string, string>}> $records
   *   The records of the module, keyed by path.
   * @param string $directory
   *   The module directory.
   * @param string $disk_path
   *   The path of the file as diskPath() spells it.
   *
   * @return array{hash: string, members: array<string, string>}|null
   *   The record, or NULL when no recorded path names the file.
   */
  protected function recordOf(array $records, string $directory, string $disk_path): ?array {
    foreach ($records as $path => $record) {
      if (mb_strtolower($path) === mb_strtolower($disk_path) && is_file($directory . '/' . $path) && $this->diskPath($directory, $path) === $disk_path) {
        return $record;
      }
    }

    return NULL;
  }

  /**
   * Adds the recorded hashes of obsolete members the merge kept.
   *
   * @param array{hash: string, members: array<string, string>} $record
   *   The record of the render.
   * @param string|null $content
   *   The merged content, or NULL when the file is to be absent.
   * @param array{hash: string, members: array<string, string>}|null $previous
   *   The record of the last run, or NULL.
   *
   * @return array{hash: string, members: array<string, string>}
   *   The record, with each kept obsolete member's earlier hash.
   */
  protected function keepObsolete(array $record, ?string $content, ?array $previous): array {
    if ($content === NULL || $previous === NULL) {
      return $record;
    }

    // The members of a file that does not split are unknown, so each recorded
    // one counts as kept.
    $kept = $this->memberSplitter->split($content)->ranges ?? $previous['members'];
    $record['members'] += array_intersect_key($previous['members'], $kept);

    return $record;
  }

  /**
   * Hashes a rendered file and its members for the manifest.
   *
   * The header is left out of the record, so a header that differs from the
   * render of an edited file counts as modified.
   *
   * @return array{hash: string, members: array<string, string>}
   *   The record.
   */
  public function record(string $content): array {
    $members = $this->memberSplitter->split($content)?->hashes() ?? [];
    unset($members[MemberSplitter::HEADER]);

    return ['hash' => Members::hash($content), 'members' => $members];
  }

  /**
   * Applies results to disk.
   *
   * Nothing is written when a file to change no longer holds the content it
   * was compared with, or when its path now passes through a symbolic link.
   *
   * @param list<\Drupal\bundle_class_generator\Generator\FileResult> $results
   *   The results of compare().
   *
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When a file changed after the comparison, its path passes through a
   *   symbolic link, or it cannot be read, written or deleted.
   */
  public function apply(array $results): void {
    $changes = array_filter($results, static fn(FileResult $result): bool => $result->isChange());

    foreach ($changes as $result) {
      // A link can replace a directory between compare() and this call.
      LinkGuard::check(substr($result->absolutePath, 0, -strlen($result->path) - 1), $result->path);

      $disk = is_file($result->absolutePath) ? $this->filesystem->readFile($result->absolutePath) : NULL;

      if ($disk !== ($result->status === FileResult::CREATED ? NULL : $result->old)) {
        throw new IOException(sprintf('%s changed after it was compared, so nothing was written. Run the command again.', $result->absolutePath), 0, NULL, $result->absolutePath);
      }
    }

    foreach ($changes as $result) {
      if ($result->previousPath !== NULL) {
        $this->rename($result->absolutePath, basename($result->previousPath));
      }

      match ($result->status) {
        FileResult::CREATED, FileResult::UPDATED => $this->filesystem->dumpFile($result->absolutePath, $result->new),
        FileResult::DELETED => $this->filesystem->remove($result->absolutePath),
        default => NULL,
      };
    }
  }

  /**
   * Gives a file the letter case of its path.
   *
   * A write to an existing file keeps the letter case of its name. A rename
   * between 2 names of 1 file can do nothing, so the file gets another name in
   * between.
   *
   * @param string $absolute
   *   The absolute path with the new name.
   * @param string $previous_name
   *   The name of the file on disk.
   *
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When the file cannot be renamed. The file has its previous name, or the
   *   message holds its temporary path.
   */
  protected function rename(string $absolute, string $previous_name): void {
    $temporary = $this->filesystem->tempnam(dirname($absolute), basename($absolute));
    $this->filesystem->rename($absolute, $temporary, TRUE);

    try {
      $this->filesystem->rename($temporary, $absolute);
    }
    catch (IOException $exception) {
      $this->filesystem->rename($temporary, dirname($absolute) . '/' . $previous_name);

      throw $exception;
    }
  }

  /**
   * Renders a unified diff of a result.
   */
  public function diff(FileResult $result): string {
    $header = sprintf("--- a/%s/%s\n+++ b/%s/%s\n", $result->module, $result->previousPath ?? $result->path, $result->module, $result->path);

    return (new Differ(new UnifiedDiffOutputBuilder($header)))->diff($result->old, $result->new);
  }

  /**
   * Creates a renderer looking up templates in override, scheme, then root.
   */
  protected function renderer(HierarchySchemeInterface $scheme, ?string $templates): TwigRenderer {
    $paths = [$this->templateDirectory . '/' . $scheme->templateDirectory(), $this->templateDirectory];

    if ($templates !== NULL) {
      if (!is_dir($templates)) {
        throw new \InvalidArgumentException(sprintf('The template directory %s does not exist.', $templates));
      }

      array_unshift($paths, $templates);
    }

    $twig = new TwigEnvironment(new FilesystemLoader($paths), ['autoescape' => FALSE, 'strict_variables' => TRUE]);
    $twig->addExtension(new TwigExtension());
    $renderer = new TwigRenderer($twig);
    $renderer->setLogger(new NullLogger());

    return $renderer;
  }

  /**
   * Renders 1 file.
   */
  protected function render(TwigRenderer $renderer, GeneratedFile $file): string {
    return $renderer->render($file->template, $file->variables);
  }

  /**
   * Builds the result of 1 merged file.
   *
   * @param string $module
   *   The module.
   * @param string $path
   *   The path relative to the module directory.
   * @param string $absolute
   *   The path on disk.
   * @param string|null $old
   *   The content on disk, or NULL when the file is absent.
   * @param \Drupal\bundle_class_generator\Merge\Merged $merged
   *   The merge outcome.
   * @param array{hash: string, members: array<string, string>}|null $record
   *   The hashes to record, or NULL to record nothing.
   * @param string|null $disk_path
   *   The path as diskPath() spells it, or NULL when it is the same path.
   */
  protected function result(string $module, string $path, string $absolute, ?string $old, Merged $merged, ?array $record, ?string $disk_path = NULL): FileResult {
    // A directory can hold files that are not generated, so only the name of
    // the file itself changes.
    $previous_path = $disk_path === NULL || basename($disk_path) === basename($path) ? NULL : $disk_path;
    $status = match (TRUE) {
      $merged->content === NULL => $old === NULL ? FileResult::UNCHANGED : FileResult::DELETED,
      $old === NULL => FileResult::CREATED,
      $old === $merged->content && $previous_path === NULL => FileResult::UNCHANGED,
      default => FileResult::UPDATED,
    };

    return new FileResult($module, $path, $absolute, $status, $old ?? '', $merged->content ?? '', $merged->state, $merged->members, $merged->failures, $record, $previous_path);
  }

}
