<?php

declare(strict_types=1);

namespace Drupal\harbour_legacy\Entity;

use Drupal\Core\Entity\Attribute\Bundle;
use Drupal\node\Entity\Node;

/**
 * Hand-written bundle class of the news content type.
 */
#[Bundle(
  entityType: 'node',
  bundle: 'news',
)]
class NewsNode extends Node {

  /**
   * Gets the subtitle.
   */
  public function getSubtitle(): string {
    return (string) $this->get('field_subtitle')->value;
  }

  /**
   * Gets the caption of the hero image.
   */
  public function getCaption(): string {
    return (string) $this->get('field_hero_caption')->value;
  }

  /**
   * Gets the title followed by the subtitle, for teasers.
   */
  public function getHeadline(): string {
    $subtitle = $this->getSubtitle();

    return $subtitle === '' ? (string) $this->label() : $this->label() . ': ' . $subtitle;
  }

}
