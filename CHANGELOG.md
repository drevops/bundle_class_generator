# Changelog

The major changes in each release and what they mean when you upgrade. [GitHub releases](https://github.com/drevops/bundle_class_generator/releases) list every merged pull request.

## 1.0.0-alpha1

Released on December 22, 2026. This release adds a command that drafts a plan from your fields, and tightens how the module reads manifests, config and code.

### Changes

- **Draft a plan from your fields** - `drush bcg:plan <module>` reads the fields of the site, or of a config directory with `--source-dir`, and writes a manifest for you to edit.
- **Stricter reading** - The `bcg:*` commands refuse manifests, config files and generated files that are symbolic links. They also refuse YAML with PHP tags such as `!php/const`, and recorded paths outside `src/` and `tests/src/Unit/`.
- **Safer output** - Generated comments add a space after each `@` in a label, so Drupal can't read a label as a plugin annotation. Terminal output replaces control characters.
- **Merge fix** - When 2 imports or trait uses in a file share a key, a merge keeps both.
- **AI agent skill** - The bundled skill detects what your module needs before it plans, and can run unattended.

### Upgrade from 0.1.0

The manifest format is the same. Check these points before you run `drush bcg:generate`:

- A `source_dir` can hold only letters, digits and the characters `_`, `.`, `/` and `-`. Rename a directory that has any other character in its name, such as a space.
- Replace a manifest, config file or generated file that is a symbolic link with a real file.
- When an entity type, bundle or field label contains `@`, `drush bcg:generate --check` reports its files as out of date. Run `drush bcg:generate` to update them.

This release fixes no publicly known vulnerability.

## 0.1.0

Released on December 19, 2026. The first release generates bundle classes from the fields of your site.

### Changes

- Generates a class per bundle, with a typed getter and setter for each field.
- Groups fields that several bundles share into an interface and a trait.
- Keeps your hand edits when you generate again.
- Reports field coverage and draws the class hierarchy.

It needs PHP 8.3 or later, and Drupal 11.4 or later, including Drupal 12.
