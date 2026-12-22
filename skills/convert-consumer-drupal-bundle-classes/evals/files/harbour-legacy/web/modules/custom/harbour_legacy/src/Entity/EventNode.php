<?php

declare(strict_types=1);

namespace Drupal\harbour_legacy\Entity;

use Drupal\Core\Entity\Attribute\Bundle;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;

/**
 * Hand-written bundle class of the event content type.
 */
#[Bundle(
  entityType: 'node',
  bundle: 'event',
)]
class EventNode extends Node {

  /**
   * Gets the subtitle.
   */
  public function getSubtitle(): string {
    return (string) $this->get('field_subtitle')->value;
  }

  /**
   * Gets the venue the event takes place at.
   */
  public function getVenue(): ?NodeInterface {
    $venue = $this->get('field_location')->entity;

    return $venue instanceof NodeInterface ? $venue : NULL;
  }

  /**
   * Gets the name of the venue, or an empty string without a venue.
   */
  public function getVenueName(): string {
    return (string) $this->getVenue()?->label();
  }

  /**
   * Checks whether the event is featured.
   */
  public function isFeatured(): bool {
    return (bool) $this->get('field_featured')->value;
  }

}
