<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node;

use BcgCore\CoreEntity;

/**
 * Bundle class for the 'Report' content type, without an ID getter.
 */
class Report extends CoreEntity {

  /**
   * The machine name of the bundle the class represents.
   */
  public const ?string BUNDLE = 'report';

  /**
   * Sets the topics.
   *
   * @param array<int, mixed> $values
   *   The topics.
   */
  public function setTopics(array $values): static {
    $this->set('field_topics', $values);

    return $this;
  }

}
