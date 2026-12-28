<div align="center">
  <a href="https://www.drupal.org/project/bundle_class_generator" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Bundle Class Generator logo"></a>
</div>

<h1 align="center">Bundle Class Generator</h1>

<p align="center">Consistent bundle classes across Drupal projects</p>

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
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/18519/badge)](https://www.bestpractices.dev/projects/18519)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

[![Vortex Ecosystem](https://img.shields.io/badge/%F0%9F%8C%80-Vortex%20Ecosystem-2C5A68?style=for-the-badge&labelColor=65ACBC)](https://github.com/drevops/vortex)

</div>

---

**Bundle Class Generator** reads the content model of your Drupal site from its configuration and generates bundle classes, with shared traits and interfaces for the fields that several bundles carry.

A bundle class is the PHP class an entity bundle loads as.

Custom code then reads a field through a typed method such as `$node->getSubtitle()` in place of `$node->get('field_subtitle')`.

The generator keeps the classes in step with your fields and merges your edits to the generated code.

It's for Drupal developers who maintain bundle classes on a site, or across a theme and the sites built on it.

## Use case

Take a site whose `article` and `event` content types both carry `field_subtitle`. Only `article` carries `field_tags`, and only `event` carries `field_venue`.

### Without bundle classes

Code reads each field by its machine name and unwraps the value itself:

```php
$node = Node::load($nid);

if ($node->hasField('field_subtitle') && !$node->get('field_subtitle')->isEmpty()) {
  $subtitle = $node->get('field_subtitle')->value;
}

if ($node->bundle() === 'event') {
  $node->set('field_venue', 'Town hall')->save();
}
```

Field and bundle names are plain strings, so a typo fails only at runtime.

### With hand-written bundle classes

A bundle class gives each bundle typed methods, such as `Article::getSubtitle()` and `Event::setVenue()`:

```php
if ($node instanceof Article || $node instanceof Event) {
  $subtitle = $node->getSubtitle();
}

if ($node instanceof Event) {
  $node->setVenue('Town hall')->save();
}
```

Each class declares its own copy of `getSubtitle()`, and the 2 classes share only their parent, core's `Node`. Code that reads the subtitle lists every class that carries `field_subtitle`. A third bundle with that field needs a third copy of the method and a change to every such check.

### With Bundle Class Generator

The generator puts the methods of a shared field in an interface and a trait, together called a concept. With `field_subtitle` grouped into a `Subtitle` concept, `drush bcg:diagram` draws the generated classes:

```text
Drupal\yoursite_entity\Entity\Node\Article (node.article)
|-- extends Drupal\yoursite_entity\Entity\Node\AbstractNode
|-- implements
|   |-- Drupal\yoursite_entity\Entity\Node\NodeInterface
|   `-- Drupal\yoursite_entity\Entity\Node\SubtitleFieldInterface
`-- uses traits from yoursite_entity
    |-- Drupal\yoursite_entity\Entity\Node\SubtitleFieldTrait
    |-- Drupal\yoursite_entity\Entity\BundleGuardTrait
    `-- Drupal\yoursite_entity\Entity\FieldTrait

Drupal\yoursite_entity\Entity\Node\Event (node.event)
|-- extends Drupal\yoursite_entity\Entity\Node\AbstractNode
|-- implements
|   |-- Drupal\yoursite_entity\Entity\Node\NodeInterface
|   `-- Drupal\yoursite_entity\Entity\Node\SubtitleFieldInterface
`-- uses traits from yoursite_entity
    |-- Drupal\yoursite_entity\Entity\Node\SubtitleFieldTrait
    |-- Drupal\yoursite_entity\Entity\BundleGuardTrait
    `-- Drupal\yoursite_entity\Entity\FieldTrait
```

`AbstractNode` extends core's `Node` class. `SubtitleFieldTrait` adds `getSubtitle()` and `setSubtitle()` to both classes. `Article` adds `getTags()` and `setTags()`, and `Event` adds `getVenue()` and `setVenue()`.

Code that reads the subtitle checks 1 interface, which every bundle with `field_subtitle` implements:

```php
use Drupal\node\Entity\Node;
use Drupal\yoursite_entity\Entity\Node\Event;
use Drupal\yoursite_entity\Entity\Node\SubtitleFieldInterface;

$node = Node::load($nid);

if ($node instanceof SubtitleFieldInterface) {
  $subtitle = $node->getSubtitle();
}

if ($node instanceof Event) {
  $node->setVenue('Town hall')->save();
}
```

A new bundle with `field_subtitle` implements `SubtitleFieldInterface` after the next `drush bcg:generate`, so this code covers it as is.

### Why use this module

Every project that uses the generator organizes its bundle classes the same way:

- A `<Concept>FieldInterface` and a `<Concept>FieldTrait` for each group of shared fields
- An abstract base class per entity type, such as `AbstractNode`
- Method names built from field names
- 1 directory per entity type under `src/Entity/`

A developer who moves between projects finds the same structure in each. Running `drush bcg:generate --check` in CI keeps that structure in step with the fields as they change.

## Features

- **Typed field accessors** - Generates a class per bundle, with a typed getter and setter for each field and a unit test for every accessor.
- **Shared field concepts** - Groups fields that several bundles share into a concept: a `<Concept>FieldInterface` and a `<Concept>FieldTrait` per entity type.
- **Site or config source** - Reads fields from the active site, or from a config directory such as the one a theme ships.
- **Layered modules** - Lets a site module extend the classes an upstream module generates, and each field belongs to the most upstream layer that ships it.
- **Member-level merges** - Keeps your hand edits and custom methods on every run, and replaces only unedited generated code.
- **Coverage and diagrams** - Reports field coverage, draws the class hierarchy as ASCII or Mermaid and compares hand-written classes with generated ones.
- **Development-only module** - Writes self-contained code, so you can enable the module in local environments only.

## Installation

```bash
composer require --dev drupal/bundle_class_generator
drush pm:install bundle_class_generator
```

## Post-installation

1. Write a draft plan into the module that receives the classes, such as `yoursite_entity`:

    ```bash
    drush bcg:plan yoursite_entity
    ```

    The command reads your fields and writes `bundle_class_generator.manifest.yml` in the root of `yoursite_entity`. Each group of fields that sit on the same 2 or more bundles becomes a concept named after its first field, and every other field gets a plain method.

2. Edit the draft: rename the concepts, adjust the groupings and exclude fields that need no accessor. Ask your AI agent to do it with the skill that ships with the module:

    ```text
    Edit the bundle class plan of the yoursite_entity module.
    Follow web/modules/contrib/bundle_class_generator/skills/convert-consumer-drupal-bundle-classes/SKILL.md.
    ```

    The agent runs `drush bcg:validate` until the plan passes, shows you the changes and asks about concept names and borderline groupings. After you approve, it writes the classes with `drush bcg:generate` and rebuilds the caches.

3. Confirm that the code matches the manifest:

    ```bash
    drush bcg:generate --check
    ```

    The command prints `All ... files are current.` and exits with code 0. It exits with code 2 when a file or manifest would change.

A module with a manifest is called a layer. To edit its plan yourself, see [The manifest](docs/manifest.md), which lists the keys that set concepts, method names, exclusions and how a layer registers its classes. Then run `drush bcg:validate`, `drush bcg:generate` and `drush cr`. `bcg:validate` reports an error for each field that 2 or more bundles carry until the field belongs to a concept or sits in `exclude`.

### How the generated code fits together

The generator decides how to read a field by how many bundles carry it:

- A field that 2 or more bundles carry belongs to a concept. `<Concept>FieldInterface` declares the getters and setters, and `<Concept>FieldTrait` implements them for 1 entity type. A bundle that carries every field of a concept implements its interface and uses its trait.
- A field that only 1 bundle carries gets a plain getter and setter on that bundle's class.

For the [use case](#use-case), `drush bcg:plan yoursite_entity` writes this plan, which groups `field_subtitle` into a `Subtitle` concept:

```yaml
plan:
  scheme: concept_trait
  source: site
  registration: attribute
  entity_types:
    node:
      prefixes:
        - field_
  concepts:
    Subtitle:
      scope: node
      methods:
        Subtitle:
          node: field_subtitle
```

`source: site` reads the fields from the active configuration. The generator strips the `field_` prefix from field names to build method names, so `field_subtitle` becomes `getSubtitle()`.

A getter on an empty field returns `NULL` for a single value, an empty array for multiple values and `FALSE` for a boolean. A reference getter drops targets that no longer exist. A getter for a field the bundle doesn't carry returns the same empty value, and a setter for it throws an exception.

## Additional requirements

None.

## Recommended modules

None.

## Similar projects

- [Entity Bundle Scaffold](https://www.drupal.org/project/entity_bundle_scaffold) - Generates bundle classes with field getters from Drush, and Bundle Class Generator adds shared-field concepts, layered modules, member-level merges and coverage checks.
- [Drush `generate entity:bundle-class`](https://www.drupal.org/docs/create-custom-content-types-with-bundle-classes) - Scaffolds a bundle class once, and Bundle Class Generator keeps the classes in step with your fields and merges your edits.
- [Bundle Class Annotations (BCA)](https://www.drupal.org/project/bca) - Configures hand-written bundle classes through attributes, and Bundle Class Generator writes the classes for you.

## Supporting this project

- [Sponsor DrevOps on GitHub](https://github.com/sponsors/drevops) - Funds DrevOps, which develops and maintains Bundle Class Generator.

## Community documentation

- [The manifest](docs/manifest.md) - Lists every manifest and plan key, the field types, the merge states and the validation errors.
- [Maintain generated code](docs/workflows.md) - Covers regenerating after a field change, keeping hand edits, checking coverage and converting hand-written classes.
- [Changelog](CHANGELOG.md) - Summarizes the major changes in each release and what to check when you upgrade.

## Commands

Run `drush help <command>` for every option. The following table lists the commands:

| Command | Does |
|---|---|
| `bcg:fields` | Lists every field on every bundle, from the site or a config directory. `--groups` adds the fields that share the same bundles |
| `bcg:plan` | Writes the manifest of a module, with a draft plan read from the fields |
| `bcg:export` | Writes the manifest of a module, with the plan rebuilt from its code |
| `bcg:validate` | Checks the manifests and the plan of each chain of layers against the fields |
| `bcg:generate` | Writes the files of the plans and updates the manifests. `--check` exits with code 2 when a file or manifest would change |
| `bcg:status` | Lists the generated files and members that differ from a fresh render, with their state |
| `bcg:coverage` | Reports the coverage of each field per module and per bundle. `--check` exits with code 1 on a gap |
| `bcg:diagram` | Draws the classes, interfaces and traits as an ASCII tree or a Mermaid diagram |
| `bcg:migration` | Compares hand-written bundle classes with generated ones |
| `bcg:schemes` | Lists the class structures a plan can name. `concept_trait` is the only one |

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards, running the tests and submitting a change. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

Bundle Class Generator reads labels, machine names and plan values from the site's configuration, a config directory and each manifest, then writes PHP files from them:

- Labels go into generated comments on 1 line. The generator turns each run of whitespace and control characters into 1 space and splits every `*/`, so a label can't close a comment. It also adds a space after each `@`, so Drupal can't read a label as a plugin annotation.
- Class names, namespaces, method names and field names must be valid PHP names, and class names can't be reserved words. `bcg:validate` and `bcg:generate` report an error for any other name and write nothing.
- The generator refuses to read, write or delete a manifest or generated file through a symbolic link below the layer module's directory. It also refuses a linked config file and a linked `--output` file. The config directory itself can be a link, and `bcg:migration` follows links to extensions when it searches for call sites.
- Manifests and config directories are read as plain YAML. A tag such as `!php/const` is an error.
- Terminal output replaces control characters, so a value from a manifest can't rewrite the text around it.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
