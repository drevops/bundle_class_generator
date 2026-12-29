<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Drush;

use Consolidation\OutputFormatters\Formatters\StringFormatter;
use Consolidation\OutputFormatters\Options\FormatterOptions;
use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Consolidation\OutputFormatters\Transformations\TableTransformation;

/**
 * Holds rows whose cells a LiteralFormatter prints as text.
 */
final class LiteralRows extends RowsOfFields {

  /**
   * Constructs the rows.
   *
   * @param list<array<string, int|string>> $rows
   *   The rows, keyed by field.
   * @param \Drupal\bundle_class_generator\Drush\LiteralFormatter $literalFormatter
   *   The formatter of the output that the rows are printed to.
   */
  public function __construct(
    array $rows,
    protected LiteralFormatter $literalFormatter,
  ) {
    parent::__construct($rows);
    $this->addRendererFunction(static fn(int|string $key, mixed $cell): mixed => is_string($cell) ? $literalFormatter->mark($cell) : $cell);
  }

  /**
   * Converts the rows to a table.
   */
  public function restructure(FormatterOptions $options): TableTransformation {
    $rows = $this->getArrayCopy();

    // The formatter parses tags only after a mark, and the header of a table
    // without rows still has tags.
    if ($rows === []) {
      $this->literalFormatter->mark('');
    }

    // The string format renders no cells, and parses tags in a buffer of its
    // own before the text reaches the output.
    if ($this->getFormatter() instanceof StringFormatter) {
      $rows = array_map(fn(array $row): array => array_map(fn(int|string $cell): int|string => is_string($cell) ? $this->literalFormatter->mark($cell) : $cell, $row), $rows);
    }

    return $this->createTableTransformation($rows, $options);
  }

}
