<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

/**
 * Defines the topics fields of content items.
 */
interface TopicsFieldInterface {

  /**
   * Gets the entities 'Topics' references.
   *
   * @return \Drupal\taxonomy\TermInterface[]
   *   The entities, keyed by field delta.
   */
  public function getTopics(): array;

  /**
   * Sets the entities 'Topics' references.
   *
   * @param \Drupal\taxonomy\TermInterface[] $values
   *   The entities.
   */
  public function setTopics(array $values): static;

}
