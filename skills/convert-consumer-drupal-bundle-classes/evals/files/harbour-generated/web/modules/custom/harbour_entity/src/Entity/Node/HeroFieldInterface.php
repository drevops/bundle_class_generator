<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

use Drupal\file\FileInterface;
use Drupal\image\Plugin\Field\FieldType\ImageItem;

/**
 * Defines the hero fields of content items.
 */
interface HeroFieldInterface {

  /**
   * Gets the 'Hero image' image.
   *
   * @return \Drupal\image\Plugin\Field\FieldType\ImageItem|null
   *   The item carrying the file and its alternative text, or NULL when the
   *   field is empty.
   */
  public function getHeroImage(): ?ImageItem;

  /**
   * Sets the 'Hero image' image.
   *
   * @param \Drupal\file\FileInterface|null $file
   *   The image file, or NULL to empty the field.
   * @param string $alt
   *   The alternative text.
   */
  public function setHeroImage(?FileInterface $file, string $alt = ''): static;

  /**
   * Gets the 'Hero caption' value.
   *
   * @return string|null
   *   The value, or NULL when the field is empty.
   */
  public function getHeroCaption(): ?string;

  /**
   * Sets the 'Hero caption' value.
   *
   * @param string|null $value
   *   The value, or NULL to empty the field.
   */
  public function setHeroCaption(?string $value): static;

}
