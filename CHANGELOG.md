# Changelog

The major changes in each release and what they mean when you upgrade. [GitHub releases](https://github.com/drevops/bundle_class_generator/releases) list every merged pull request.

## Unreleased

### Changes

- **Base files merge like every other file** - The manifest records `FieldTrait`, `BundleGuardTrait`, each entity interface and each abstract base class. `bcg:status` and `bcg:generate --check` report these files when a template changes, and a run updates them around your custom methods.
- **Changed members of outdated files** - `bcg:status` lists each changed member of a `stale` file. `--obsolete=keep` keeps the obsolete members of a `stale` file.
- **Shorter coverage reports** - `bcg:coverage --show=uncovered` and `--show=stale` leave out the per-module section, and print a line such as `No uncovered fields.` in place of an empty table. The command refuses an unknown `--show` value.
- **More of your edits kept** - A merge keeps edits to the lines above the namespace name and comments on imports and the class. An enum, or a file with a comment outside every member, merges as 1 whole file.
- **Access checks in the migration report** - `bcg:migration` reports an existing method that checks access when its generated replacement doesn't.
- **Safer output and reading** - `bcg:fields` and `bcg:status` print names, labels and paths as plain text in every format. A `source_dir` that starts with several slashes is read as a local path.

### Upgrade from 1.0.0-alpha2

The manifests of existing layers hold no record of the base files, so `drush bcg:generate --check` exits with code 2 until you regenerate and commit the manifests. A base file that differs from its template shows as `modified`, and `--modified=fail` stops on it. To bring the base files up to date:

1. Run `drush bcg:status` and review each `modified` member. The generator can't tell your edit from the code of an earlier template.
2. Preview the update with `drush bcg:generate --modified=overwrite --dry-run --diff`. It replaces every `modified` member in every layer and keeps most `custom` members. It replaces a file that [merges as a whole](docs/manifest.md#merge-states), and deletes an edited file that the plan no longer produces. Copy your own code out of those files first.
3. Run the command again without `--dry-run --diff`, then restore the edits you want to keep.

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
