<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Registry;

use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Parser;
use Symfony\Component\Yaml\Yaml;

/**
 * Decodes YAML that holds only scalars, lists and mappings.
 */
final class PlainYaml {

  /**
   * Decodes YAML, refusing every tag that resolves to PHP state.
   *
   * Drupal's own decoder resolves '!php/const' and '!php/enum', so a file
   * could copy a constant of the running process into generated code.
   *
   * @throws \Drupal\Component\Serialization\Exception\InvalidDataTypeException
   *   When the YAML is invalid or holds a tag.
   */
  public static function decode(string $yaml): mixed {
    try {
      return (new Parser())->parse($yaml, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
    }
    catch (ParseException $exception) {
      throw new InvalidDataTypeException($exception->getMessage(), $exception->getCode(), $exception);
    }
  }

}
