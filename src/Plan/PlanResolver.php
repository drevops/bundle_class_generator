<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Plan;

use Drupal\bundle_class_generator\Accessor\AccessorKinds;
use Drupal\bundle_class_generator\Registry\Bundle;
use Drupal\bundle_class_generator\Registry\Field;
use Drupal\bundle_class_generator\Registry\FieldRegistry;

/**
 * Resolves a plan against the fields of each layer's source.
 *
 * Every disagreement between the plan and the fields is collected and
 * reported with the field, the concept and the fix.
 */
final class PlanResolver {

  /**
   * The problems found so far.
   *
   * @var list<string>
   */
  protected array $errors = [];

  /**
   * Resolves a plan.
   *
   * @param \Drupal\bundle_class_generator\Plan\Plan $plan
   *   The plan.
   * @param array<string, \Drupal\bundle_class_generator\Registry\FieldRegistry> $registries
   *   The fields of each layer's source, keyed by module.
   *
   * @return list<\Drupal\bundle_class_generator\Plan\ResolvedLayer>
   *   The resolved layers, from upstream to site.
   *
   * @throws \Drupal\bundle_class_generator\Plan\PlanException
   *   When the plan and the fields disagree.
   */
  public function resolve(Plan $plan, array $registries): array {
    $this->errors = [];
    $resolved = [];

    foreach ($plan->layers as $layer) {
      $registry = $registries[$layer->module] ?? throw new \InvalidArgumentException(sprintf('No field registry was given for layer %s.', $layer->module));
      $resolved[] = $this->resolveLayer($layer, $registry, $resolved);
    }

    $errors = $this->collectedErrors();

    if ($errors !== []) {
      throw new PlanException($errors);
    }

    return $resolved;
  }

  /**
   * Gets the problems found, each once, in the order they were found.
   *
   * @return list<string>
   *   The problems.
   */
  protected function collectedErrors(): array {
    return array_values(array_unique($this->errors));
  }

  /**
   * Resolves 1 layer on top of the layers below it.
   *
   * @param \Drupal\bundle_class_generator\Plan\Layer $layer
   *   The layer.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of its source.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedLayer> $lower
   *   The resolved layers below it.
   */
  protected function resolveLayer(Layer $layer, FieldRegistry $registry, array $lower): ResolvedLayer {
    foreach (array_keys($layer->entityTypes) as $entity_type_id) {
      if (!isset($registry->entityTypes()[$entity_type_id])) {
        $this->errors[] = sprintf('Layer %s lists entity type %s, which its source does not cover.', $layer->module, $entity_type_id);
      }
    }

    foreach ($layer->manual as $name) {
      if (!isset($layer->concepts[$name])) {
        $this->errors[] = sprintf('Layer %s marks concept %s as manual, but declares no such concept.', $layer->module, $name);
      }
    }

    $concepts = $this->resolveConcepts($layer, $registry, $lower);
    $this->checkUnclaimedFields($layer, $registry, $concepts, $lower);
    $this->checkInheritedShapes($layer, $registry, $lower);
    $available = $concepts;

    foreach ($lower as $below) {
      $available += $below->concepts;
    }

    ksort($available);
    $bundles = [];
    $entity_type_ids = array_keys($layer->entityTypes);
    sort($entity_type_ids);

    foreach ($entity_type_ids as $entity_type_id) {
      foreach ($registry->bundles($entity_type_id) as $bundle) {
        $parent = $this->lowerClass($bundle, $lower);

        if (!$parent instanceof ResolvedBundle) {
          $bundles[] = $this->resolveBundle($layer, $registry, $bundle, $available, NULL);
          continue;
        }

        // An override covers the fields this layer owns, and the lower-owned
        // fields the site added to a bundle whose lower class has no accessor.
        $inherited = $this->coveredFields($parent);
        $fields = array_values(array_filter($bundle->fields, fn(string $field_name): bool => !$layer->excludes($field_name) && ($this->owner($entity_type_id, $field_name, $lower) === NULL || !in_array($field_name, $inherited, TRUE))));

        if ($fields === [] && !isset($layer->traits[$bundle->key()])) {
          continue;
        }

        $unused = array_filter($available, fn(ResolvedConcept $concept): bool => !in_array($concept, $this->usedConcepts($parent), TRUE));
        $bundles[] = $this->resolveBundle($layer, $registry, $bundle, $unused, $parent, $fields);
      }
    }

    $this->checkClassNames($layer, $registry, $bundles, $lower);

    return new ResolvedLayer($layer, $registry, $concepts, $bundles);
  }

  /**
   * Records an error when a bundle class name is invalid or already taken.
   *
   * PHP must be able to declare the name, and the name must differ from:
   * - The other bundle classes the layer generates for the entity type.
   * - The base class and interface of the entity type, when the layer is the
   *   lowest one listing the entity type and so generates them.
   * - The trait of each concept the layer maps to the entity type, and the
   *   interface of each such concept scoped to the entity type.
   *
   * PHP compares class names case-insensitively, so letter case is ignored.
   *
   * @param \Drupal\bundle_class_generator\Plan\Layer $layer
   *   The layer.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of its source.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedBundle> $bundles
   *   The classes the layer generates.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedLayer> $lower
   *   The resolved layers below it.
   */
  protected function checkClassNames(Layer $layer, FieldRegistry $registry, array $bundles, array $lower): void {
    $by_class = [];

    foreach ($bundles as $bundle) {
      $entity_type_id = $bundle->bundle->entityType;
      $is_base_layer = array_filter($lower, static fn(ResolvedLayer $below): bool => isset($below->layer->entityTypes[$entity_type_id])) === [];
      $namespace = $registry->entityType($entity_type_id)->namespace;
      $scaffolds = array_map(strtolower(...), ['Abstract' . $namespace, $namespace . 'Interface']);

      if (!Naming::isClassName($bundle->className)) {
        $this->errors[] = sprintf('%s gets the class %s, which PHP cannot declare. Give the bundle another "class" under "bundles" in layer %s.', $bundle->bundle->key(), $bundle->className, $layer->module);
      }

      if ($is_base_layer && in_array(strtolower($bundle->className), $scaffolds, TRUE)) {
        $this->errors[] = sprintf('%s gets the class %s, which layer %s generates for entity type %s. Give the bundle another "class" under "bundles" in layer %s.', $bundle->bundle->key(), $bundle->className, $layer->module, $entity_type_id, $layer->module);
      }

      foreach (self::conceptClassNames($layer, $entity_type_id) as $concept_name => $names) {
        if (in_array(strtolower($bundle->className), $names, TRUE)) {
          $this->errors[] = sprintf('%s gets the class %s, which concept %s generates for entity type %s. Give the bundle another "class" under "bundles" in layer %s.', $bundle->bundle->key(), $bundle->className, $concept_name, $entity_type_id, $layer->module);
        }
      }

      $by_class[$entity_type_id . '.' . strtolower($bundle->className)][] = $bundle;
    }

    foreach ($by_class as $same) {
      if (count($same) > 1) {
        $this->errors[] = sprintf('%s get the same class %s. Give all but 1 of them another "class" under "bundles" in layer %s.', implode(' and ', array_map(static fn(ResolvedBundle $bundle): string => $bundle->bundle->key(), $same)), $same[0]->className, $layer->module);
      }
    }
  }

  /**
   * Lists the names a layer's concepts generate in an entity type namespace.
   *
   * A concept trait goes into the namespace of each entity type the concept
   * maps, and the interface of a concept scoped to the entity type goes into
   * the same namespace.
   *
   * @param \Drupal\bundle_class_generator\Plan\Layer $layer
   *   The layer.
   * @param string $entity_type_id
   *   The entity type.
   *
   * @return array<string, list<string>>
   *   The lowercase names, keyed by concept name.
   */
  protected static function conceptClassNames(Layer $layer, string $entity_type_id): array {
    $names = [];

    foreach ($layer->concepts as $name => $concept) {
      $entity_type_ids = array_merge(...array_values(array_map(array_keys(...), $concept->methods)) ?: [[]]);

      if (!in_array($entity_type_id, $entity_type_ids, TRUE)) {
        continue;
      }

      $names[$name] = [strtolower($name . 'FieldTrait')];

      if ($concept->scope === $entity_type_id) {
        $names[$name][] = strtolower($name . 'FieldInterface');
      }
    }

    return $names;
  }

  /**
   * Resolves the concepts a layer declares.
   *
   * @param \Drupal\bundle_class_generator\Plan\Layer $layer
   *   The layer.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of its source.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedLayer> $lower
   *   The resolved layers below it.
   *
   * @return array<string, \Drupal\bundle_class_generator\Plan\ResolvedConcept>
   *   The resolved concepts, keyed by name.
   */
  protected function resolveConcepts(Layer $layer, FieldRegistry $registry, array $lower): array {
    $concepts = [];

    foreach ($layer->concepts as $name => $concept) {
      foreach ($lower as $below) {
        if (isset($below->concepts[$name])) {
          $this->errors[] = sprintf('Layer %s declares concept %s, which layer %s already declares. Rename one of them.', $layer->module, $name, $below->layer->module);
        }
      }

      if ($concept->scope !== Concept::SHARED && !isset($layer->entityTypes[$concept->scope])) {
        $this->errors[] = sprintf('Concept %s has scope %s. Use "shared" or an entity type of layer %s.', $name, $concept->scope, $layer->module);
      }

      $accessors = [];

      foreach ($concept->methods as $method => $by_type) {
        // The first mapping with a supported kind is what the others are
        // compared with, so an unsupported field is reported only once.
        $first = NULL;
        $first_kind = NULL;
        $id_getters = [];

        foreach ($by_type as $entity_type_id => $field_name) {
          if (!isset($layer->entityTypes[$entity_type_id])) {
            $this->errors[] = sprintf('Concept %s maps %s to %s.%s, but layer %s does not list entity type %s. Add it under "entity_types", or remove the mapping.', $name, $method, $entity_type_id, $field_name, $layer->module, $entity_type_id);
            continue;
          }

          $field = $registry->field($entity_type_id, $field_name);

          if (!$field instanceof Field) {
            $this->errors[] = sprintf("Concept %s names %s.%s, which the source of layer %s does not ship. Remove it from the concept.", $name, $entity_type_id, $field_name, $layer->module);
            continue;
          }

          $owner = $this->owner($entity_type_id, $field_name, $lower);

          if ($owner !== NULL) {
            $this->errors[] = sprintf('Concept %s names %s.%s, which layer %s owns. Declare the concept in that layer.', $name, $entity_type_id, $field_name, $owner);
            continue;
          }

          $this->checkFieldName($field);
          $kind = $this->kind($field);

          if ($kind !== NULL && !$first instanceof Field) {
            $first = $field;
            $first_kind = $kind;
          }
          elseif ($kind !== NULL && ($kind !== $first_kind || $field->targetInterface !== $first->targetInterface)) {
            $this->errors[] = sprintf('Concept %s reads %s with different field types. Split it into a concept per entity type.', $name, $method);
          }

          $this->checkBaseMethod($registry, $field, $method);
          $id_getter = $this->idGetter($layer, $registry, $field, $kind);
          $id_getters[(string) $id_getter] = TRUE;
          $accessors[$entity_type_id][] = new Accessor($field, $method, $kind ?? '', $id_getter);
        }

        // The interface declares the ID getter of the first entity type, so
        // every trait must provide the same one.
        if (count($id_getters) > 1) {
          $this->errors[] = sprintf('Concept %s gives %s an ID getter on some entity types only, or different ones. Give every mapped field the same ID getter.', $name, $method);
        }
      }

      // The interface declares the methods of 1 entity type, so every trait
      // must implement the same set.
      foreach (array_keys($concept->methods) as $method) {
        foreach (array_keys($accessors) as $entity_type_id) {
          if (!isset($concept->methods[$method][$entity_type_id])) {
            $this->errors[] = sprintf('Concept %s maps %s on some entity types but not on %s. Map every method on every entity type, or split the concept.', $name, $method, $entity_type_id);
          }
        }
      }

      $concepts[$name] = new ResolvedConcept($concept, $layer->module, in_array($name, $layer->manual, TRUE), $accessors);
    }

    return $concepts;
  }

  /**
   * Reports fields more than 1 bundle carries that belong to no concept.
   *
   * @param \Drupal\bundle_class_generator\Plan\Layer $layer
   *   The layer.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of its source.
   * @param array<string, \Drupal\bundle_class_generator\Plan\ResolvedConcept> $concepts
   *   The concepts the layer declares.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedLayer> $lower
   *   The resolved layers below it.
   */
  protected function checkUnclaimedFields(Layer $layer, FieldRegistry $registry, array $concepts, array $lower): void {
    $claimed = [];

    foreach ($concepts as $concept) {
      foreach ($concept->accessors as $accessors) {
        foreach ($accessors as $accessor) {
          $claimed[$accessor->field->key()] = TRUE;
        }
      }
    }

    foreach (array_keys($layer->entityTypes) as $entity_type_id) {
      foreach ($registry->fields($entity_type_id) as $field) {
        if (count($field->bundles) > 1 && !isset($claimed[$field->key()]) && !$layer->excludes($field->name) && $this->owner($entity_type_id, $field->name, $lower) === NULL) {
          $this->errors[] = sprintf('%s is on %d bundles but in no concept. Add it to a concept of layer %s.', $field->key(), count($field->bundles), $layer->module);
        }
      }
    }
  }

  /**
   * Reports lower-owned fields whose storage differs between the sources.
   *
   * A lower layer generates its accessors from its own source, so a field
   * whose type, cardinality or target differs in this layer's source would be
   * read through an accessor of the wrong shape. Excluding the field in this
   * layer leaves the inherited accessor in place, so it does not clear the
   * error.
   *
   * @param \Drupal\bundle_class_generator\Plan\Layer $layer
   *   The layer.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of its source.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedLayer> $lower
   *   The resolved layers below it.
   */
  protected function checkInheritedShapes(Layer $layer, FieldRegistry $registry, array $lower): void {
    foreach (array_keys($layer->entityTypes) as $entity_type_id) {
      foreach ($registry->fields($entity_type_id) as $field) {
        foreach ($lower as $below) {
          foreach ($this->lowerReaders($below, $field) as $module => $read) {
            if (!$this->isSameShape($field, $read)) {
              $this->errors[] = sprintf('%s is stored differently in the sources of layers %s and %s, so the inherited accessor has the wrong shape. Align the storage, or exclude the field in layer %s.', $field->key(), $module, $layer->module, $module);
            }
          }
        }
      }
    }
  }

  /**
   * Lists the fields a layer's generated accessors were built from.
   *
   * A hand-written accessor can read a field in any way, so manual concepts
   * are left out.
   *
   * @return array<string, \Drupal\bundle_class_generator\Registry\Field>
   *   The field each accessor was generated from, keyed by the module of the
   *   layer whose class uses the accessor.
   */
  protected function lowerReaders(ResolvedLayer $layer, Field $field): array {
    $readers = [];

    foreach ($layer->bundles as $bundle) {
      if ($bundle->bundle->entityType !== $field->entityType) {
        continue;
      }

      foreach ($bundle->concepts as $concept) {
        foreach ($concept->accessors[$field->entityType] ?? [] as $accessor) {
          if (!$concept->manual && $accessor->field->name === $field->name) {
            $readers[$bundle->module] = $accessor->field;
          }
        }
      }

      foreach ($bundle->plain as $accessor) {
        if ($accessor->field->name === $field->name) {
          $readers[$bundle->module] = $accessor->field;
        }
      }
    }

    return $readers;
  }

  /**
   * Checks whether 2 descriptions of a field need the same accessor.
   */
  protected function isSameShape(Field $field, Field $other): bool {
    return $field->type === $other->type && ($field->cardinality === 1) === ($other->cardinality === 1) && $field->targetInterface === $other->targetInterface;
  }

  /**
   * Resolves the class a layer generates for 1 bundle.
   *
   * @param \Drupal\bundle_class_generator\Plan\Layer $layer
   *   The layer.
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of its source.
   * @param \Drupal\bundle_class_generator\Registry\Bundle $bundle
   *   The bundle.
   * @param array<string, \Drupal\bundle_class_generator\Plan\ResolvedConcept> $concepts
   *   The concepts the class may use, keyed by name.
   * @param \Drupal\bundle_class_generator\Plan\ResolvedBundle|null $parent
   *   The lower layer's class the class overrides, or NULL.
   * @param list<string>|null $fields
   *   The fields the class covers, or NULL for every field of the bundle.
   */
  protected function resolveBundle(Layer $layer, FieldRegistry $registry, Bundle $bundle, array $concepts, ?ResolvedBundle $parent, ?array $fields = NULL): ResolvedBundle {
    if (!Naming::isNamePart($bundle->name)) {
      $this->errors[] = sprintf('%s has a bundle name that is not a machine name, so generated code cannot hold it. Rename the bundle.', $bundle->key());
    }

    $fields = array_values(array_filter($fields ?? $bundle->fields, static fn(string $field_name): bool => !$layer->excludes($field_name)));
    $used = [];
    $covered = [];
    $partial = [];

    foreach ($concepts as $name => $concept) {
      $names = array_map(static fn(Accessor $accessor): string => $accessor->field->name, $concept->accessors[$bundle->entityType] ?? []);
      $carried = array_intersect($names, $fields);

      if ($carried === []) {
        continue;
      }

      if (count($carried) !== count($names)) {
        $partial[$name] = $carried;
        continue;
      }

      $used[] = $concept;
      $covered = array_merge($covered, $names);
    }

    // A field can belong to more than 1 concept, so a partial match is only
    // an error when no fully carried concept covers its fields.
    foreach ($partial as $name => $carried) {
      if (array_diff($carried, $covered) !== []) {
        $this->errors[] = sprintf('%s carries only part of concept %s: %s. Split the concept, or add the missing fields to the bundle.', $bundle->key(), $name, implode(', ', $carried));
      }
    }

    // A lower concept's trait is generated from the lower source.
    foreach ($used as $concept) {
      if ($concept->module === $layer->module || $concept->manual) {
        continue;
      }

      foreach ($concept->accessors[$bundle->entityType] ?? [] as $accessor) {
        $field = $registry->field($bundle->entityType, $accessor->field->name);

        if ($field instanceof Field && !$this->isSameShape($field, $accessor->field)) {
          $this->errors[] = sprintf('%s is stored differently in the sources of layers %s and %s, so the accessor of concept %s has the wrong shape. Align the storage, or exclude the field in layer %s.', $field->key(), $concept->module, $layer->module, $concept->concept->name, $layer->module);
        }
      }
    }

    $plain = [];

    foreach (array_diff($fields, $covered) as $field_name) {
      $field = $registry->field($bundle->entityType, $field_name);

      if (!$field instanceof Field) {
        continue;
      }

      $method = Naming::methodName($layer, $bundle->entityType, $field_name);
      $this->checkFieldName($field);

      if (!Naming::isNamePart($method)) {
        $this->errors[] = sprintf('%s gets the method name %s, which is not valid in PHP. Give the field another name under "method_names" in layer %s.', $field->key(), $method, $layer->module);
      }

      $this->checkBaseMethod($registry, $field, $method);
      $kind = $this->kind($field);
      $plain[] = new Accessor($field, $method, $kind ?? '', $this->idGetter($layer, $registry, $field, $kind));
    }

    $this->checkMethodCollisions($bundle, $used, $plain, $parent);

    $traits = [];

    foreach ($layer->traits[$bundle->key()] ?? [] as $trait) {
      $fqcn = str_contains($trait, '\\') ? ltrim($trait, '\\') : $layer->namespace . '\\' . $registry->entityType($bundle->entityType)->namespace . '\\' . $trait;

      if (!trait_exists($fqcn)) {
        $this->errors[] = sprintf('%s lists the hand-written trait %s, which does not exist. Create it before generating.', $bundle->key(), $fqcn);
      }

      $traits[] = $fqcn;
    }

    $this->checkTraitCollisions($bundle, $used, $plain, $traits);

    return new ResolvedBundle($layer->module, $bundle, Naming::className($layer, $bundle->entityType, $bundle->name), $parent, $used, $plain, $traits);
  }

  /**
   * Finds the class the nearest lower layer generates for a bundle.
   *
   * @param \Drupal\bundle_class_generator\Registry\Bundle $bundle
   *   The bundle.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedLayer> $lower
   *   The resolved layers below.
   */
  protected function lowerClass(Bundle $bundle, array $lower): ?ResolvedBundle {
    foreach (array_reverse($lower) as $below) {
      foreach ($below->bundles as $resolved) {
        if ($resolved->bundle->key() === $bundle->key()) {
          return $resolved;
        }
      }
    }

    return NULL;
  }

  /**
   * Lists the fields a resolved class and its lower classes have accessors for.
   *
   * @return list<string>
   *   The field names.
   */
  protected function coveredFields(ResolvedBundle $bundle): array {
    $fields = array_map(static fn(Accessor $accessor): string => $accessor->field->name, $bundle->plain);

    foreach ($bundle->concepts as $concept) {
      foreach ($concept->accessors[$bundle->bundle->entityType] ?? [] as $accessor) {
        $fields[] = $accessor->field->name;
      }
    }

    return $bundle->parent instanceof ResolvedBundle ? [...$fields, ...$this->coveredFields($bundle->parent)] : $fields;
  }

  /**
   * Lists the concepts a resolved class and its lower classes use.
   *
   * @return list<\Drupal\bundle_class_generator\Plan\ResolvedConcept>
   *   The concepts.
   */
  protected function usedConcepts(ResolvedBundle $bundle): array {
    return $bundle->parent instanceof ResolvedBundle ? [...$bundle->concepts, ...$this->usedConcepts($bundle->parent)] : $bundle->concepts;
  }

  /**
   * Finds the lower layer that owns a field.
   *
   * A field belongs to the lowest layer whose source ships it.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $field_name
   *   The field name.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedLayer> $lower
   *   The resolved layers below.
   *
   * @return string|null
   *   The module of the owning layer, or NULL when no lower layer ships it.
   */
  protected function owner(string $entity_type_id, string $field_name, array $lower): ?string {
    foreach ($lower as $below) {
      if (isset($below->layer->entityTypes[$entity_type_id]) && $below->registry->field($entity_type_id, $field_name) instanceof Field) {
        return $below->layer->module;
      }
    }

    return NULL;
  }

  /**
   * Records an error when a field name is not a machine name.
   */
  protected function checkFieldName(Field $field): void {
    if (!Naming::isNamePart($field->name)) {
      $this->errors[] = sprintf('%s has a field name that is not a machine name, so generated code cannot hold it. Rename the field, or exclude it.', $field->key());
    }
  }

  /**
   * Gets the accessor kind of a field, recording an error when it has none.
   */
  protected function kind(Field $field): ?string {
    try {
      return AccessorKinds::kind($field);
    }
    catch (\DomainException $exception) {
      $this->errors[] = sprintf('%s: %s Exclude the field, or add a kind for it.', $field->key(), $exception->getMessage());

      return NULL;
    }
  }

  /**
   * Gets the target ID getter of a field, recording an error when invalid.
   *
   * Only the 'entities' accessor template renders a target ID getter.
   */
  protected function idGetter(Layer $layer, FieldRegistry $registry, Field $field, ?string $kind): ?string {
    $id_getter = $layer->idGetters[$field->name] ?? NULL;

    if ($id_getter !== NULL && !Naming::isNamePart($id_getter)) {
      $this->errors[] = sprintf('%s has the ID getter %s, which is not valid in PHP. Give it another name in the plan.', $field->key(), $id_getter);
    }

    if ($id_getter !== NULL && $kind !== NULL && $kind !== 'entities') {
      $this->errors[] = sprintf('%s has the ID getter %s, but only multi-value reference fields have one. Remove it from the plan.', $field->key(), $id_getter);
    }

    $core = $registry->entityType($field->entityType)->coreClass;

    if ($id_getter !== NULL && method_exists($core, 'get' . $id_getter)) {
      $this->errors[] = sprintf('%s::get%s() exists. Give the ID getter of %s another name in the plan.', $core, $id_getter, $field->key());
    }

    if ($id_getter !== NULL && Naming::isFieldTraitMethod('get' . $id_getter)) {
      $this->errors[] = sprintf('FieldTrait::get%s() exists. Give the ID getter of %s another name in the plan.', $id_getter, $field->key());
    }

    return $id_getter;
  }

  /**
   * Records an error when 2 accessors of 1 class share a method name.
   *
   * PHP refuses a class whose traits declare the same method, and a plain
   * method would silently replace a trait method or an inherited one that
   * reads another field. PHP compares method names case-insensitively.
   *
   * @param \Drupal\bundle_class_generator\Registry\Bundle $bundle
   *   The bundle.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedConcept> $concepts
   *   The concepts the class uses.
   * @param list<\Drupal\bundle_class_generator\Plan\Accessor> $plain
   *   The plain accessors of the class.
   * @param \Drupal\bundle_class_generator\Plan\ResolvedBundle|null $parent
   *   The lower layer's class the class overrides, or NULL.
   */
  protected function checkMethodCollisions(Bundle $bundle, array $concepts, array $plain, ?ResolvedBundle $parent): void {
    $own = $this->methodSources($bundle->entityType, $concepts, $plain);
    $inherited = [];

    for ($class = $parent; $class instanceof ResolvedBundle; $class = $class->parent) {
      $inherited += $this->methodSources($bundle->entityType, $class->concepts, $class->plain);
    }

    foreach ($own as $key => $sources) {
      $fields = array_unique(array_column($sources, 'field'));

      if (count($sources) > 1) {
        $this->errors[] = sprintf('%s gets get%s() from %s. Give the methods different names in the plan.', $bundle->key(), $sources[0]['method'], implode(' and ', array_column($sources, 'label')));
      }
      elseif (isset($inherited[$key]) && !in_array($inherited[$key][0]['field'], $fields, TRUE)) {
        $this->errors[] = sprintf('%s gets get%s() from %s, which replaces the inherited method that reads %s. Give the method another name in the plan.', $bundle->key(), $sources[0]['method'], $sources[0]['label'], $inherited[$key][0]['field']);
      }
    }
  }

  /**
   * Records an error when a hand-written trait method meets another method.
   *
   * PHP refuses a class whose traits declare the same method, and a method
   * the class declares silently replaces a trait method. Abstract methods
   * are requirements, and a method reached through 2 traits is 1 method.
   *
   * @param \Drupal\bundle_class_generator\Registry\Bundle $bundle
   *   The bundle.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedConcept> $concepts
   *   The concepts the class uses.
   * @param list<\Drupal\bundle_class_generator\Plan\Accessor> $plain
   *   The plain accessors of the class.
   * @param list<string> $traits
   *   The fully qualified hand-written traits of the class.
   */
  protected function checkTraitCollisions(Bundle $bundle, array $concepts, array $plain, array $traits): void {
    $methods = [];

    foreach ($this->methodSources($bundle->entityType, $concepts, $plain) as $sources) {
      foreach ($sources as $source) {
        foreach ($source['verbs'] as $verb) {
          $name = $verb . $source['method'];
          $methods[strtolower($name)] = ['name' => $name, 'labels' => [$source['label']]];
        }
      }
    }

    $seen = [];

    foreach (array_filter($traits, trait_exists(...)) as $trait) {
      $reflection = new \ReflectionClass($trait);

      foreach ($reflection->getMethods() as $method) {
        $id = $this->declaringTrait($reflection, $method) . '::' . strtolower($method->getName());

        if ($method->isAbstract() || isset($seen[$id])) {
          continue;
        }

        $seen[$id] = TRUE;
        $key = strtolower($method->getName());
        $methods[$key] ??= ['name' => $method->getName(), 'labels' => []];
        $methods[$key]['labels'][] = 'trait ' . $trait;
      }
    }

    foreach ($methods as $method) {
      if (count($method['labels']) > 1) {
        $this->errors[] = sprintf('%s gets %s() from %s. Rename the method in a hand-written trait, or give the accessor another name in the plan.', $bundle->key(), $method['name'], implode(' and ', $method['labels']));
      }
    }
  }

  /**
   * Finds the trait that declares a method a trait has.
   *
   * Reflection reports the using trait as the declaring class of a method
   * imported from another trait, so the traits it uses are searched for the
   * same declaration.
   *
   * @param \ReflectionClass<object> $trait
   *   The trait.
   * @param \ReflectionMethod $method
   *   A method of the trait.
   *
   * @return string
   *   The name of the declaring trait.
   */
  protected function declaringTrait(\ReflectionClass $trait, \ReflectionMethod $method): string {
    foreach ($trait->getTraits() as $inner) {
      $inner_method = $inner->hasMethod($method->getName()) ? $inner->getMethod($method->getName()) : NULL;

      if ($inner_method instanceof \ReflectionMethod && $inner_method->getFileName() === $method->getFileName() && $inner_method->getStartLine() === $method->getStartLine()) {
        return $this->declaringTrait($inner, $inner_method);
      }
    }

    return $trait->getName();
  }

  /**
   * Lists the methods accessors generate, keyed by lowercase method name.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedConcept> $concepts
   *   The concepts.
   * @param list<\Drupal\bundle_class_generator\Plan\Accessor> $plain
   *   The plain accessors.
   *
   * @return array<string, list<array{method: string, verbs: list<string>, field: string, label: string}>>
   *   The sources of each method name base, with the verbs it is generated
   *   with.
   */
  protected function methodSources(string $entity_type_id, array $concepts, array $plain): array {
    $accessors = [];

    foreach ($concepts as $concept) {
      foreach ($concept->accessors[$entity_type_id] ?? [] as $accessor) {
        $accessors[] = [$accessor, 'concept ' . $concept->concept->name];
      }
    }

    foreach ($plain as $accessor) {
      $accessors[] = [$accessor, 'field ' . $accessor->field->name];
    }

    $sources = [];

    foreach ($accessors as [$accessor, $label]) {
      $source = [
        'method' => $accessor->method,
        'verbs' => ['get', 'set'],
        'field' => $accessor->field->name,
        'label' => $label,
      ];

      foreach ([$source, ['method' => (string) $accessor->idGetter, 'verbs' => ['get']] + $source] as $candidate) {
        if ($candidate['method'] !== '') {
          $sources[strtolower($candidate['method'])][] = $candidate;
        }
      }
    }

    return $sources;
  }

  /**
   * Records an error when a getter or setter would replace a base method.
   *
   * A bundle class inherits the methods of the core entity class and of the
   * generated FieldTrait.
   */
  protected function checkBaseMethod(FieldRegistry $registry, Field $field, string $method): void {
    $core = $registry->entityType($field->entityType)->coreClass;

    foreach (['get', 'set'] as $verb) {
      if (method_exists($core, $verb . $method)) {
        $this->errors[] = sprintf('%s::%s%s() exists. Give the method another name in the plan.', $core, $verb, $method);
      }

      if (Naming::isFieldTraitMethod($verb . $method)) {
        $this->errors[] = sprintf('FieldTrait::%s%s() exists. Give the method of %s another name in the plan.', $verb, $method, $field->key());
      }
    }
  }

}
