<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

/**
 * Accessors the exporter reads, with a helper getter beside the generated ones.
 *
 * @phpstan-ignore trait.unused (Tests read the trait through reflection.)
 */
trait ExportAccessorsTrait {

  /**
   * Gets the subtitle.
   */
  public function getSubtitle(): ?string {
    $value = $this->get('field_subtitle');

    return is_string($value) ? $value : NULL;
  }

  /**
   * Gets the subtitle in upper case.
   */
  public function getSubtitleUpper(): string {
    return strtoupper((string) $this->get('field_subtitle'));
  }

  /**
   * Sets the subtitle.
   */
  public function setSubtitle(?string $value): static {
    $this->set('field_subtitle', $value);

    return $this;
  }

  /**
   * Gets the topics.
   */
  public function getTopics(): array {
    return $this->getFieldReferencedEntities('field_topics');
  }

  /**
   * Gets the topic labels.
   */
  public function getTopicLabels(): array {
    return array_map(static fn(object $topic): string => (string) $topic->label(), $this->getFieldReferencedEntities('field_topics'));
  }

  /**
   * Gets the IDs of the topics.
   */
  public function getTopicIds(): array {
    return $this->getFieldTargetIds('field_topics');
  }

  /**
   * Sets the topics.
   */
  public function setTopics(array $values): static {
    $this->set('field_topics', array_values($values));

    return $this;
  }

}
