<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

/**
 * A hand-written trait that requires a method the class generates.
 */
trait BodyContractTrait {

  /**
   * Gets the body.
   */
  abstract public function getBody(): ?string;

  /**
   * Gets the body in upper case.
   */
  public function getBodyUpper(): string {
    return strtoupper((string) $this->getBody());
  }

}
