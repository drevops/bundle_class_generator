<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node;

use BcgCore\CoreEntity;

/**
 * Bundle class for the 'Event' content type.
 */
class Event extends CoreEntity {

  /**
   * The machine name of the bundle the class represents.
   */
  public const ?string BUNDLE = 'event';

  /**
   * Gets the IDs of the topics.
   *
   * @return array<int, mixed>
   *   The target IDs.
   */
  public function getTopicIds(): array {
    return array_column((array) $this->get('field_topics'), 'target_id');
  }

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
