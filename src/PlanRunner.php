<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator;

use Drupal\bundle_class_generator\Generator\FileResult;
use Drupal\bundle_class_generator\Generator\Generator;
use Drupal\bundle_class_generator\Generator\LinkGuard;
use Drupal\bundle_class_generator\Manifest\Manifest;
use Drupal\bundle_class_generator\Manifest\ManifestRepository;
use Drupal\bundle_class_generator\Merge\MergePolicy;
use Drupal\bundle_class_generator\Plan\Naming;
use Drupal\bundle_class_generator\Plan\Plan;
use Drupal\bundle_class_generator\Plan\PlanDrafter;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\Plan\PlanExporter;
use Drupal\bundle_class_generator\Plan\PlanResolver;
use Drupal\bundle_class_generator\Registry\RegistryFactory;
use Drupal\bundle_class_generator\Scheme\ConceptTraitScheme;
use Drupal\bundle_class_generator\Scheme\GeneratedFile;
use Drupal\bundle_class_generator\Scheme\HierarchySchemeInterface;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Runs the plans in the manifests through the scheme and the generator.
 */
final readonly class PlanRunner {

  public function __construct(
    protected ModuleExtensionList $moduleExtensionList,
    protected RegistryFactory $registryFactory,
    protected PlanExporter $planExporter,
    protected Generator $generator,
    protected ConceptTraitScheme $conceptTraitScheme,
    protected ManifestRepository $manifestRepository,
    protected string $root,
    protected PlanDrafter $planDrafter = new PlanDrafter(),
  ) {}

  /**
   * Lists the schemes plans can name.
   *
   * @return array<string, \Drupal\bundle_class_generator\Scheme\HierarchySchemeInterface>
   *   The schemes, keyed by ID.
   */
  public function schemes(): array {
    return [$this->conceptTraitScheme->id() => $this->conceptTraitScheme];
  }

  /**
   * Gets the scheme a plan names.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When no scheme has that ID.
   */
  public function scheme(Plan $plan): HierarchySchemeInterface {
    return $this->schemes()[$plan->scheme] ?? throw new PlanException([sprintf('The plan names scheme "%s". Available schemes: %s.', $plan->scheme, implode(', ', array_keys($this->schemes())))]);
  }

  /**
   * Reads the manifests of every layer, upstream first.
   *
   * @param list<string> $lenient
   *   Modules whose invalid manifest is left out rather than reported. When
   *   any is given, the manifests are neither ordered nor cached.
   *
   * @return array<string, \Drupal\bundle_class_generator\Manifest\Manifest>
   *   The manifests, keyed by module.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When a manifest is invalid or a chain has no single order.
   */
  public function manifests(array $lenient = []): array {
    return $lenient === [] ? $this->manifestRepository->load() : $this->manifestRepository->read($lenient);
  }

  /**
   * Validates the plan of each chain of layers and the records of its modules.
   *
   * A chain whose plan cannot be built or resolved does not stop the others.
   *
   * @param list<string> $modules
   *   Keep only the chains holding these modules, or an empty list for all.
   *
   * @return list<string>
   *   The problems, or an empty list when the plans are valid.
   */
  public function validate(array $modules = []): array {
    try {
      $chains = $this->chains($modules);
      $untrusted = $this->untrusted();
    }
    catch (PlanException $exception) {
      return $exception->errors;
    }

    $errors = [];
    $selected = [];

    foreach ($chains as $chain) {
      try {
        $this->resolve($this->manifestRepository->plan($chain));
      }
      catch (PlanException $exception) {
        $errors = [...$errors, ...$exception->errors];
      }

      $selected = [...$selected, ...array_keys($chain)];
    }

    foreach (array_intersect($untrusted, $selected) as $module) {
      $errors[] = sprintf('The files section of %s/%s does not match its checksum. Generation falls back to comparing renders, and the next run rewrites the record.', $module, Manifest::FILENAME);
    }

    return $errors;
  }

  /**
   * Lists the chains of layers holding some modules.
   *
   * @param list<string> $modules
   *   Keep only the chains holding these modules, or an empty list for all.
   *
   * @return list<array<string, \Drupal\bundle_class_generator\Manifest\Manifest>>
   *   The manifests of each chain, upstream first.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When there is no manifest, a module has none, or the manifests are
   *   invalid.
   */
  protected function chains(array $modules): array {
    foreach (array_diff($modules, array_keys($this->manifests())) as $module) {
      throw new PlanException([sprintf('Module %s has no %s.', $module, Manifest::FILENAME)]);
    }

    $chains = array_values(array_filter($this->manifestRepository->chains(), static fn(array $chain): bool => $modules === [] || array_intersect($modules, array_keys($chain)) !== []));

    if ($chains === []) {
      throw ManifestRepository::noManifests();
    }

    return $chains;
  }

  /**
   * Resolves a plan against the fields of its sources.
   *
   * @return list<\Drupal\bundle_class_generator\Plan\ResolvedLayer>
   *   The resolved layers.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When the plan and the fields disagree.
   */
  public function resolve(Plan $plan): array {
    $this->scheme($plan);

    try {
      $registries = $this->registryFactory->forPlan($plan);
    }
    catch (\RuntimeException | \InvalidArgumentException $exception) {
      throw new PlanException([$exception->getMessage()]);
    }

    return (new PlanResolver())->resolve($plan, $registries);
  }

  /**
   * Rebuilds the plan of 1 module from its code and renders its manifest.
   *
   * The record lists the hashes of a fresh render, so code that differs from
   * the render shows as modified until it is regenerated.
   *
   * @param string $module
   *   The module.
   * @param array<string, mixed> $settings
   *   Layer settings the code cannot show, as PlanExporter::layer() accepts
   *   them.
   * @param bool $force
   *   Whether to replace a manifest the module already has, including one
   *   that is invalid.
   *
   * @return \Drupal\bundle_class_generator\Generator\FileResult
   *   The manifest file, ready to apply.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When the module has a manifest and $force is not set, when another
   *   manifest is invalid, or when the code holds no valid plan.
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When a generated file on disk cannot be read, or a path below the module
   *   directory, the manifest included, passes through a symbolic link.
   */
  public function export(string $module, array $settings, bool $force = FALSE): FileResult {
    $manifests = $this->replaceable($module, $force, 'rebuild it from the code');
    $previous = $manifests[$module] ?? NULL;
    $directory = $this->modulePath($module);
    $layer = $this->planExporter->layer($module, $directory, $settings);
    $layer_module = $layer['module'];
    unset($layer['module']);
    $manifests[$module] = new Manifest((string) $layer_module, $directory, ['scheme' => ConceptTraitScheme::ID] + $layer);
    $chain = $this->chainOf($manifests, $module);
    $plan = $this->manifestRepository->plan($chain);
    $scheme = $this->scheme($plan);
    $files = array_values(array_filter($scheme->files($this->resolve($plan)), static fn(GeneratedFile $file): bool => $file->module === $module));
    $records = [];

    foreach ($this->generator->compare($scheme, $files, [$module => $directory]) as $result) {
      if ($result->record !== NULL) {
        $records[$result->path] = $result->record;
      }
    }

    return $this->manifestResult($this->manifestRepository->build($module, $directory, $plan, $records, $previous));
  }

  /**
   * Drafts the plan of 1 module from the fields and renders its manifest.
   *
   * The draft is returned even when it does not resolve, so it can be edited
   * into a valid plan.
   *
   * @param string $module
   *   The module.
   * @param array<string, mixed> $settings
   *   The 'entity_types' to draft, in order, the 'source_dir' to read instead
   *   of the site, and the 'exclude' patterns.
   * @param bool $force
   *   Whether to replace a manifest the module already has, including one
   *   that is invalid. A manifest whose checksum matches keeps its record.
   *
   * @return array{file: \Drupal\bundle_class_generator\Generator\FileResult, errors: list<string>}
   *   The manifest file, ready to apply, and the problems resolving the chain
   *   with the draft reports.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When the module does not exist, the module has a manifest and $force is
   *   not set, another manifest is invalid, a source cannot be read, or no
   *   entity type carries a field to draft.
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When the manifest file is a symbolic link.
   */
  public function draft(string $module, array $settings, bool $force = FALSE): array {
    $manifests = $this->replaceable($module, $force, 'replace it with a new draft');
    $previous = $manifests[$module] ?? NULL;
    $directory = $this->modulePath($module);
    $source_dir = is_string($settings['source_dir'] ?? NULL) && $settings['source_dir'] !== '' ? $settings['source_dir'] : NULL;
    $entity_type_ids = is_array($settings['entity_types'] ?? NULL) ? array_values(array_map(strval(...), $settings['entity_types'])) : [];
    $placeholder = ['scheme' => ConceptTraitScheme::ID, 'entity_types' => array_fill_keys($entity_type_ids, [])];
    $manifests[$module] = new Manifest($module, $directory, $placeholder);
    $chain = $this->chainOf($manifests, $module);
    [$owned, $lower_concepts, $lower_methods] = $this->lowerNames(array_slice($chain, 0, (int) array_search($module, array_keys($chain), TRUE), TRUE));

    try {
      $source = $source_dir === NULL ? $this->registryFactory->siteSource() : $this->registryFactory->directorySource($source_dir);
      $registry = $source->read($entity_type_ids);
    }
    catch (\RuntimeException | \InvalidArgumentException $exception) {
      throw new PlanException([$exception->getMessage()]);
    }

    $layer = $this->planDrafter->layer($module, $registry, ['source_dir' => $source_dir] + $settings, $owned, $lower_concepts, $lower_methods);
    unset($layer['module']);
    $chain[$module] = new Manifest($module, $directory, ['scheme' => ConceptTraitScheme::ID] + $layer);
    $plan = $this->manifestRepository->plan($chain);
    $errors = [];

    try {
      $this->resolve($plan);
    }
    catch (PlanException $exception) {
      $errors = $exception->errors;
    }

    $built = $this->manifestRepository->build($module, $directory, $plan, $previous?->records() ?? [], $previous);
    // A draft generates nothing, so the date of the last generation stands.
    $manifest = new Manifest($module, $directory, $built->plan, $built->files, $previous?->generatedAt);

    return ['file' => $this->manifestResult($manifest), 'errors' => $errors];
  }

  /**
   * Reads the manifests when the manifest of 1 module can be written.
   *
   * @param string $module
   *   The module.
   * @param bool $force
   *   Whether the module can already have a manifest, including one that is
   *   invalid.
   * @param string $effect
   *   What --force does to an existing manifest, to complete the error.
   *
   * @return array<string, \Drupal\bundle_class_generator\Manifest\Manifest>
   *   The manifests, keyed by module.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When the module does not exist, the module has a manifest and $force is
   *   not set, or another manifest is invalid.
   */
  protected function replaceable(string $module, bool $force, string $effect): array {
    if (!$this->moduleExtensionList->exists($module)) {
      throw new PlanException([sprintf('Module %s does not exist.', $module)]);
    }

    $manifests = $this->manifests($force ? [$module] : []);

    if (isset($manifests[$module]) && !$force) {
      throw new PlanException([sprintf('Module %s already has a %s. Edit its plan section, or add --force to %s.', $module, Manifest::FILENAME, $effect)]);
    }

    return $manifests;
  }

  /**
   * Finds the chain of layers holding a module.
   *
   * @param array<string, \Drupal\bundle_class_generator\Manifest\Manifest> $manifests
   *   The manifests, keyed by module.
   * @param string $module
   *   The module.
   *
   * @return array<string, \Drupal\bundle_class_generator\Manifest\Manifest>
   *   The manifests of the chain, upstream first.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When 2 layers of a chain do not depend on each other.
   */
  protected function chainOf(array $manifests, string $module): array {
    $chain = [];

    foreach ($this->manifestRepository->arrange($manifests) as $candidate) {
      $chain = isset($candidate[$module]) ? $candidate : $chain;
    }

    return $chain;
  }

  /**
   * Lists the fields, concept names and method names lower layers hold.
   *
   * @param array<string, \Drupal\bundle_class_generator\Manifest\Manifest> $lower
   *   The manifests of the lower layers, upstream first.
   *
   * @return array{list<string>, list<string>, array<string, list<string>>}
   *   The keys of the fields lower layers own, their concept names, and
   *   their method name bases keyed by entity type ID.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When a lower plan is invalid or its source cannot be read.
   */
  protected function lowerNames(array $lower): array {
    if ($lower === []) {
      return [[], [], []];
    }

    $plan = $this->manifestRepository->plan($lower);

    try {
      $registries = $this->registryFactory->forPlan($plan);
    }
    catch (\RuntimeException | \InvalidArgumentException $exception) {
      throw new PlanException([$exception->getMessage()]);
    }

    $owned = [];
    $concepts = [];
    $methods = [];

    foreach ($plan->layers as $layer) {
      foreach (array_keys($layer->entityTypes) as $entity_type_id) {
        foreach ($registries[$layer->module]->fields($entity_type_id) as $field) {
          $owned[] = $field->key();
          $methods[$entity_type_id][] = Naming::methodName($layer, $entity_type_id, $field->name);

          if (isset($layer->idGetters[$field->name])) {
            $methods[$entity_type_id][] = $layer->idGetters[$field->name];
          }
        }
      }

      foreach ($layer->concepts as $name => $concept) {
        $concepts[] = $name;

        foreach ($concept->methods as $method => $by_type) {
          foreach (array_keys($by_type) as $entity_type_id) {
            $methods[$entity_type_id][] = $method;
          }
        }
      }
    }

    return [$owned, $concepts, $methods];
  }

  /**
   * Renders the plan and merges every file with the file on disk.
   *
   * @param list<string> $modules
   *   The modules to render, or an empty list for every layer.
   * @param string|null $destination
   *   A directory holding 1 subdirectory per module, used instead of the
   *   module directories. No record is read or written.
   * @param string|null $templates
   *   A directory whose templates take precedence.
   * @param bool $tests
   *   Whether to render the generated accessor tests.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   What to do with edited, deleted and obsolete code.
   *
   * @return list<\Drupal\bundle_class_generator\Generator\FileResult>
   *   The results, with each module's manifest after its files.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When the manifests or the plan are invalid.
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When a file on disk cannot be read, or a path below a module directory,
   *   the manifest included, passes through a symbolic link.
   */
  public function compare(array $modules = [], ?string $destination = NULL, ?string $templates = NULL, bool $tests = TRUE, MergePolicy $policy = new MergePolicy()): array {
    $manifests = $this->manifests();

    if ($manifests === []) {
      throw ManifestRepository::noManifests();
    }

    $modules = $modules === [] ? array_keys($manifests) : $modules;

    foreach (array_diff($modules, array_keys($manifests)) as $module) {
      throw new PlanException([sprintf('Module %s has no %s.', $module, Manifest::FILENAME)]);
    }

    $results = [];

    foreach ($this->manifestRepository->chains() as $chain) {
      $targets = array_values(array_intersect(array_keys($chain), $modules));

      if ($targets !== []) {
        array_push($results, ...$this->compareChain($chain, $targets, $destination, $templates, $tests, $policy));
      }
    }

    return $results;
  }

  /**
   * Renders 1 chain of layers and merges the files of some of its modules.
   *
   * @param array<string, \Drupal\bundle_class_generator\Manifest\Manifest> $chain
   *   The manifests of the chain, upstream first.
   * @param list<string> $modules
   *   The modules of the chain to render.
   * @param string|null $destination
   *   A directory holding 1 subdirectory per module, or NULL.
   * @param string|null $templates
   *   A directory whose templates take precedence.
   * @param bool $tests
   *   Whether to render the generated accessor tests.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   What to do with edited, deleted and obsolete code.
   *
   * @return list<\Drupal\bundle_class_generator\Generator\FileResult>
   *   The results, with each module's manifest after its files.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When the plan is invalid.
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When a file on disk cannot be read.
   */
  protected function compareChain(array $chain, array $modules, ?string $destination, ?string $templates, bool $tests, MergePolicy $policy): array {
    $plan = $this->manifestRepository->plan($chain);
    $scheme = $this->scheme($plan);
    $is_test = static fn(string $path): bool => str_starts_with($path, 'tests/');
    $files = array_values(array_filter($scheme->files($this->resolve($plan)), static fn(GeneratedFile $file): bool => in_array($file->module, $modules, TRUE) && ($tests || !$is_test($file->path))));
    $destinations = [];
    $records = [];
    $kept = [];

    foreach ($modules as $module) {
      $destinations[$module] = $destination === NULL ? $chain[$module]->directory : $destination . '/' . $module;
      $records[$module] = $destination === NULL ? $chain[$module]->records() : [];

      // Skipped tests are neither rendered nor retired, so their records stay.
      if (!$tests) {
        $kept[$module] = array_filter($records[$module], $is_test, ARRAY_FILTER_USE_KEY);
        $records[$module] = array_diff_key($records[$module], $kept[$module]);
      }
    }

    $results = $this->generator->compare($scheme, $files, $destinations, $templates, $records, $policy);

    if ($destination !== NULL) {
      return $results;
    }

    foreach ($modules as $module) {
      $record = $kept[$module] ?? [];

      foreach ($results as $result) {
        if ($result->module === $module && $result->record !== NULL) {
          $record[$result->path] = $result->record;
        }
      }

      $results[] = $this->manifestResult($this->manifestRepository->build($module, $chain[$module]->directory, $plan, $record, $chain[$module]));
    }

    return $results;
  }

  /**
   * Lists the manifests whose record no longer matches its checksum.
   *
   * @return list<string>
   *   The modules.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When a manifest is invalid.
   */
  public function untrusted(): array {
    return array_keys(array_filter($this->manifests(), static fn(Manifest $manifest): bool => !$manifest->trusted));
  }

  /**
   * Gets the generator.
   */
  public function generator(): Generator {
    return $this->generator;
  }

  /**
   * Gets the absolute directory of a module.
   */
  public function modulePath(string $module): string {
    return $this->root . '/' . $this->moduleExtensionList->getPath($module);
  }

  /**
   * Compares a manifest with the file on disk.
   *
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When the manifest file is a symbolic link.
   */
  protected function manifestResult(Manifest $manifest): FileResult {
    LinkGuard::check($manifest->directory, Manifest::FILENAME);
    $new = $this->manifestRepository->encode($manifest);
    $old = is_file($manifest->path()) ? (string) file_get_contents($manifest->path()) : NULL;
    $status = match (TRUE) {
      $old === NULL => FileResult::CREATED,
      $old === $new => FileResult::UNCHANGED,
      default => FileResult::UPDATED,
    };

    return new FileResult($manifest->module, Manifest::FILENAME, $manifest->path(), $status, $old ?? '', $new);
  }

}
