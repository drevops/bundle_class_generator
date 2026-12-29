<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Registry;

use Drupal\Component\Serialization\Exception\InvalidDataTypeException;

/**
 * Reads bundles and fields from exported or shipped configuration files.
 */
final readonly class ConfigDirectoryFieldSource implements FieldSourceInterface {

  public function __construct(
    protected string $directory,
    protected EntityTypeResolverInterface $entityTypeResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function read(array $entity_type_ids): FieldRegistry {
    $names = is_dir($this->directory) ? scandir($this->directory) : FALSE;

    if ($names === FALSE) {
      throw new FieldSourceException(sprintf('Cannot read the config directory %s.', $this->directory));
    }

    // File names hold machine names that reach the terminal, and no machine
    // name holds a control character.
    $names = array_values(array_filter($names, static fn(string $name): bool => preg_match('/\p{C}/u', $name) === 0));
    $entity_types = [];
    $bundles = [];
    $fields = [];

    foreach ($entity_type_ids as $entity_type_id) {
      $entity_type = $this->entityTypeResolver->entityType($entity_type_id);
      $entity_types[] = $entity_type;
      $prefix = $entity_type->bundleConfigPrefix;
      $labels = [];

      foreach ($prefix === '' ? [] : $this->matching($names, $prefix . '.*.yml') as $file) {
        $yaml = $this->yaml($file);
        $bundle = substr(basename($file, '.yml'), strlen($prefix) + 1);
        $labels[$bundle] = (string) ($yaml['label'] ?? $yaml['name'] ?? $bundle);
      }

      // An entity type without bundle config has 1 bundle named after it.
      if ($prefix === '') {
        $labels[$entity_type_id] = $entity_type->label;
      }

      // PHP turns a numeric bundle key into an integer.
      $instances = $this->instances($names, $entity_type_id, array_map(strval(...), array_keys($labels)));

      foreach ($this->matching($names, 'field.storage.' . $entity_type_id . '.*.yml') as $file) {
        $field_name = explode('.', basename($file, '.yml'))[3];

        if (!isset($instances[$field_name])) {
          continue;
        }

        $storage = $this->yaml($file);
        $target_type = isset($storage['settings']['target_type']) ? (string) $storage['settings']['target_type'] : NULL;
        $first = (string) reset($instances[$field_name]);

        $fields[] = new Field(
          $entity_type_id,
          $field_name,
          (string) ($this->yaml($first)['label'] ?? $field_name),
          (string) ($storage['type'] ?? ''),
          (int) ($storage['cardinality'] ?? 1),
          $target_type,
          $target_type === NULL ? NULL : $this->entityTypeResolver->targetInterface($target_type),
          array_map(strval(...), array_keys($instances[$field_name])),
        );
      }

      foreach ($labels as $bundle => $label) {
        $bundle_fields = [];

        foreach ($instances as $field_name => $carriers) {
          if (isset($carriers[$bundle])) {
            $bundle_fields[] = (string) $field_name;
          }
        }

        $bundles[] = new Bundle($entity_type_id, (string) $bundle, $label, $bundle_fields);
      }
    }

    // A field instance without its storage file cannot be read, so it counts
    // as absent from the bundle as well.
    $stored = [];

    foreach ($fields as $field) {
      $stored[$field->key()] = TRUE;
    }

    $bundles = array_map(static fn(Bundle $bundle): Bundle => new Bundle($bundle->entityType, $bundle->name, $bundle->label, array_values(array_filter($bundle->fields, static fn(string $field_name): bool => isset($stored[$bundle->entityType . '.' . $field_name])))), $bundles);

    return new FieldRegistry($entity_types, $bundles, $fields);
  }

  /**
   * Maps each field name to the instance files of the bundles carrying it.
   *
   * @param list<string> $names
   *   The file names in the directory.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param list<string> $bundles
   *   The bundles the directory defines. Instances of other bundles are left
   *   out, so a field's carriers are bundles of the registry.
   *
   * @return array<string, array<string, string>>
   *   Instance file paths, keyed by field name and bundle, both sorted.
   */
  protected function instances(array $names, string $entity_type_id, array $bundles): array {
    $instances = [];

    foreach ($this->matching($names, 'field.field.' . $entity_type_id . '.*.*.yml') as $file) {
      [, , , $bundle, $field_name] = explode('.', basename($file, '.yml'));

      if (in_array($bundle, $bundles, TRUE)) {
        $instances[$field_name][$bundle] = $file;
      }
    }

    ksort($instances);

    foreach ($instances as &$carriers) {
      ksort($carriers);
    }

    return $instances;
  }

  /**
   * Lists the files whose names match a pattern, in name order.
   *
   * Reads the directory listing rather than calling glob(), which cannot list
   * a stream wrapper.
   *
   * @param list<string> $names
   *   The file names in the directory.
   * @param string $pattern
   *   A file name pattern where '*' matches 1 machine name, which holds no
   *   dot.
   *
   * @return list<string>
   *   The file paths.
   */
  protected function matching(array $names, string $pattern): array {
    $regex = '/^' . str_replace('\\*', '[^.]+', preg_quote($pattern, '/')) . '$/D';
    $matches = preg_grep($regex, $names) ?: [];
    sort($matches);

    return array_map(fn(string $name): string => $this->directory . '/' . $name, $matches);
  }

  /**
   * Parses a YAML file.
   *
   * @return array<string, mixed>
   *   The parsed data, or an empty array when the file holds no mapping.
   *
   * @throws \Drupal\bundle_class_generator\Registry\FieldSourceException
   *   When the file is a symbolic link, cannot be read or is not valid YAML.
   */
  protected function yaml(string $file): array {
    if (is_link($file)) {
      throw new FieldSourceException(sprintf('The config file %s is a symbolic link. Replace it with a real file.', $file));
    }

    $contents = file_get_contents($file);

    if ($contents === FALSE) {
      throw new FieldSourceException(sprintf('Cannot read the config file %s.', $file));
    }

    try {
      $data = PlainYaml::decode($contents);
    }
    catch (InvalidDataTypeException $exception) {
      throw new FieldSourceException(sprintf('The config file %s is not valid YAML: %s', $file, $exception->getMessage()), 0, $exception);
    }

    return is_array($data) ? $data : [];
  }

}
