<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\BlockContent;

use Drupal\Core\Entity\Attribute\Bundle;

/**
 * Bundle class for the 'Contact card' block type.
 */
#[Bundle(
  entityType: 'block_content',
  bundle: self::BUNDLE,
)]
class ContactCard extends AbstractBlockContent implements LocationLabelFieldInterface {

  use LocationLabelFieldTrait;

  /**
   * {@inheritdoc}
   */
  public const string BUNDLE = 'contact_card';

}
