<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

/**
 * A hand-written trait whose methods share names with generated accessors.
 *
 * @phpstan-ignore trait.unused (Tests read the trait through reflection.)
 */
trait CaptionTrait {

  /**
   * Gets the caption.
   */
  public function getCaption(): string {
    return 'caption';
  }

  /**
   * Gets the body.
   */
  public function getBody(): string {
    return 'body';
  }

}
