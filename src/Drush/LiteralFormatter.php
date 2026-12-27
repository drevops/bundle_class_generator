<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Drush;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Prints the values of a result as text, never as console tags.
 *
 * Formats that render cells, such as a table, style their own headers with
 * tags, so each cell is marked first and the tags around it still apply. Other
 * formats, such as JSON, write the whole result at once, so nothing in their
 * text is read as a tag.
 */
final class LiteralFormatter extends OutputFormatter {

  /**
   * The control characters that stand in for the brackets of a marked cell.
   *
   * Each is 1 byte, so wrapping a cell cannot split it.
   */
  private const array MARKS = ['<' => "\x02", '>' => "\x03"];

  /**
   * Whether the format renders cells.
   */
  protected bool $marked = FALSE;

  /**
   * Marks the angle brackets of a cell, so they are not read as a tag.
   *
   * @param string $cell
   *   The cell text, which holds no control character.
   */
  public function mark(string $cell): string {
    $this->marked = TRUE;

    return strtr($cell, self::MARKS);
  }

  /**
   * {@inheritdoc}
   */
  public function formatAndWrap(?string $message, int $width): string {
    $text = $this->marked ? parent::formatAndWrap($message, $width) : (string) $message;

    return strtr($text, array_flip(self::MARKS));
  }

}
