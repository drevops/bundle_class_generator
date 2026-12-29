# The manifest

This page is the reference for `bundle_class_generator.manifest.yml`, the file that holds a layer's plan and the record of the files the generator wrote. Use it to look up a key, a field type, a merge state or a validation error. To regenerate code or keep hand edits, see [Maintain generated code](workflows.md).

## Where manifests live

A layer is the set of bundle classes that 1 module, the layer module, holds. Each layer module has 1 `bundle_class_generator.manifest.yml` in its root directory. The generator reads the manifest of every module in the codebase, installed or not. Modules that depend on each other form 1 chain of layers, upstream first. A layer module outside those dependencies forms a chain of its own.

## Manifest keys

The following table lists the top-level keys:

| Key | Holds | Written by |
|---|---|---|
| `format` | The manifest format version, `1` | The generator |
| `generated_at` | When the record last changed, in UTC. A run that changes nothing leaves it as it is | The generator |
| `plan` | The layer's plan, described in [Plan keys](#plan-keys) | You, an AI agent, `bcg:plan` or `bcg:export` |
| `files` | A hash of each generated file and of each of its members | The generator |
| `checksum` | A hash of `files`, so an edit by hand or a broken merge shows up | The generator |

A member is an import, the docblock, the attributes, the declaration, an interface, a trait use, a constant, a property or a method. A comment belongs to the member that follows it. The `header` member covers the file from its first line to the namespace name. In an edited file, a run compares the header with the render alone.

## Plan keys

The following table lists the keys of `plan`:

| Key | Holds | Default |
|---|---|---|
| `scheme` | The class structure. `concept_trait` is the only one | `concept_trait` |
| `namespace` | The root namespace of the generated code: `Drupal\<module>` or a namespace under it | `Drupal\<module>\Entity` |
| `source` | Where fields are read from: `site` for the active configuration, or `dir` for a config directory | `site` |
| `source_dir` | The config directory, relative to the Drupal root or absolute. Required when `source` is `dir`. Holds only letters, digits, `_`, `.`, `/` and `-` | None |
| `registration` | `attribute` for `#[Bundle]` on each class, or `fill_in` for a generated `EntityBundleInfoAlterHook`. The hook assigns a class to a bundle no other class claims, or in place of a class it extends that has no `#[Bundle]`. Core applies `#[Bundle]` before alter hooks run, so a `#[Bundle]` class wins over a class the hook assigns to the same bundle | `fill_in` when `source` is `dir`, otherwise `attribute` |
| `entity_types` | The entity types the layer covers, in the order the generated docblocks list them. Each entity type lists the field `prefixes` stripped from method names, such as `field_n_`. The longest prefix that matches is stripped, and `field_` always counts as a prefix | None |
| `bundle_prefixes` | Bundle prefixes stripped from class names, such as `mytheme_` | None |
| `concepts` | Each concept's `scope`, an optional `description` and its `methods`: a field per entity type for each method name. The `scope` is an entity type or `shared`, the default | None |
| `manual` | Concepts whose interface and traits are written by hand | None |
| `id_getters` | Extra getters that return the target IDs of multi-value reference fields, such as `field_topics: TopicIds` | None |
| `method_names` | Method names that differ from the field name, such as `field_role: Roles` | None |
| `bundles` | Per bundle, such as `node.project`: a `class` name that differs from the bundle name, and hand-written `traits`. A trait without a namespace is read from the namespace of the entity type, such as `Drupal\yoursite_entity\Entity\Node` | None |
| `exclude` | Fields that get no accessor. Accepts the wildcards `*` for any characters and `?` for 1 character, such as `field_meta_*` | None |

The following plan reads node fields from a theme's config directory and declares 1 shared concept:

```yaml
plan:
  scheme: concept_trait
  source: dir
  source_dir: themes/contrib/mytheme/config/install
  entity_types:
    node:
      prefixes:
        - field_n_
    paragraph:
      prefixes:
        - field_p_
  bundle_prefixes:
    - mytheme_
  concepts:
    Summary:
      scope: shared
      methods:
        SummaryText:
          node: field_n_summary
          paragraph: field_p_summary
  exclude:
    - field_n_metatags
```

The generator assigns concepts to bundles on its own. A bundle that carries every field of a concept from any layer implements that concept's interface and uses its trait. Each field belongs to the most upstream layer whose source ships it.

With `source: dir`, the generator reads a field from 3 config files in the directory: the bundle, such as `node.type.event.yml`, the field storage and the field on that bundle. It skips a field when 1 of the files is missing. An entity type without bundle configuration, such as `user`, has 1 bundle named after it, so its fields need no bundle file.

To create the manifest of a module that holds no bundle classes yet, draft its plan from the fields, then edit the draft:

```bash
drush bcg:plan yoursite_entity --exclude=field_n_metatags
```

The draft follows these rules:

- Each group of fields that sit on exactly the same 2 or more bundles of an entity type becomes a concept. Its `scope` is that entity type, and its name is its first method.
- Every other field gets a plain method.
- The field prefixes of an entity type are the longest prefix that ends in `_` and that every field name shares. With 1 field, the prefix is `field_` when the field name starts with it.
- The bundle prefixes are the longest prefix that ends in `_` and that every bundle name shares, when there are 2 or more bundles.
- A field whose type no accessor reads goes into `exclude`, and so does a field whose name isn't a machine name. A name that a supported field on another entity type uses stays out of `exclude`, so `bcg:validate` reports the unsupported field.
- A field a lower layer owns gets no accessor.
- A method name gets the suffix `Field` when another accessor of the entity type, a lower layer, the core entity class or the generated `FieldTrait` uses it. A concept name gets the entity type when a lower layer or another concept uses it.
- A class name gets `Bundle` added when PHP refuses it, or when another generated class, interface or trait of the entity type uses it.
- A method, concept or class name that is still taken after that also gets a number.

Without `--entity-types`, the draft covers the `block_content`, `media`, `node` and `paragraph` entity types that carry fields. When the draft doesn't resolve, the command still writes it, lists the problems and exits with code 1. Add `--force` to replace an existing manifest with a new draft. A manifest whose checksum matches its `files` section keeps its record of generated files, and one whose checksum doesn't match starts with an empty record.

To create the manifest of a module that already holds bundle classes, rebuild its plan from the code. The options carry what the code can't show:

```bash
drush bcg:export base_entity --source-dir=themes/contrib/mytheme/config/install --entity-types=node,paragraph --manual=Image
```

A new manifest records a fresh render, so code that differs from the render shows as `modified` until you replace it with `drush bcg:generate --modified=overwrite`. Add `--force` to rebuild an existing manifest, including one that fails to load. Settings you don't pass as options are kept from a manifest that loads; for one that doesn't, pass every setting again. No option sets the `namespace`, so repair the manifest instead when it has a custom one. `bcg:export` records an ID getter only for a method that returns target IDs. It stops when 1 plan can't describe the code:

- The module's namespace is outside `Drupal\<module>`.
- The namespace holds no bundle class or concept trait, and you don't pass `--entity-types`.
- 2 bundle classes of 1 entity type name a field's methods or ID getters differently.
- A field's method names differ between entity types in a way that field prefixes can't express.
- `#[Bundle]` registers some bundle classes, and `EntityBundleInfoAlterHook` registers the others.

## Field types

The type of a field decides what its getter returns. The following table lists the types an accessor reads:

| Field type | Getter of a single-value field | Getter of a multi-value field |
|---|---|---|
| `boolean` | `TRUE` or `FALSE` | None |
| `integer`, `list_integer` | An integer or `NULL` | None |
| `string`, `string_long`, `list_string`, `email`, `telephone` | A string or `NULL` | An array of strings |
| `text`, `text_long`, `text_with_summary` | The unfiltered markup as a string, or `NULL` | None |
| `link` | A `LinkItemInterface` item or `NULL` | An array of `LinkItemInterface` items |
| `datetime` | A `DrupalDateTime` object or `NULL` | None |
| `daterange` | A `DateRangeItem` item or `NULL` | None |
| `image` | An `ImageItem` item or `NULL` | An array of file entities, keyed by field delta |
| `entity_reference`, `entity_reference_revisions`, `file`, `webform` | The referenced entity or `NULL` | An array of entities, keyed by field delta |

Add a field of any other type to `exclude`, and a multi-value field where the table reads "None". `bcg:plan` does this in a draft, unless a supported field on another entity type has the same name.

## Merge states

The generator compares 3 versions of each file and member: the code on disk, the hash the manifest recorded at the last run and a fresh render. The following table lists the states and what a run does with each by default:

| State | Meaning | Default action |
|---|---|---|
| `current` | The disk matches the render | None |
| `stale` | Unedited since the last run, and the render differs | Writes the render |
| `new` | The render adds it | Writes the render |
| `modified` | Edited since the last run, and the render is the same | Keeps the edit |
| `conflict` | Edited since the last run, and the render changed too | Keeps the edit and reports it |
| `custom` | Added by hand: neither recorded nor rendered | Keeps it. With `--modified=overwrite`, a run removes it when it deletes an `obsolete-modified` file or overwrites a file that merges as a whole |
| `missing` | Recorded and rendered, and deleted from disk | Writes the render again |
| `obsolete` | Recorded and unedited, and the plan no longer produces it | Deletes it |
| `obsolete-modified` | Recorded and edited, and the plan no longer produces it | Keeps it |

A file without a record is compared with the render alone: an identical file is `current`, and a file that differs is `modified`. When the checksum doesn't match `files`, the run ignores the record the same way and writes a fresh one. Under the default options, a run deletes only members and files the manifest records.

A few cases merge differently:

- Some files merge as 1 whole, so an option applies to the file instead of to each member:
    - A file with code outside its class, such as a function, a second class or another statement
    - An enum
    - A file with a comment after its class
    - A file with a grouped import
    - A file with 2 members of the same name, such as 2 uses of 1 trait
    - A file that PHP can't parse
- A member renamed only in letter case, such as `getA()` to `geta()`, counts as `modified`, because PHP treats both names as 1 method.
- When a filename changes only in letter case, such as `Story.php` to `STORY.php`, a case-insensitive filesystem treats both names as 1 file. The run renames the file and merges its members, so your edits move to the new class. The macOS default filesystem is case-insensitive. Git can keep the old name there, so rename the file in Git too, with `git mv --force Story.php STORY.php`, before you commit.
- A member that `--obsolete=keep` or `--modified=keep` leaves on disk keeps its recorded hash, so a later run still classes it as `obsolete` or `obsolete-modified`.
- An `obsolete` import stays while a member kept from disk uses its name.
- When the kept imports and the rendered imports bind 1 short name to 2 classes, the run stops under every `--modified` value. Alias or remove the custom import.
- A failed read of an existing file stops the run before it writes anything.

The following table lists the `bcg:generate` options that change the default actions:

| Option | Applies to | Values | Default |
|---|---|---|---|
| `--modified` | `modified`, `conflict` and `obsolete-modified` members | `keep`, `overwrite` or `fail` | `keep` |
| `--missing` | `missing` members and files | `restore` or `keep-deleted` | `restore` |
| `--obsolete` | `obsolete` members and files | `delete` or `keep` | `delete` |

## Validation errors

`bcg:validate` and `bcg:generate` both report the problems in the first 3 groups. The last group lists the problems that only 1 of them reports. Each item gives the fix.

### Manifest and source errors

These problems are in the manifest file, the settings of a layer or the config directory:

- The manifest isn't valid YAML, holds a PHP tag such as `!php/const`, has no `plan` or has a `format` other than `1`. Correct the file, or replace it with `drush bcg:plan yoursite_entity --force` or `drush bcg:export yoursite_entity --force`.
- The plan has an unknown key, or a `scheme`, `source` or `registration` value outside the [Plan keys](#plan-keys) table. Correct the key or the value.
- A plan value has the wrong shape. Write the value in the form its key takes:
    - `prefixes`, `bundle_prefixes`, `manual`, `traits` and `exclude` are lists.
    - `entity_types` maps each entity type to its settings.
    - `method_names` and `id_getters` map each field to 1 name.
    - A concept's `description` and `scope` are strings, and each concept has at least 1 method that maps a field.
- The `namespace` is outside `Drupal\<module>`. Set a namespace under the module.
- The `entity_types` key is empty, or lists an entity type the site doesn't define. List the entity types the layer covers.
- A layer with `source: site` lists an entity type that can't hold fields, such as `node_type`. Remove it from `entity_types`.
- The `source_dir` is missing or can't be read. Set it to the config directory.
- The `source_dir` holds a character outside letters, digits, `_`, `.`, `/` and `-`. Rename the directory.
- 2 layer modules are in the same chain, and neither depends on the other. Add a dependency to 1 of their info files, so the layers have 1 order.
- The `files` section records an entry without a `hash`, a path outside the module directory or a path that isn't a `.php` file under `src/` or `tests/src/Unit/`. Remove the entry, then regenerate.
- The manifest or a file in the config directory is a symbolic link. Replace it with a real file.

### Concept errors

These problems are in how the plan groups fields into concepts:

- A field that 2 or more bundles carry is in no concept. Add it to a concept of the layer that owns it.
- A concept names a field the source no longer ships, or a field another layer owns. Remove it from the concept, or declare the concept in the owning layer.
- A bundle carries only part of a concept. Split the concept, unless another concept the bundle uses covers the rest.
- A concept reads fields of different types on different entity types. Split it into separate concepts.
- A concept maps a method to an entity type that the layer doesn't list under `entity_types`. Add the entity type, or remove the mapping.
- A concept maps a method on only some of its entity types. Map every method on every entity type, or split the concept.
- A concept has a `scope` other than `shared` or an entity type of the layer. Correct the scope.
- 2 layers declare a concept with the same name. Rename 1 of the concepts.
- The `manual` list names a concept the layer doesn't declare. Declare the concept, or remove the name.

### Name and field errors

These problems are in the names the plan produces or the fields it reads:

- A getter, setter or ID getter has the name of a method of the core entity class or of the generated `FieldTrait`, in any letter case. For example, `field_field_boolean` gets `getFieldBoolean()` by default. Give a getter or setter another name in `concepts` or `method_names`, and an ID getter another name in `id_getters`.
- 2 accessors of a bundle get the same method name, or an accessor would replace an inherited method that reads another field. Give 1 of the methods another name in the plan.
- A concept or concept method name isn't in PascalCase, or PHP refuses a class, method or ID getter name. Change the name in the plan.
- A bundle or field name isn't a machine name. Rename the bundle or field, or exclude the field.
- 2 bundles of 1 entity type get the same class name, such as after `bundle_prefixes` strips their prefixes. Set another `class` under `bundles`.
- A bundle's class name matches a generated base class, entity interface, concept trait or concept interface, such as `AbstractNode`. Set another `class` under `bundles`.
- A field has a type or a reference target no accessor handles. Add the field to `exclude`. [Field types](#field-types) lists the types that accessors read.
- An ID getter is set for a field whose getter doesn't return an array of entities. Remove it from `id_getters`. [Field types](#field-types) lists what each getter returns.
- The fields a concept method maps have different ID getters. Give every mapped field the same one.
- A bundle lists a hand-written trait that doesn't exist. Create the trait first.
- A method of a hand-written trait clashes with a method of another listed trait or with a generated accessor. Rename the method in the trait, or give the accessor another name in the plan.
- A layer stores a field differently from the lower layer whose generated accessor its classes inherit. Align the storage, or exclude the field in the layer the error names.

### Errors of 1 command

Only `bcg:generate` reports a symbolic link in place of a generated file or a directory on its path. Replace the link with a real file or directory.

Only `bcg:validate` reports a checksum that doesn't match `files` as an error. To recover, run `drush bcg:status` and review every `modified` file it lists, then run `drush bcg:generate` to write a fresh record.

After every manifest loads, `bcg:validate` reports the errors of every chain of layers in 1 run.
