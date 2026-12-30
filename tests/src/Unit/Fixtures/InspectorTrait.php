<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

use BcgCore\CoreEntity;
use BcgCore\CoreEntityInterface;
use Drupal\bundle_class_generator\Analysis\ClassInspector;
use Drupal\bundle_class_generator\Manifest\ManifestRepository;
use Drupal\bundle_class_generator\Registry\EntityTypeException;
use Drupal\bundle_class_generator\Registry\EntityTypeInfo;
use Drupal\bundle_class_generator\Registry\EntityTypeResolverInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Builds class inspectors and manifest repositories over the fixture root.
 */
trait InspectorTrait {

  /**
   * Creates a bundle info service that returns fixed bundle definitions.
   *
   * @param array<string, array<string, array<string, mixed>>> $bundle_info
   *   The bundle definitions, keyed by entity type ID and bundle.
   */
  protected function createBundleInfo(array $bundle_info): EntityTypeBundleInfoInterface {
    $service = $this->createMock(EntityTypeBundleInfoInterface::class);
    $service->method('getAllBundleInfo')->willReturn($bundle_info);
    $service->method('getBundleInfo')->willReturnCallback(static fn(string $entity_type_id): array => $bundle_info[$entity_type_id] ?? []);

    return $service;
  }

  /**
   * Creates an inspector that treats the fixture core as core.
   *
   * @param array<string, array<string, array<string, mixed>>> $bundle_info
   *   The bundle definitions, keyed by entity type ID and bundle.
   */
  protected function createInspector(array $bundle_info = []): ClassInspector {
    FixtureRoot::register();

    return new ClassInspector($this->createBundleInfo($bundle_info), FixtureRoot::path(), $this->createKnownTypesResolver(array_keys($bundle_info)));
  }

  /**
   * Creates a resolver that throws for every entity type it does not know.
   *
   * @param list<string> $entity_type_ids
   *   The entity types that exist.
   */
  protected function createKnownTypesResolver(array $entity_type_ids): EntityTypeResolverInterface {
    $resolver = $this->createMock(EntityTypeResolverInterface::class);
    $resolver->method('entityType')->willReturnCallback(static fn(string $entity_type_id): EntityTypeInfo => in_array($entity_type_id, $entity_type_ids, TRUE) ? new EntityTypeInfo($entity_type_id, 'Node', CoreEntity::class, '[TEST] item', '[TEST] type', '', CoreEntityInterface::class) : throw new EntityTypeException(sprintf('Entity type %s does not exist.', $entity_type_id)));

    return $resolver;
  }

  /**
   * Creates a repository over the manifests of the fixture modules.
   *
   * The modules depend on each other in the order FixtureRoot lists them.
   */
  protected function createManifestRepository(): ManifestRepository {
    $extensions = [];
    $previous = [];

    foreach (FixtureRoot::MODULES as $module) {
      $extension = new TestExtension(FixtureRoot::path(), 'module', 'modules/custom/' . $module . '/' . $module . '.info.yml');
      $extension->requires = array_fill_keys($previous, TRUE);
      $extensions[$module] = $extension;
      $previous[] = $module;
    }

    $module_list = $this->createMock(ModuleExtensionList::class);
    $module_list->method('getList')->willReturn($extensions);

    return new ManifestRepository($module_list, FixtureRoot::path(), $this->createMock(TimeInterface::class));
  }

}
