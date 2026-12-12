<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node;

use BcgCore\CoreEntity;

/**
 * Bundle class for the 'Note' content type.
 */
class Note extends CoreEntity {

  /**
   * The machine name of the bundle the class represents.
   */
  public const ?string BUNDLE = 'note';

  /**
   * Sets the subtitle under another name.
   */
  public function setSummary(?string $value): static {
    $this->set('field_subtitle', $value);

    return $this;
  }

}
