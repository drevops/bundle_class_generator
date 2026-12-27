<?php

declare(strict_types=1);

namespace Drupal\bcg_fixture_legacy\Entity\Node;

use BcgCore\CoreEntity;

/**
 * Hand-written bundle class whose getters check access.
 */
class LegacyRestricted extends CoreEntity {

  /**
   * Gets the tags a user can view.
   *
   * @return list<mixed>
   *   The tags.
   */
  public function getTags(): array {
    return $this->access('view') ? array_values((array) $this->get('field_fx_tags')) : [];
  }

  /**
   * Gets the name of the writer a user can view.
   */
  public function getWriter(): ?string {
    $value = $this->access('view') ? $this->get('field_fx_author_name') : NULL;

    return is_string($value) ? $value : NULL;
  }

  /**
   * Checks access to an operation.
   */
  protected function access(string $operation): bool {
    return $this->get('operation') === $operation;
  }

}
