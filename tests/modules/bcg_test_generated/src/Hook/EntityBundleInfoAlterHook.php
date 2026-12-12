<?php

declare(strict_types=1);

namespace Drupal\bcg_test_generated\Hook;

use Drupal\bcg_test_generated\Entity\Node\Event;
use Drupal\bcg_test_generated\Entity\Node\Story;
use Drupal\Core\Entity\Attribute\Bundle;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Assigns this module's bundle classes to bundles.
 *
 * A class goes to a bundle that has no class, and replaces a class it extends
 * unless that class carries #[Bundle]. Every other class stays in place.
 *
 * The classes carry no #[Bundle] attribute: core applies attributes before
 * this alter hook, so a class declared with #[Bundle] for the same bundle is
 * already in place and is kept.
 */
final class EntityBundleInfoAlterHook {

  /**
   * The bundle classes of this module, keyed by entity type ID.
   */
  public const array CLASSES = [
    'node' => [
      Event::class,
      Story::class,
    ],
  ];

  /**
   * Implements hook_entity_bundle_info_alter().
   */
  #[Hook('entity_bundle_info_alter')]
  public function alter(array &$bundles): void {
    foreach (self::CLASSES as $entity_type_id => $classes) {
      // Skip before reading BUNDLE, which loads classes extending the entity
      // type's class.
      if (!isset($bundles[$entity_type_id])) {
        continue;
      }

      foreach ($classes as $class) {
        // A site without the bundle gets no class entry for it.
        if (!isset($bundles[$entity_type_id][$class::BUNDLE])) {
          continue;
        }

        $current = $bundles[$entity_type_id][$class::BUNDLE]['class'] ?? NULL;

        if ($current === NULL || $this->overrides($class, $current)) {
          $bundles[$entity_type_id][$class::BUNDLE]['class'] = $class;
        }
      }
    }
  }

  /**
   * Checks whether a class overrides the class a bundle has.
   *
   * A class overrides each class it extends, except a class with #[Bundle].
   *
   * @param class-string $class
   *   The class of this module.
   * @param string $current
   *   The class the bundle has.
   */
  protected function overrides(string $class, string $current): bool {
    if (!class_exists($current) || !is_subclass_of($class, $current)) {
      return FALSE;
    }

    $reflection = new \ReflectionClass($current);

    return $reflection->getAttributes(Bundle::class) === [];
  }

}
