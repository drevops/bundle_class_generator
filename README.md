<div align="center">
  <a href="https://www.drupal.org/project/bundle_class_generator" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Bundle Class Generator logo"></a>
</div>

<h1 align="center">Bundle Class Generator</h1>

<div align="center">Generates bundle classes, interfaces and traits for Drupal entities.</div>

<div align="center">

[![Drupal.org](https://img.shields.io/badge/Drupal.org-bundle__class__generator-0678BE?logo=drupal)](https://www.drupal.org/project/bundle_class_generator)
[![GitHub Issues](https://img.shields.io/github/issues/drevops/bundle_class_generator.svg)](https://github.com/drevops/bundle_class_generator/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/bundle_class_generator.svg)](https://github.com/drevops/bundle_class_generator/pulls)
[![Build, test and deploy](https://github.com/drevops/bundle_class_generator/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/bundle_class_generator/actions/workflows/test.yml)
[![codecov](https://codecov.io/gh/drevops/bundle_class_generator/graph/badge.svg)](https://codecov.io/gh/drevops/bundle_class_generator)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/bundle_class_generator)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-orange.svg)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/bundle_class_generator/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/bundle_class_generator)

![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)

[![Vortex Ecosystem](https://img.shields.io/badge/%F0%9F%8C%80-Vortex%20Ecosystem-2C5A68?style=for-the-badge&labelColor=65ACBC)](https://github.com/drevops/vortex)

</div>

---

A bundle class is the PHP class an entity bundle loads as, so custom code reads a field through a typed method such as `$node->getSubtitle()` in place of `$node->get('field_subtitle')`. Bundle Class Generator writes those classes for you from a plan, keeps them in step with your fields and merges your edits to the generated code. It's for Drupal developers who maintain bundle classes on a site or across a theme and the sites built on it.

## Features

- Generates a bundle class per bundle, with a typed getter and setter for each field and a unit test for every accessor.
- Groups fields that several bundles share into a concept: a `<Concept>FieldInterface` and a `<Concept>FieldTrait` per entity type.
- Reads fields from the active site or from a config directory, such as a theme's `config/install`.
- Stacks layers: a site module extends the classes an upstream module generates, and each field belongs to the most upstream layer that ships it.
- Merges member by member, so a run keeps hand edits and custom methods and replaces only unedited generated code.
- Reports field coverage, draws the class hierarchy as ASCII or Mermaid and compares hand-written classes with generated ones.
- Writes code that never references the generator, so you can enable the module in local environments only.

## Requirements

The module needs these versions:

- Drupal 11.4 or later
- PHP 8.4 or later
- Drush 13 or later

## Installation

Add the module as a development dependency, then enable it:

```bash
composer require --dev drupal/bundle_class_generator
drush pm:install bundle_class_generator
```

## Quick start

The plan for a module lives in a `bundle_class_generator.manifest.yml` file in the module's root directory. The module holding the manifest is a layer, and the generator writes its files into that module.

To generate bundle classes for the node bundles of a module called `site_entity`:

1. Create `bundle_class_generator.manifest.yml` in the root of `site_entity` with the following content:

    ```yaml
    format: 1
    plan:
      scheme: concept_trait
      source: site
      entity_types:
        node:
          prefixes:
            - field_
    ```

    `source: site` reads the fields from the active configuration. The generator strips `field_` from field names to build method names, so `field_subtitle` becomes `getSubtitle()`.

2. Check the plan against the fields. Each error names the field, the concept and the fix:

    ```bash
    drush bcg:validate
    ```

3. Preview the files the run would write:

    ```bash
    drush bcg:generate --dry-run --diff
    ```

4. Write the files, then rebuild the caches so Drupal discovers the new classes:

    ```bash
    drush bcg:generate
    drush cr
    ```

5. Confirm that the code matches the manifest:

    ```bash
    drush bcg:generate --check
    ```

    The command prints `All ... files are current.` and exits with code 0. It exits with code 2 when a file or manifest would change.

`bcg:validate` reports an error for each field that 2 or more bundles carry until the field belongs to a concept or sits in `exclude`. [The manifest](docs/manifest.md) lists the keys that set concepts, method names and exclusions.

## How the generated code fits together

The generator decides how to read a field by how many bundles carry it:

- A field that 2 or more bundles carry belongs to a concept. `<Concept>FieldInterface` declares the getters and setters, and `<Concept>FieldTrait` implements them for 1 entity type. A bundle that carries every field of a concept implements its interface and uses its trait.
- A field that only 1 bundle carries gets a plain getter and setter on that bundle's class.

Code that reads a shared field checks the interface, which matches every bundle that carries the field:

```php
if ($node instanceof SubtitleFieldInterface) {
  $subtitle = $node->getSubtitle();
}
```

A getter on an empty field returns `NULL` for a single value, an empty array for multiple values and `FALSE` for a boolean. A reference getter drops targets that no longer exist. A getter for a field the bundle doesn't carry returns the same empty value, and a setter for it throws an exception.

Modules that depend on each other form a chain of layers, upstream first. A layer registers its classes in 1 of 2 ways, set by the `registration` key:

| Value | Registers classes with | Default for |
|---|---|---|
| `attribute` | The core `#[Bundle]` attribute on each class | `source: site` |
| `fill_in` | A generated `hook_entity_bundle_info_alter()` that assigns a class to a bundle no other class claims, or replaces a class it extends that has no `#[Bundle]` | `source: dir` |

Core applies `#[Bundle]` attributes before alter hooks run, so a class with `#[Bundle]` always wins over a class that a `fill_in` hook assigns to the same bundle.

## Commands

Run `drush help <command>` for every option. The following table lists the commands:

| Command | Does |
|---|---|
| `bcg:fields` | Lists every field on every bundle, from the site or a config directory. `--groups` adds the fields that share the same bundles |
| `bcg:export` | Writes the manifest of a module, with the plan rebuilt from its code |
| `bcg:validate` | Checks the manifests and the plan of each chain of layers against the fields, without writing files |
| `bcg:generate` | Writes the files of the plans and updates the manifests. `--check` exits with code 2 when a file or manifest would change |
| `bcg:status` | Lists the generated files and members that differ from a fresh render, with their state |
| `bcg:coverage` | Reports the coverage of each field per module and per bundle. `--check` exits with code 1 on a gap |
| `bcg:diagram` | Draws the classes, interfaces and traits as an ASCII tree or a Mermaid diagram |
| `bcg:migration` | Compares hand-written bundle classes with generated ones |
| `bcg:schemes` | Lists the class structures a plan can name. `concept_trait` is the only one |

## Documentation

- [The manifest](docs/manifest.md): every manifest and plan key, the merge states and the validation errors.
- [Maintain generated code](docs/workflows.md): regenerating after a field change, keeping hand edits, checking coverage and converting hand-written classes.
- The `skills/convert-consumer-drupal-bundle-classes` directory holds an AI agent skill. An agent that loads it runs these workflows and makes the grouping decisions.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
