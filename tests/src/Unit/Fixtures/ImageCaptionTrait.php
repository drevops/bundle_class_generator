<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

/**
 * A hand-written trait that declares a method CaptionTrait declares too.
 *
 * @phpstan-ignore trait.unused (Tests read the trait through reflection.)
 */
trait ImageCaptionTrait {

  /**
   * Gets the image caption.
   */
  public function getCaption(): string {
    return 'image caption';
  }

}
