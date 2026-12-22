<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

use BcgCore\CoreEntity;

/**
 * A bundle class that takes its caption from an image.
 */
class ImageCaptionStory extends CoreEntity {

  use ImageCaptionTrait;

}
