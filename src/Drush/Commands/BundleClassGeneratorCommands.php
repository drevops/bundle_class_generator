<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Drush\Commands;

use Drupal\bundle_class_generator\Analysis\CoverageReport;
use Drupal\bundle_class_generator\Analysis\DiagramBuilder;
use Drupal\bundle_class_generator\Analysis\MigrationReport;
use Drupal\bundle_class_generator\Drush\LiteralFormatter;
use Drupal\bundle_class_generator\Drush\LiteralRows;
use Drupal\bundle_class_generator\Generator\FileResult;
use Drupal\bundle_class_generator\Manifest\Manifest;
use Drupal\bundle_class_generator\Merge\MemberState;
use Drupal\bundle_class_generator\Merge\MergePolicy;
use Drupal\bundle_class_generator\Plan\Layer;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\PlanRunner;
use Drupal\bundle_class_generator\Registry\EntityTypeException;
use Drupal\bundle_class_generator\Registry\Field;
use Drupal\bundle_class_generator\Registry\FieldSourceException;
use Drupal\bundle_class_generator\Registry\RegistryFactory;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Drush commands that generate bundle classes and report on them.
 */
final class BundleClassGeneratorCommands extends DrushCommands {

  use AutowireTrait;

  /**
   * The exit code of a check that found out-of-date files.
   */
  public const int EXIT_OUTDATED = 2;

  /**
   * The entity types read when --entity-type is not given.
   */
  private const array DEFAULT_ENTITY_TYPES = ['block_content', 'media', 'node', 'paragraph'];

  public function __construct(
    protected readonly PlanRunner $planRunner,
    protected readonly RegistryFactory $registryFactory,
    protected readonly CoverageReport $coverageReport,
    protected readonly DiagramBuilder $diagramBuilder,
    protected readonly MigrationReport $migrationReport,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct();
  }

  /**
   * List every field on every bundle, with types and shared-field groups.
   */
  #[CLI\Command(name: 'bundle-class-generator:fields', aliases: ['bcg:fields'])]
  #[CLI\Option(name: 'source', description: 'Where to read fields from: site (active configuration) or dir (field.storage and field.field YAML).')]
  #[CLI\Option(name: 'dir', description: 'Config directory to read. Required with --source=dir.')]
  #[CLI\Option(name: 'entity-type', description: 'Limit to these entity types, comma separated.')]
  #[CLI\Option(name: 'bundle', description: 'Limit to these bundles, comma separated.')]
  #[CLI\Option(name: 'exclude', description: 'Skip these fields, comma separated. Accepts wildcards, such as field_n_metatags*.')]
  #[CLI\Option(name: 'groups', description: 'Add the shared-field groups: fields that sit on exactly the same set of bundles.')]
  #[CLI\FieldLabels(labels: [
    'entity_type' => 'Entity type',
    'bundle' => 'Bundle',
    'field' => 'Field',
    'label' => 'Label',
    'type' => 'Type',
    'cardinality' => 'Cardinality',
    'target' => 'Target',
    'bundles' => 'Bundles',
  ])]
  #[CLI\DefaultTableFields(fields: ['entity_type', 'bundle', 'field', 'label', 'type', 'cardinality', 'target'])]
  #[CLI\Usage(name: 'drush bcg:fields', description: 'All fields on the active site, as a table.')]
  #[CLI\Usage(name: 'drush bcg:fields --format=json', description: 'Full registry for tools and AI skills.')]
  #[CLI\Usage(name: 'drush bcg:fields --source=dir --dir=themes/contrib/civictheme/config/install', description: 'Read field config from a directory instead of the site.')]
  #[CLI\Usage(name: 'drush bcg:fields --entity-type=paragraph --groups', description: 'Only paragraph fields, with fields grouped by the exact bundles that carry them.')]
  public function fields(
    array $options = [
      'source' => 'site',
      'dir' => NULL,
      'entity-type' => NULL,
      'bundle' => NULL,
      'exclude' => NULL,
      'groups' => FALSE,
      'format' => 'table',
    ],
  ): LiteralRows|int {
    $error = $this->invalidOption('source', $options['source'], [Layer::SOURCE_SITE, Layer::SOURCE_DIR]) ?? $this->missingDirectory($options['source'], $options['dir']);

    if ($error !== NULL) {
      return $this->failure([$error], $this->errorOutput());
    }

    $entity_types = $this->entityTypes($options['entity-type']);
    $source = $options['source'] === Layer::SOURCE_DIR ? $this->registryFactory->directorySource((string) $options['dir']) : $this->registryFactory->siteSource();

    try {
      $registry = $source->read($entity_types);
    }
    catch (EntityTypeException | FieldSourceException $exception) {
      // Standard output holds only the formatted rows.
      return $this->failure([$exception->getMessage()], $this->errorOutput());
    }

    $bundles = $this->list($options['bundle']);
    $layer = new Layer('x', 'x', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, [], exclude: $this->list($options['exclude']));
    $rows = [];

    foreach ($registry->bundles() as $bundle) {
      if ($bundles !== [] && !in_array($bundle->name, $bundles, TRUE)) {
        continue;
      }

      foreach ($bundle->fields as $field_name) {
        $field = $registry->field($bundle->entityType, $field_name);

        if (!$field instanceof Field || $layer->excludes($field_name)) {
          continue;
        }

        $rows[] = [
          'entity_type' => $bundle->entityType,
          'bundle' => $bundle->name,
          'field' => $field_name,
          'label' => $field->label,
          'type' => $field->type,
          'cardinality' => $field->cardinality,
          'target' => (string) $field->targetType,
          'bundles' => implode(',', $field->bundles),
        ];
      }
    }

    if ($options['groups']) {
      foreach ($registry->groups() as $group) {
        $fields = array_filter($group['fields'], static fn(string $field_name): bool => !$layer->excludes($field_name));

        if ($fields === [] || ($bundles !== [] && array_intersect($bundles, $group['bundles']) === [])) {
          continue;
        }

        $rows[] = [
          'entity_type' => $group['entity_type'],
          'bundle' => '(group)',
          'field' => implode(',', $fields),
          'label' => '',
          'type' => '',
          'cardinality' => '',
          'target' => '',
          'bundles' => implode(',', $group['bundles']),
        ];
      }
    }

    return $this->rows($rows);
  }

  /**
   * Write a module's manifest with a draft plan read from the fields.
   */
  #[CLI\Command(name: 'bundle-class-generator:plan', aliases: ['bcg:plan'])]
  #[CLI\Argument(name: 'module', description: 'The module that receives the generated code.')]
  #[CLI\Option(name: 'source-dir', description: 'Read fields from this config directory, relative to the Drupal root, instead of the active site.')]
  #[CLI\Option(name: 'entity-types', description: 'The entity types, comma separated, in the order the generated docblocks list them. Defaults to the block_content, media, node and paragraph entity types that carry fields.')]
  #[CLI\Option(name: 'exclude', description: 'Fields that get no accessor, comma separated. Accepts wildcards.')]
  #[CLI\Option(name: 'force', description: 'Replace the manifest the module already has, even one that does not load. A manifest whose checksum matches keeps its record of generated files.')]
  #[CLI\Usage(name: 'drush bcg:plan yoursite_entity', description: 'Draft the plan of yoursite_entity from the fields of the active site.')]
  #[CLI\Usage(name: 'drush bcg:plan base_entity --source-dir=themes/contrib/civictheme/config/install --entity-types=node,paragraph', description: 'Draft the plan of an upstream layer from the fields a theme ships.')]
  #[CLI\Usage(name: 'drush bcg:plan yoursite_entity --force', description: 'Replace the plan of yoursite_entity with a new draft.')]
  public function plan(
    string $module,
    array $options = [
      'source-dir' => NULL,
      'entity-types' => NULL,
      'exclude' => NULL,
      'force' => FALSE,
    ],
  ): int {
    try {
      $settings = [
        'source_dir' => $options['source-dir'],
        'entity_types' => $this->entityTypes($options['entity-types']),
        'exclude' => $this->list($options['exclude']),
      ];
      $draft = $this->planRunner->draft($module, $settings, (bool) $options['force']);
      $this->planRunner->generator()->apply([$draft['file']]);
    }
    catch (PlanException $exception) {
      return $this->failure($exception->errors);
    }
    catch (IOException $exception) {
      return $this->failure([$exception->getMessage()]);
    }

    $this->output()->writeln(sprintf('%s %s/%s.', ucfirst($draft['file']->status), $module, $draft['file']->path));

    if ($draft['errors'] !== []) {
      $this->output()->writeln('Edit the plan until "drush bcg:validate" passes:');

      return $this->failure($draft['errors']);
    }

    $this->output()->writeln('Edit the plan to rename concepts and adjust groupings, then run "drush bcg:validate" and "drush bcg:generate".');

    return self::EXIT_SUCCESS;
  }

  /**
   * Write a module's manifest from the bundle class hierarchy it contains.
   */
  #[CLI\Command(name: 'bundle-class-generator:export', aliases: ['bcg:export'])]
  #[CLI\Argument(name: 'module', description: 'The module that owns the generated code.')]
  #[CLI\Option(name: 'source-dir', description: 'Read fields from this config directory, relative to the Drupal root, instead of the active site.')]
  #[CLI\Option(name: 'entity-types', description: 'The entity types, comma separated, in the order the generated docblocks list them. Defaults to the entity types the code holds, sorted.')]
  #[CLI\Option(name: 'exclude', description: 'Fields that get no accessor, comma separated. Accepts wildcards.')]
  #[CLI\Option(name: 'manual', description: 'Concepts whose interface and traits are written by hand, comma separated.')]
  #[CLI\Option(name: 'force', description: 'Replace the manifest the module already has, even one that does not load. Settings not given as options are kept from a manifest that loads.')]
  #[CLI\Usage(name: 'drush bcg:export base_entity --source-dir=themes/contrib/civictheme/config/install --manual=Image', description: 'Create the manifest of an upstream layer whose fields come from a theme.')]
  #[CLI\Usage(name: 'drush bcg:export yoursite_entity --exclude=field_n_metatags', description: 'Create the manifest of the site layer.')]
  #[CLI\Usage(name: 'drush bcg:export yoursite_entity --force', description: "Rebuild a manifest from the code, keeping the manifest's settings.")]
  public function export(
    string $module,
    array $options = [
      'source-dir' => NULL,
      'entity-types' => NULL,
      'exclude' => NULL,
      'manual' => NULL,
      'force' => FALSE,
    ],
  ): int {
    try {
      $previous = $this->planRunner->manifests($options['force'] ? [$module] : [])[$module]->plan ?? [];
      $settings = [
        'namespace' => $previous['namespace'] ?? NULL,
        'source_dir' => $options['source-dir'] ?? $previous['source_dir'] ?? NULL,
        'entity_types' => $this->list($options['entity-types']) ?: array_keys(is_array($previous['entity_types'] ?? NULL) ? $previous['entity_types'] : []),
        'exclude' => $options['exclude'] === NULL ? ($previous['exclude'] ?? []) : $this->list($options['exclude']),
        'manual' => $options['manual'] === NULL ? ($previous['manual'] ?? []) : $this->list($options['manual']),
      ];
      $result = $this->planRunner->export($module, $settings, (bool) $options['force']);
      $this->planRunner->generator()->apply([$result]);
    }
    catch (PlanException $exception) {
      return $this->failure($exception->errors);
    }
    catch (IOException $exception) {
      return $this->failure([$exception->getMessage()]);
    }

    $this->output()->writeln(sprintf('%s %s/%s.', ucfirst($result->status), $module, $result->path));

    return self::EXIT_SUCCESS;
  }

  /**
   * Check every manifest and its plan against the fields, writing nothing.
   */
  #[CLI\Command(name: 'bundle-class-generator:validate', aliases: ['bcg:validate'])]
  #[CLI\Option(name: 'format', description: 'Output format: table or json.')]
  #[CLI\Argument(name: 'modules', description: 'Validate only the chains of layers holding these modules, comma separated.')]
  #[CLI\Usage(name: 'drush bcg:validate', description: 'Validate the manifests and the plan of each chain of layers.')]
  #[CLI\Usage(name: 'drush bcg:validate yoursite_entity', description: 'Validate the chain holding yoursite_entity.')]
  public function validate(string $modules = '', array $options = ['format' => 'table']): int {
    $error = $this->invalidOption('format', $options['format'], ['table', 'json']);

    if ($error !== NULL) {
      return $this->failure([$error]);
    }

    $errors = $this->planRunner->validate($this->list($modules));

    if ($options['format'] === 'json') {
      $this->print(json_encode(['valid' => $errors === [], 'errors' => $errors], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

      return $errors === [] ? self::EXIT_SUCCESS : self::EXIT_FAILURE;
    }

    if ($errors !== []) {
      return $this->failure($errors);
    }

    $this->output()->writeln('The plan is valid.');

    return self::EXIT_SUCCESS;
  }

  /**
   * Generate interfaces, traits and bundle classes from the manifests.
   */
  #[CLI\Command(name: 'bundle-class-generator:generate', aliases: ['bcg:generate'])]
  #[CLI\Argument(name: 'modules', description: 'Generate only these layers, comma separated. Every layer of their chains is still validated.')]
  #[CLI\Option(name: 'modified', description: 'For generated code edited by hand: keep, overwrite or fail. Overwrite also deletes edited code the plan no longer produces.')]
  #[CLI\Option(name: 'missing', description: 'For generated code deleted by hand: restore or keep-deleted.')]
  #[CLI\Option(name: 'obsolete', description: 'For unedited generated code the plan no longer produces: delete or keep.')]
  #[CLI\Option(name: 'dry-run', description: 'Render and merge, but write nothing.')]
  #[CLI\Option(name: 'diff', description: 'With --dry-run or --check, print a unified diff of each changed file.')]
  #[CLI\Option(name: 'check', description: 'Write nothing, and exit with code 2 when a file or manifest would change.')]
  #[CLI\Option(name: 'destination', description: "Write into this directory, 1 subdirectory per module, instead of the modules' paths. The plans still come from the modules' manifests, but their records are neither read nor updated.")]
  #[CLI\Option(name: 'templates', description: "Look up templates in this directory first, then fall back to the module's own templates.")]
  #[CLI\Option(name: 'no-tests', description: 'Skip the generated accessor test.')]
  #[CLI\Usage(name: 'drush bcg:generate', description: 'Generate every layer, upstream first, keeping edits to generated code.')]
  #[CLI\Usage(name: 'drush bcg:generate yoursite_entity', description: 'Generate 1 layer only.')]
  #[CLI\Usage(name: 'drush bcg:generate --dry-run --diff', description: 'Show what would change without writing.')]
  #[CLI\Usage(name: 'drush bcg:generate --modified=fail', description: 'Stop when generated code was edited by hand.')]
  #[CLI\Usage(name: 'drush bcg:generate --modified=overwrite', description: 'Replace edited generated code with the new render, and delete edited code the plan no longer produces.')]
  public function generate(
    string $modules = '',
    array $options = [
      'modified' => MergePolicy::KEEP,
      'missing' => MergePolicy::RESTORE,
      'obsolete' => MergePolicy::DELETE,
      'dry-run' => FALSE,
      'diff' => FALSE,
      'check' => FALSE,
      'destination' => NULL,
      'templates' => NULL,
      'no-tests' => FALSE,
    ],
  ): int {
    try {
      $policy = new MergePolicy((string) $options['modified'], (string) $options['missing'], (string) $options['obsolete']);
      $results = $this->planRunner->compare($this->list($modules), $options['destination'], $options['templates'], !$options['no-tests'], $policy);
    }
    catch (PlanException | \InvalidArgumentException | IOException $exception) {
      return $this->failure($exception instanceof PlanException ? $exception->errors : [$exception->getMessage()]);
    }

    $this->warnUntrusted();
    $failures = [];

    foreach ($results as $result) {
      foreach ($result->failures as $failure) {
        $failures[] = sprintf('%s/%s: %s.', $result->module, $result->path, $failure);
      }
    }

    if ($failures !== []) {
      $failures[] = 'The files above could not be merged, so nothing was written. Run "drush bcg:status" to see the state of each file and member.';

      return $this->failure($failures);
    }

    $changes = array_values(array_filter($results, static fn(FileResult $result): bool => $result->isChange()));
    $preview = $options['dry-run'] || $options['check'];

    foreach ($results as $result) {
      if (!$result->isChange() && $result->members === []) {
        continue;
      }

      $this->print(sprintf("%s %s/%s\n", $result->isChange() ? $result->status : 'kept', $result->module, $result->path));

      foreach ($result->members as $key => $state) {
        if (!in_array($state, [MemberState::STALE, MemberState::NEW], TRUE)) {
          $this->print(sprintf("  %s %s\n", $state, $key));
        }
      }

      if ($options['diff'] && $preview && $result->isChange()) {
        $this->print($this->planRunner->generator()->diff($result));
      }
    }

    if ($options['check']) {
      $this->output()->writeln($changes === [] ? sprintf('All %d files are current.', count($results)) : sprintf('%d of %d files are out of date. Regenerate them.', count($changes), count($results)));

      return $changes === [] ? self::EXIT_SUCCESS : self::EXIT_OUTDATED;
    }

    if (!$options['dry-run']) {
      try {
        $this->planRunner->generator()->apply($changes);
      }
      catch (IOException $exception) {
        return $this->failure([$exception->getMessage()]);
      }
    }

    $this->output()->writeln(sprintf('%s %d of %d files.', $options['dry-run'] ? 'Would change' : 'Changed', count($changes), count($results)));

    return self::EXIT_SUCCESS;
  }

  /**
   * List the generated files and members that differ from the new render.
   */
  #[CLI\Command(name: 'bundle-class-generator:status', aliases: ['bcg:status'])]
  #[CLI\Argument(name: 'modules', description: 'Limit to these layers, comma separated.')]
  #[CLI\Option(name: 'all', description: 'List current files too.')]
  #[CLI\FieldLabels(labels: [
    'module' => 'Module',
    'path' => 'Path',
    'state' => 'File',
    'member' => 'Member',
    'member_state' => 'State',
  ])]
  #[CLI\Usage(name: 'drush bcg:status', description: 'Every edited, custom, missing, stale or obsolete file and member.')]
  #[CLI\Usage(name: 'drush bcg:status yoursite_entity --format=json', description: 'The site layer only, for tools and AI skills.')]
  public function status(string $modules = '', array $options = ['all' => FALSE, 'format' => 'table']): LiteralRows|int {
    try {
      $results = $this->planRunner->compare($this->list($modules));
    }
    catch (PlanException | \InvalidArgumentException | IOException $exception) {
      // Standard output holds only the formatted rows.
      return $this->failure($exception instanceof PlanException ? $exception->errors : [$exception->getMessage()], $this->errorOutput());
    }

    $this->warnUntrusted();
    $rows = [];

    foreach ($results as $result) {
      $base = ['module' => $result->module, 'path' => $result->path, 'state' => $result->state];

      if ($result->path === Manifest::FILENAME || ($result->state === MemberState::CURRENT && !$options['all'])) {
        continue;
      }

      foreach ($result->members ?: ['' => ''] as $key => $state) {
        $rows[] = $base + ['member' => (string) $key, 'member_state' => $state];
      }
    }

    return $this->rows($rows);
  }

  /**
   * List the hierarchy schemes available to plans.
   */
  #[CLI\Command(name: 'bundle-class-generator:schemes', aliases: ['bcg:schemes'])]
  #[CLI\Usage(name: 'drush bcg:schemes', description: 'List the schemes.')]
  public function schemes(): int {
    foreach ($this->planRunner->schemes() as $id => $scheme) {
      $this->output()->writeln(sprintf('%s  %s', $id, $scheme->description()));
    }

    return self::EXIT_SUCCESS;
  }

  /**
   * Report which module covers each field on each bundle.
   */
  #[CLI\Command(name: 'bundle-class-generator:coverage', aliases: ['bcg:coverage'])]
  #[CLI\Option(name: 'source', description: 'Fields to check against: site or dir.')]
  #[CLI\Option(name: 'dir', description: 'Config directory to read. Required with --source=dir.')]
  #[CLI\Option(name: 'module', description: 'Limit the per-module section to these modules, comma separated. The combined section always covers every module.')]
  #[CLI\Option(name: 'entity-type', description: 'Limit to these entity types, comma separated.')]
  #[CLI\Option(name: 'bundle', description: 'Limit to these bundles, comma separated.')]
  #[CLI\Option(name: 'exclude', description: 'Fields that need no accessor, comma separated. Accepts wildcards. Adds to the exclusions in the manifests.')]
  #[CLI\Option(name: 'show', description: 'Rows to show: all, covered, uncovered, excluded or stale. The per-module section lists covered fields, so only all and covered print it.')]
  #[CLI\Option(name: 'check', description: 'Exit non-zero on any uncovered field, or on a stale accessor in a module listed in --site-modules.')]
  #[CLI\Option(name: 'site-modules', description: 'Modules whose stale accessors are errors rather than warnings, comma separated.')]
  #[CLI\Option(name: 'format', description: 'Output format: table, json or markdown.')]
  #[CLI\Usage(name: 'drush bcg:coverage', description: 'Per-module coverage, then combined coverage per bundle.')]
  #[CLI\Usage(name: 'drush bcg:coverage --check --site-modules=yoursite_entity', description: 'Fail on uncovered fields or stale accessors in the site layer.')]
  #[CLI\Usage(name: 'drush bcg:coverage --show=uncovered', description: 'Only the fields without an accessor.')]
  public function coverage(
    array $options = [
      'source' => 'site',
      'dir' => NULL,
      'module' => NULL,
      'entity-type' => NULL,
      'bundle' => NULL,
      'exclude' => NULL,
      'show' => 'all',
      'check' => FALSE,
      'site-modules' => NULL,
      'format' => 'table',
    ],
  ): int {
    $show = (string) $options['show'];
    $errors = array_values(array_filter([
      $this->invalidOption('source', $options['source'], [Layer::SOURCE_SITE, Layer::SOURCE_DIR]),
      $this->missingDirectory($options['source'], $options['dir']),
      $this->invalidOption('show', $show, CoverageReport::SHOW),
      $this->invalidOption('format', $options['format'], ['table', 'json', 'markdown']),
    ]));

    if ($errors !== []) {
      return $this->failure($errors);
    }

    $entity_types = $this->entityTypes($options['entity-type']);
    $source = $options['source'] === Layer::SOURCE_DIR ? $this->registryFactory->directorySource((string) $options['dir']) : $this->registryFactory->siteSource();

    try {
      $report = $this->coverageReport->build($source->read($entity_types), $this->list($options['bundle']), $this->list($options['exclude']), $this->list($options['site-modules']));
    }
    catch (EntityTypeException | \RuntimeException $exception) {
      return $this->failure($exception instanceof PlanException ? $exception->errors : [$exception->getMessage()]);
    }

    $this->print($this->coverageReport->render($report, (string) $options['format'], $this->list($options['module']), $show));

    return $options['check'] && $report->failures() !== [] ? self::EXIT_FAILURE : self::EXIT_SUCCESS;
  }

  /**
   * Draw the bundle class, interface and trait hierarchy.
   */
  #[CLI\Command(name: 'bundle-class-generator:diagram', aliases: ['bcg:diagram'])]
  #[CLI\Option(name: 'format', description: 'ascii or mermaid.')]
  #[CLI\Option(name: 'entity-type', description: 'Limit to these entity types, comma separated.')]
  #[CLI\Option(name: 'bundle', description: 'Limit to these bundles, comma separated.')]
  #[CLI\Option(name: 'module', description: 'Limit to classes, interfaces and traits these modules declare, comma separated.')]
  #[CLI\Option(name: 'methods', description: "List each class's methods, grouped by the trait or class that declares them.")]
  #[CLI\Option(name: 'output', description: 'Write the diagram to this file instead of printing it.')]
  #[CLI\Usage(name: 'drush bcg:diagram', description: 'Every bundle class as an ASCII tree.')]
  #[CLI\Usage(name: 'drush bcg:diagram --format=mermaid --entity-type=node --output=docs/bundle-classes.mmd', description: 'A Mermaid class diagram of node classes for the docs.')]
  #[CLI\Usage(name: 'drush bcg:diagram --bundle=project --methods', description: '1 class with its interfaces, traits and every method.')]
  public function diagram(
    array $options = [
      'format' => 'ascii',
      'entity-type' => NULL,
      'bundle' => NULL,
      'module' => NULL,
      'methods' => FALSE,
      'output' => NULL,
    ],
  ): int {
    $error = $this->invalidOption('format', $options['format'], ['ascii', 'mermaid']);

    if ($error !== NULL) {
      return $this->failure([$error]);
    }

    $entity_types = $this->entityTypes($options['entity-type']);

    try {
      $diagram = $this->diagramBuilder->render($entity_types, $this->list($options['bundle']), $this->list($options['module']), (bool) $options['methods'], (string) $options['format']);
    }
    catch (EntityTypeException $exception) {
      return $this->failure([$exception->getMessage()]);
    }

    if ($options['output'] === NULL) {
      $this->print($diagram);

      return self::EXIT_SUCCESS;
    }

    return $this->writeFile((string) $options['output'], $diagram);
  }

  /**
   * Compare existing bundle classes with the generated ones before a cut-over.
   */
  #[CLI\Command(name: 'bundle-class-generator:migration-report', aliases: ['bcg:migration'])]
  #[CLI\Argument(name: 'module', description: 'The module holding the generated classes.')]
  #[CLI\Option(name: 'entity-type', description: 'Limit to these entity types, comma separated.')]
  #[CLI\Option(name: 'bundle', description: 'Limit to these bundles, comma separated.')]
  #[CLI\Option(name: 'format', description: 'Output format: table, json or markdown.')]
  #[CLI\Usage(name: 'drush bcg:migration base_entity', description: 'Every bundle where an existing class still wins over base_entity.')]
  #[CLI\Usage(name: 'drush bcg:migration base_entity --bundle=page --format=markdown', description: 'The cut-over checklist for 1 bundle.')]
  public function migrationReport(
    string $module,
    array $options = [
      'entity-type' => NULL,
      'bundle' => NULL,
      'format' => 'table',
    ],
  ): int {
    $error = $this->invalidOption('format', $options['format'], ['table', 'json', 'markdown']);

    if ($error !== NULL) {
      return $this->failure([$error]);
    }

    try {
      $entries = $this->migrationReport->build($module, $this->list($options['entity-type']), $this->list($options['bundle']));
    }
    catch (PlanException | \InvalidArgumentException | IOException $exception) {
      return $this->failure($exception instanceof PlanException ? $exception->errors : [$exception->getMessage()]);
    }

    $this->print($this->migrationReport->render($entries, (string) $options['format']));

    return self::EXIT_SUCCESS;
  }

  /**
   * Writes a file, creating its directory, and reports the outcome.
   */
  protected function writeFile(string $file, string $content): int {
    if (is_link($file)) {
      return $this->failure([sprintf('%s is a symbolic link, so nothing was written. Name a real file.', $file)]);
    }

    try {
      (new Filesystem())->dumpFile($file, $content);
    }
    catch (IOException $exception) {
      return $this->failure([$exception->getMessage()]);
    }

    $this->output()->writeln(sprintf('Wrote %s.', $file));

    return self::EXIT_SUCCESS;
  }

  /**
   * Warns about manifests whose record no longer matches its checksum.
   */
  protected function warnUntrusted(): void {
    foreach ($this->planRunner->untrusted() as $module) {
      $this->print(sprintf("[warning] The record in %s/%s does not match its checksum, so files were compared with fresh renders.\n", $module, Manifest::FILENAME), $this->errorOutput());
    }
  }

  /**
   * Builds the error for an option value the command does not accept.
   *
   * @param string $name
   *   The option name, without the leading dashes.
   * @param mixed $value
   *   The value the option was given.
   * @param list<string> $accepted
   *   The values the option accepts.
   *
   * @return string|null
   *   The error naming the option, the value and the accepted values, or
   *   NULL when the value is accepted.
   */
  protected function invalidOption(string $name, mixed $value, array $accepted): ?string {
    return is_string($value) && in_array($value, $accepted, TRUE) ? NULL : sprintf('--%s is "%s". Use %s.', $name, $this->printable((string) $value), implode(', ', $accepted));
  }

  /**
   * Builds the error for a directory source without a directory.
   *
   * @param mixed $source
   *   The value of the --source option.
   * @param mixed $directory
   *   The value of the --dir option.
   *
   * @return string|null
   *   The error, or NULL when the source needs no directory or has one.
   */
  protected function missingDirectory(mixed $source, mixed $directory): ?string {
    return $source === Layer::SOURCE_DIR && (string) $directory === '' ? '--source=dir needs --dir. Name the config directory to read.' : NULL;
  }

  /**
   * Prints errors and returns the failure exit code.
   *
   * @param list<string> $errors
   *   The errors.
   * @param \Symfony\Component\Console\Output\OutputInterface|null $output
   *   The output to print to, or NULL for the command's output.
   */
  protected function failure(array $errors, ?OutputInterface $output = NULL): int {
    foreach ($errors as $error) {
      $this->print('[error] ' . $error . "\n", $output);
    }

    return self::EXIT_FAILURE;
  }

  /**
   * Gets the output for errors and warnings.
   */
  protected function errorOutput(): OutputInterface {
    $output = $this->output();

    return $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
  }

  /**
   * Creates a result whose cells can hold values from manifests or config.
   *
   * @param list<array<string, int|string>> $rows
   *   The rows, keyed by field.
   */
  protected function rows(array $rows): LiteralRows {
    $output = $this->output();
    $formatter = new LiteralFormatter($output->isDecorated());

    // A console output shares its formatter with stderr, where log messages
    // still use tags.
    $stderr = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : new NullOutput();
    $stderr_formatter = $stderr->getFormatter();
    $output->setFormatter($formatter);
    $stderr->setFormatter($stderr_formatter);

    return new LiteralRows(array_map(fn(array $row): array => array_map(fn(int|string $cell): int|string => is_string($cell) ? $this->cell($cell) : $cell, $row), $rows), $formatter);
  }

  /**
   * Replaces the characters that would change how a cell or its row is shown.
   */
  protected function cell(string $text): string {
    return (string) preg_replace('/\p{Cc}/u', "\u{FFFD}", $this->printable($text));
  }

  /**
   * Prints text that can hold values from manifests, configuration or code.
   *
   * Raw output keeps text such as '<info>' from being read as a console tag.
   */
  protected function print(string $text, ?OutputInterface $output = NULL): void {
    ($output ?? $this->output())->write($this->printable($text), FALSE, OutputInterface::OUTPUT_RAW);
  }

  /**
   * Replaces characters that change how a terminal shows the text around them.
   *
   * @return string
   *   The text with each control character other than a line break or a tab,
   *   and each bidirectional control, as U+FFFD.
   */
  protected function printable(string $text): string {
    return (string) preg_replace('/\r(?!\n)|[^\P{Cc}\r\n\t]|[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', "\u{FFFD}", mb_scrub($text, 'UTF-8'));
  }

  /**
   * Splits a comma-separated option value.
   *
   * @return list<string>
   *   The trimmed, non-empty items.
   */
  protected function list(mixed $value): array {
    return is_string($value) ? array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn(string $item): bool => $item !== '')) : [];
  }

  /**
   * Gets the entity types an --entity-type option selects.
   *
   * @return list<string>
   *   The listed entity types, or the defaults the site defines.
   */
  protected function entityTypes(mixed $value): array {
    return $this->list($value) ?: array_values(array_filter(self::DEFAULT_ENTITY_TYPES, $this->entityTypeManager->hasDefinition(...)));
  }

}
