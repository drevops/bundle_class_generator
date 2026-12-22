<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

use Drupal\Core\Entity\Attribute\Bundle;

/**
 * Bundle class for the 'News' content type.
 */
#[Bundle(
  entityType: 'node',
  bundle: self::BUNDLE,
)]
class News extends AbstractNode implements FeaturedFieldInterface, HeroFieldInterface, LocationFieldInterface, SubtitleFieldInterface, TopicsFieldInterface {

  use FeaturedFieldTrait;
  use HeroFieldTrait;
  use LocationFieldTrait;
  use SubtitleFieldTrait;
  use TopicsFieldTrait;

  /**
   * {@inheritdoc}
   */
  public const string BUNDLE = 'news';

}
