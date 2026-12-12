<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node;

use BcgCore\CoreEntity;

/**
 * Bundle class for the 'Article' content type.
 */
class Article extends CoreEntity {

  /**
   * The machine name of the bundle the class represents.
   */
  public const ?string BUNDLE = 'article';

  /**
   * Sets the subtitle.
   */
  public function setSubtitle(?string $value): static {
    $this->set('field_subtitle', $value);

    return $this;
  }

}
