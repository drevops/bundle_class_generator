<?php

declare(strict_types=1);

namespace Drupal\harbour_legacy;

use Drupal\harbour_legacy\Entity\EventNode;
use Drupal\harbour_legacy\Entity\NewsNode;

/**
 * Builds the teaser text of events and news.
 */
class Teaser {

  /**
   * Builds the teaser of a news item.
   */
  public function news(NewsNode $news): string {
    return $news->getHeadline() . ' - ' . $news->getCaption();
  }

  /**
   * Builds the teaser of an event.
   */
  public function event(EventNode $event): string {
    $text = $event->label() . ' at ' . $event->getVenueName();

    return $event->isFeatured() ? 'Featured: ' . $text : $text;
  }

}
