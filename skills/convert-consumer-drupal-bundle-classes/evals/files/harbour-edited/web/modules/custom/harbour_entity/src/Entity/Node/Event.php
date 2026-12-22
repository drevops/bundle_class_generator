<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

use Drupal\Core\Entity\Attribute\Bundle;
use Drupal\datetime_range\Plugin\Field\FieldType\DateRangeItem;

/**
 * Bundle class for the 'Event' content type.
 */
#[Bundle(
  entityType: 'node',
  bundle: self::BUNDLE,
)]
class Event extends AbstractNode implements FeaturedFieldInterface, HeroFieldInterface, LocationFieldInterface, SubtitleFieldInterface {

  use FeaturedFieldTrait;
  use HeroFieldTrait;
  use LocationFieldTrait;
  use SubtitleFieldTrait;

  /**
   * {@inheritdoc}
   */
  public const string BUNDLE = 'event';

  /**
   * Gets the 'Dates' date range.
   *
   * @return \Drupal\datetime_range\Plugin\Field\FieldType\DateRangeItem|null
   *   The item carrying the start and end dates, or NULL when the field is
   *   empty.
   */
  public function getEventDates(): ?DateRangeItem {
    $item = $this->getFieldItems('field_event_dates')?->first();

    return $item instanceof DateRangeItem && !$item->isEmpty() ? $item : NULL;
  }

  /**
   * Sets the 'Dates' date range.
   *
   * @param string|null $start
   *   The start in the storage format of the field, or NULL to empty the field.
   * @param string|null $end
   *   The end in the storage format of the field, required with a start.
   *
   * @throws \InvalidArgumentException
   *   When a start is given without an end.
   */
  public function setEventDates(?string $start, ?string $end = NULL): static {
    if ($start !== NULL && $end === NULL) {
      throw new \InvalidArgumentException('A date range needs an end.');
    }

    $this->set('field_event_dates', $start === NULL ? NULL : ['value' => $start, 'end_value' => $end]);

    return $this;
  }

  /**
   * Gets the 'Event type' value.
   *
   * @return string
   *   The value, or 'talk' when the field is empty.
   */
  public function getEventType(): string {
    return $this->getFieldString('field_type') ?? 'talk';
  }

  /**
   * Sets the 'Event type' value.
   *
   * @param string|null $value
   *   The value, or NULL to empty the field.
   */
  public function setEventType(?string $value): static {
    $this->set('field_type', $value);

    return $this;
  }

}
