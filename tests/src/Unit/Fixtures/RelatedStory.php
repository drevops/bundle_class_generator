<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

use BcgCore\CoreEntity;

/**
 * A bundle class that reads a field of a referenced entity of its own type.
 */
class RelatedStory extends CoreEntity {

  /**
   * Gets the subtitle of the related content.
   */
  public function getRelatedSubtitle(): mixed {
    $related = $this->get('field_fx_related');

    return $related instanceof CoreEntity ? $related->get('field_fx_subtitle') : NULL;
  }

}
