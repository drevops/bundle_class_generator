<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\BlockContent;

use Drupal\Core\Entity\Attribute\Bundle;
use Drupal\link\LinkItemInterface;

/**
 * Bundle class for the 'Promo' block type.
 */
#[Bundle(
  entityType: 'block_content',
  bundle: self::BUNDLE,
)]
class Promo extends AbstractBlockContent implements LocationLabelFieldInterface {

  use LocationLabelFieldTrait;

  /**
   * {@inheritdoc}
   */
  public const string BUNDLE = 'promo';

  /**
   * Gets the 'Link' link.
   *
   * @return \Drupal\link\LinkItemInterface|null
   *   The link item, or NULL when the field is empty.
   */
  public function getLink(): ?LinkItemInterface {
    return $this->getFieldLinks('field_link')[0] ?? NULL;
  }

  /**
   * Sets the 'Link' link.
   *
   * @param string $uri
   *   The link URI.
   * @param string $title
   *   The link text.
   */
  public function setLink(string $uri, string $title = ''): static {
    $this->set('field_link', ['uri' => $uri, 'title' => $title]);

    return $this;
  }

}
