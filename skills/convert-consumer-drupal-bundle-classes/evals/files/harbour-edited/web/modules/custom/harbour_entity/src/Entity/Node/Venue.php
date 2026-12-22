<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

use Drupal\Core\Entity\Attribute\Bundle;

/**
 * Bundle class for the 'Venue' content type.
 */
#[Bundle(
  entityType: 'node',
  bundle: self::BUNDLE,
)]
class Venue extends AbstractNode {

  /**
   * {@inheritdoc}
   */
  public const string BUNDLE = 'venue';

  /**
   * Gets the 'Address' value.
   *
   * @return string|null
   *   The value, or NULL when the field is empty.
   */
  public function getAddress(): ?string {
    return $this->getFieldString('field_address');
  }

  /**
   * Sets the 'Address' value.
   *
   * @param string|null $value
   *   The value, or NULL to empty the field.
   */
  public function setAddress(?string $value): static {
    $this->set('field_address', $value);

    return $this;
  }

  /**
   * Gets the 'Capacity' value.
   *
   * @return int|null
   *   The value, or NULL when the field is empty.
   */
  public function getCapacity(): ?int {
    return $this->getFieldInteger('field_capacity');
  }

  /**
   * Checks whether the venue seats 500 people or more.
   */
  public function isLarge(): bool {
    return ($this->getCapacity() ?? 0) >= 500;
  }

}
