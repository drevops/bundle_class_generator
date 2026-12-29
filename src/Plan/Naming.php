<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Plan;

/**
 * Derives method and class names from field and bundle names.
 */
final class Naming {

  /**
   * A regex fragment matching a PHP name, as the PHP manual defines it.
   */
  private const string NAME = '[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*';

  /**
   * The lowercase words PHP does not accept as a class name.
   */
  private const array RESERVED = [
    'abstract', 'and', 'array', 'as', 'bool', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const', 'continue', 'declare', 'default', 'die',
    'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor', 'endforeach', 'endif', 'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends',
    'false', 'final', 'finally', 'float', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include', 'include_once', 'instanceof',
    'insteadof', 'int', 'interface', 'isset', 'iterable', 'list', 'match', 'mixed', 'namespace', 'never', 'new', 'null', 'object', 'or', 'parent', 'print',
    'private', 'protected', 'public', 'readonly', 'require', 'require_once', 'return', 'self', 'static', 'string', 'switch', 'throw', 'trait', 'true', 'try',
    'unset', 'use', 'var', 'void', 'while', 'xor', 'yield',
  ];

  /**
   * The methods of the generated FieldTrait, which every bundle class inherits.
   */
  public const array FIELD_TRAIT_METHODS = [
    'getFieldItems',
    'getFieldString',
    'getFieldStrings',
    'getFieldInteger',
    'getFieldBoolean',
    'getFieldDate',
    'getFieldTargetIds',
    'getFieldLinks',
    'getFieldReferencedEntities',
    'getFieldReferencedEntity',
  ];

  /**
   * Checks whether a name can be declared as a PHP class.
   */
  public static function isClassName(string $name): bool {
    return preg_match('/^' . self::NAME . '$/D', $name) === 1 && !in_array(strtolower($name), self::RESERVED, TRUE);
  }

  /**
   * Checks whether a name is a PHP namespace of 1 or more segments.
   */
  public static function isNamespace(string $namespace): bool {
    return preg_match('/^' . self::NAME . '(\\\\' . self::NAME . ')*$/D', $namespace) === 1;
  }

  /**
   * Checks whether a namespace is a module's root namespace or below it.
   *
   * The comparison is case-sensitive, as PSR-4 autoloading is.
   */
  public static function isInModule(string $namespace, string $module): bool {
    return str_starts_with($namespace . '\\', 'Drupal\\' . $module . '\\');
  }

  /**
   * Checks whether a name can be part of a PHP name, such as a method suffix.
   */
  public static function isNamePart(string $name): bool {
    return preg_match('/^[A-Za-z0-9_\x80-\xff]+$/D', $name) === 1;
  }

  /**
   * Checks whether the generated FieldTrait declares a method.
   *
   * PHP compares method names case-insensitively.
   */
  public static function isFieldTraitMethod(string $name): bool {
    return in_array(strtolower($name), array_map(strtolower(...), self::FIELD_TRAIT_METHODS), TRUE);
  }

  /**
   * Converts a snake_case name to PascalCase.
   */
  public static function camel(string $name): string {
    return str_replace(' ', '', ucwords(str_replace('_', ' ', $name)));
  }

  /**
   * Converts a PascalCase name to snake_case.
   */
  public static function snake(string $name): string {
    return mb_strtolower((string) preg_replace('/(?<=[a-z0-9])[A-Z]|(?<=[A-Z])[A-Z](?=[a-z])/', '_$0', $name));
  }

  /**
   * Removes the longest matching prefix from a name.
   *
   * @param string $name
   *   The name.
   * @param list<string> $prefixes
   *   The candidate prefixes.
   */
  public static function strip(string $name, array $prefixes): string {
    usort($prefixes, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

    foreach ($prefixes as $prefix) {
      if ($prefix !== '' && str_starts_with($name, $prefix) && strlen($name) > strlen($prefix)) {
        return substr($name, strlen($prefix));
      }
    }

    return $name;
  }

  /**
   * Checks whether a name matches any pattern.
   *
   * In a pattern, '*' matches any run of characters and '?' matches 1.
   *
   * @param string $name
   *   The name.
   * @param list<string> $patterns
   *   The names or patterns.
   */
  public static function matches(string $name, array $patterns): bool {
    $wildcards = ['\\*' => '.*', '\\?' => '.'];

    return array_filter($patterns, fn(string $pattern): bool => preg_match('/^' . strtr(preg_quote($pattern, '/'), $wildcards) . '$/', $name) === 1) !== [];
  }

  /**
   * Derives the method name base of a field that has no explicit name.
   */
  public static function methodName(Layer $layer, string $entity_type_id, string $field_name): string {
    $prefixes = $layer->entityTypes[$entity_type_id] ?? [];
    $prefixes[] = 'field_';

    return $layer->methodNames[$field_name] ?? self::camel(self::strip($field_name, $prefixes));
  }

  /**
   * Derives the short class name of a bundle class.
   */
  public static function className(Layer $layer, string $entity_type_id, string $bundle): string {
    return $layer->classNames[$entity_type_id . '.' . $bundle] ?? self::camel(self::strip($bundle, $layer->bundlePrefixes));
  }

}
