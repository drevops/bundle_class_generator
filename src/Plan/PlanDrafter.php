<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Plan;

use Drupal\bundle_class_generator\Accessor\AccessorKinds;
use Drupal\bundle_class_generator\Registry\Field;
use Drupal\bundle_class_generator\Registry\FieldRegistry;

/**
 * Drafts the plan of 1 layer from the fields of its source.
 *
 * Each group of fields that sit on exactly the same 2 or more bundles of an
 * entity type becomes a concept, and every other field a plain method. A
 * name that would clash gets a suffix. Resolving the draft can still report
 * errors, such as a bundle name that is not a machine name.
 */
final readonly class PlanDrafter {

  /**
   * Drafts the layer of 1 module.
   *
   * @param string $module
   *   The module.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of the layer's source.
   * @param array<string, mixed> $settings
   *   The 'entity_types' to draft, in order, the 'source_dir' to read and the
   *   'exclude' patterns.
   * @param list<string> $owned
   *   Keys of the fields lower layers own, such as 'node.field_title'.
   * @param list<string> $lower_concepts
   *   The concept names lower layers declare.
   * @param array<string, list<string>> $lower_methods
   *   The method name bases lower layers generate, keyed by entity type ID.
   *
   * @return array<string, mixed>
   *   The layer in its plan array form.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When no entity type carries a field to draft.
   */
  public function layer(string $module, FieldRegistry $registry, array $settings, array $owned = [], array $lower_concepts = [], array $lower_methods = []): array {
    $exclude = $this->strings($settings['exclude'] ?? []);
    $entity_type_ids = $this->strings($settings['entity_types'] ?? []);
    [$fields, $unsupported] = $this->fields($registry, $entity_type_ids, $exclude, $owned);

    if ($fields === []) {
      throw new PlanException([sprintf('The source carries no field to draft for entity types %s. Pass other entity types with --entity-types.', implode(', ', $entity_type_ids))]);
    }

    $prefixes = array_map(fn(array $list): array => $this->fieldPrefixes(array_map(static fn(Field $field): string => $field->name, $list)), $fields);
    $bundle_names = [];

    foreach (array_keys($fields) as $entity_type_id) {
      foreach ($registry->bundles($entity_type_id) as $bundle) {
        $bundle_names[] = $bundle->name;
      }
    }

    $bundle_prefix = count($bundle_names) > 1 ? $this->commonPrefix($bundle_names) : '';
    $naming = new Layer($module, 'Drupal\\' . $module . '\\Entity', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, $prefixes, $bundle_prefix === '' ? [] : [$bundle_prefix]);
    $used = array_map(static fn(array $methods): array => array_fill_keys(array_map(strtolower(...), $methods), TRUE), $lower_methods);
    [$concepts, $used] = $this->concepts($registry, $fields, $naming, $used, $lower_concepts);
    $method_names = $this->methodNames($registry, $fields, $naming, $used);
    $source_dir = is_string($settings['source_dir'] ?? NULL) && $settings['source_dir'] !== '' ? $settings['source_dir'] : NULL;

    return [
      'module' => $module,
      'source' => $source_dir === NULL ? Layer::SOURCE_SITE : Layer::SOURCE_DIR,
      'source_dir' => $source_dir,
      'entity_types' => array_map(static fn(array $list): array => ['prefixes' => $list], $prefixes),
      'bundle_prefixes' => $naming->bundlePrefixes,
      'concepts' => $concepts,
      'method_names' => $method_names,
      'bundles' => $this->classNames($registry, array_keys($fields), $naming, $concepts),
      'exclude' => [...$exclude, ...array_values(array_diff($unsupported, $exclude))],
    ];
  }

  /**
   * Lists the fields to draft, by entity type, and those no accessor reads.
   *
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of the source.
   * @param list<string> $entity_type_ids
   *   The entity types to draft.
   * @param list<string> $exclude
   *   The exclusion patterns.
   * @param list<string> $owned
   *   Keys of the fields lower layers own.
   *
   * @return array{array<string, list<\Drupal\bundle_class_generator\Registry\Field>>, list<string>}
   *   The fields keyed by entity type ID, with entity types that carry none
   *   left out, and the sorted names of fields to exclude.
   */
  protected function fields(FieldRegistry $registry, array $entity_type_ids, array $exclude, array $owned): array {
    $filter = new Layer('x', 'x', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, [], exclude: $exclude);
    $fields = [];
    $unsupported = [];

    foreach ($entity_type_ids as $entity_type_id) {
      foreach ($registry->fields($entity_type_id) as $field) {
        if ($filter->excludes($field->name) || in_array($field->key(), $owned, TRUE)) {
          continue;
        }

        // An exclusion treats '*' and '?' as wildcards, so a name holding
        // them stays out and resolution reports it instead.
        if (!$this->isSupported($field)) {
          if (strpbrk($field->name, '*?') === FALSE) {
            $unsupported[$field->name] = $field->name;
          }

          continue;
        }

        $fields[$entity_type_id][] = $field;
      }
    }

    // An exclusion applies to the name on every entity type, so a name that
    // a supported field still uses stays out of it.
    foreach ($fields as $list) {
      foreach ($list as $field) {
        unset($unsupported[$field->name]);
      }
    }

    sort($unsupported);

    return [$fields, $unsupported];
  }

  /**
   * Checks whether a field has a machine name and an accessor reads it.
   *
   * Method names are built from the field name, so a name outside
   * [a-z0-9_] could never become a valid concept method.
   */
  protected function isSupported(Field $field): bool {
    if (preg_match('/^[a-z0-9_]+$/D', $field->name) !== 1) {
      return FALSE;
    }

    try {
      AccessorKinds::kind($field);
    }
    catch (\DomainException) {
      return FALSE;
    }

    return TRUE;
  }

  /**
   * Picks the field prefixes of 1 entity type.
   *
   * @param list<string> $names
   *   The field names.
   *
   * @return list<string>
   *   The prefixes.
   */
  protected function fieldPrefixes(array $names): array {
    if (count($names) === 1) {
      return str_starts_with($names[0], 'field_') && strlen($names[0]) > strlen('field_') ? ['field_'] : [];
    }

    $prefix = $this->commonPrefix($names);

    return $prefix === '' ? [] : [$prefix];
  }

  /**
   * Finds the longest prefix ending in '_' that every name extends.
   *
   * @param list<string> $names
   *   The names, at least 2.
   */
  protected function commonPrefix(array $names): string {
    $prefix = $names[0];

    foreach ($names as $name) {
      while (!str_starts_with($name, $prefix)) {
        $prefix = substr($prefix, 0, -1);
      }
    }

    $position = strrpos($prefix, '_');
    $prefix = $position === FALSE ? '' : substr($prefix, 0, $position + 1);

    foreach ($names as $name) {
      if (strlen($name) === strlen($prefix)) {
        return '';
      }
    }

    return $prefix;
  }

  /**
   * Drafts a concept for each group of fields on the same 2 or more bundles.
   *
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of the source.
   * @param array<string, list<\Drupal\bundle_class_generator\Registry\Field>> $fields
   *   The fields to draft, keyed by entity type ID.
   * @param \Drupal\bundle_class_generator\Plan\Layer $naming
   *   The layer that derives method names.
   * @param array<string, array<string, true>> $used
   *   Lowercase method names already taken, keyed by entity type ID.
   * @param list<string> $lower_concepts
   *   The concept names lower layers declare.
   *
   * @return array{array<string, array<string, mixed>>, array<string, array<string, true>>}
   *   The concepts in their plan array form keyed by name, and the method
   *   names taken after them.
   */
  protected function concepts(FieldRegistry $registry, array $fields, Layer $naming, array $used, array $lower_concepts): array {
    $concepts = [];
    $taken = array_map(strtolower(...), $lower_concepts);

    foreach ($fields as $entity_type_id => $list) {
      $groups = [];

      foreach ($list as $field) {
        if (count($field->bundles) > 1) {
          $groups[implode(',', $field->bundles)][] = $field;
        }
      }

      foreach ($groups as $group) {
        $methods = [];

        foreach ($group as $field) {
          $method = $this->freeMethod(Naming::methodName($naming, $entity_type_id, $field->name), [$entity_type_id], $used, $registry);
          $used[$entity_type_id][strtolower($method)] = TRUE;
          $methods[$method] = [$entity_type_id => $field->name];
        }

        $name = $this->conceptName(array_key_first($methods), $entity_type_id, $taken);
        $taken[] = strtolower($name);
        $concepts[$name] = ['scope' => $entity_type_id, 'methods' => $methods];
      }
    }

    ksort($concepts);

    return [$concepts, $used];
  }

  /**
   * Names the methods of plain fields whose derived name is taken.
   *
   * A method name applies to the field on every entity type, so the name
   * must be free on each entity type that carries the field on 1 bundle.
   *
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of the source.
   * @param array<string, list<\Drupal\bundle_class_generator\Registry\Field>> $fields
   *   The fields to draft, keyed by entity type ID.
   * @param \Drupal\bundle_class_generator\Plan\Layer $naming
   *   The layer that derives method names.
   * @param array<string, array<string, true>> $used
   *   Lowercase method names already taken, keyed by entity type ID.
   *
   * @return array<string, string>
   *   The method name bases that differ from the derived ones, keyed by field
   *   name.
   */
  protected function methodNames(FieldRegistry $registry, array $fields, Layer $naming, array $used): array {
    $plain = [];

    foreach ($fields as $entity_type_id => $list) {
      foreach ($list as $field) {
        if (count($field->bundles) === 1) {
          $plain[$field->name][] = $entity_type_id;
        }
      }
    }

    ksort($plain);
    $method_names = [];

    foreach ($plain as $field_name => $entity_type_ids) {
      $derived = array_combine($entity_type_ids, array_map(static fn(string $entity_type_id): string => Naming::methodName($naming, $entity_type_id, $field_name), $entity_type_ids));
      $clashes = array_filter($derived, fn(string $method, string $entity_type_id): bool => !$this->isFreeMethod($method, [$entity_type_id], $used, $registry), ARRAY_FILTER_USE_BOTH);

      if ($clashes !== []) {
        $method = $this->freeMethod(reset($derived), $entity_type_ids, $used, $registry);
        $method_names[$field_name] = $method;
        $derived = array_fill_keys($entity_type_ids, $method);
      }

      foreach ($derived as $entity_type_id => $method) {
        $used[$entity_type_id][strtolower($method)] = TRUE;
      }
    }

    return $method_names;
  }

  /**
   * Finds the first free method name based on a derived one.
   *
   * @param string $derived
   *   The derived method name base.
   * @param list<string> $entity_type_ids
   *   The entity types the name must be free on.
   * @param array<string, array<string, true>> $used
   *   Lowercase method names already taken, keyed by entity type ID.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of the source.
   */
  protected function freeMethod(string $derived, array $entity_type_ids, array $used, FieldRegistry $registry): string {
    $stem = preg_match('/^[A-Z]/', $derived) === 1 ? $derived . 'Field' : 'Field' . $derived;
    $candidate = $derived;

    for ($index = 1; !$this->isFreeMethod($candidate, $entity_type_ids, $used, $registry); $index++) {
      $candidate = $index === 1 ? $stem : $stem . $index;
    }

    return $candidate;
  }

  /**
   * Checks whether a method name is valid and free on some entity types.
   *
   * A name is taken when another accessor uses it, case-insensitively, or
   * when the core class of the entity type or the generated FieldTrait
   * declares its getter or setter.
   *
   * @param string $method
   *   The method name base.
   * @param list<string> $entity_type_ids
   *   The entity types.
   * @param array<string, array<string, true>> $used
   *   Lowercase method names already taken, keyed by entity type ID.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of the source.
   */
  protected function isFreeMethod(string $method, array $entity_type_ids, array $used, FieldRegistry $registry): bool {
    if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $method) !== 1) {
      return FALSE;
    }

    if (Naming::isFieldTraitMethod('get' . $method) || Naming::isFieldTraitMethod('set' . $method)) {
      return FALSE;
    }

    foreach ($entity_type_ids as $entity_type_id) {
      $core = $registry->entityType($entity_type_id)->coreClass;

      if (isset($used[$entity_type_id][strtolower($method)]) || method_exists($core, 'get' . $method) || method_exists($core, 'set' . $method)) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Finds the first free concept name based on a method name.
   *
   * @param string $method
   *   The first method name of the concept.
   * @param string $entity_type_id
   *   The entity type of the concept.
   * @param list<string> $taken
   *   Lowercase concept names already taken.
   */
  protected function conceptName(string $method, string $entity_type_id, array $taken): string {
    $stem = $method . Naming::camel($entity_type_id);
    $candidate = $method;

    for ($index = 1; in_array(strtolower($candidate), $taken, TRUE); $index++) {
      $candidate = $index === 1 ? $stem : $stem . $index;
    }

    return $candidate;
  }

  /**
   * Names the bundle classes whose derived name PHP or the layer refuses.
   *
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of the source.
   * @param list<string> $entity_type_ids
   *   The entity types to draft.
   * @param \Drupal\bundle_class_generator\Plan\Layer $naming
   *   The layer that derives class names.
   * @param array<string, array<string, mixed>> $concepts
   *   The drafted concepts in their plan array form, keyed by name.
   *
   * @return array<string, array{class: string}>
   *   The class names that differ from the derived ones, keyed by bundle key.
   */
  protected function classNames(FieldRegistry $registry, array $entity_type_ids, Layer $naming, array $concepts): array {
    $bundles = [];

    foreach ($entity_type_ids as $entity_type_id) {
      $namespace = $registry->entityType($entity_type_id)->namespace;
      $taken = array_map(strtolower(...), ['Abstract' . $namespace, $namespace . 'Interface']);

      // A drafted concept's trait and interface share the namespace.
      foreach ($concepts as $name => $concept) {
        if ($concept['scope'] === $entity_type_id) {
          array_push($taken, strtolower($name . 'FieldTrait'), strtolower($name . 'FieldInterface'));
        }
      }

      foreach ($registry->bundles($entity_type_id) as $bundle) {
        // No suffix makes a class name valid for a bundle name that is not
        // a machine name, and resolving the plan reports that bundle.
        if (!Naming::isNamePart($bundle->name)) {
          continue;
        }

        $derived = Naming::className($naming, $entity_type_id, $bundle->name);
        $stem = preg_match('/^[A-Za-z_]/', $derived) === 1 ? $derived . 'Bundle' : 'Bundle' . $derived;
        $class = $derived;

        for ($index = 1; !Naming::isClassName($class) || in_array(strtolower($class), $taken, TRUE); $index++) {
          $class = $index === 1 ? $stem : $stem . $index;
        }

        $taken[] = strtolower($class);

        if ($class !== $derived) {
          $bundles[$bundle->key()] = ['class' => $class];
        }
      }
    }

    ksort($bundles);

    return $bundles;
  }

  /**
   * Reads a list of strings, treating anything else as empty.
   *
   * @return list<string>
   *   The strings.
   */
  protected function strings(mixed $value): array {
    return is_array($value) ? array_values(array_map(strval(...), array_filter($value, is_scalar(...)))) : [];
  }

}
