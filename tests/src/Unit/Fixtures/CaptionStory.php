<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

use BcgCore\CoreEntity;
use Drupal\bcg_fixture_ids\Entity\Node\RelatedFieldInterface;
use Drupal\bcg_fixture_ids\Entity\Node\RelatedFieldTrait;

/**
 * A bundle class that combines hand-written traits with accessor traits.
 */
class CaptionStory extends CoreEntity implements RelatedFieldInterface {

  use BodyContractTrait;
  use CaptionTrait;
  use ExportAccessorsTrait;
  use HandWrittenTrait;
  use RelatedFieldTrait;

  /**
   * Gets the entities a field references.
   *
   * @return array<int, \BcgCore\CoreEntity>
   *   The referenced entities.
   */
  protected function getFieldReferencedEntities(string $field_name): array {
    return array_filter((array) $this->get($field_name), static fn(mixed $entity): bool => $entity instanceof CoreEntity);
  }

  /**
   * Gets the IDs of the entities a field references.
   *
   * @return list<int>
   *   The entity IDs.
   */
  protected function getFieldTargetIds(string $field_name): array {
    return array_keys($this->getFieldReferencedEntities($field_name));
  }

}
