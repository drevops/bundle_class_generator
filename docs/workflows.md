# Maintain generated code

This page is for developers who already generate bundle classes with Bundle Class Generator. It covers regenerating after a field change, choosing how the project treats hand edits, checking field coverage and replacing hand-written bundle classes. For every manifest key and merge state, see [The manifest](manifest.md).

## Pick a workflow

Each of the following workflows names 1 `bcg:generate` option to pass. Pick the workflow that matches how your project treats generated code:

- **Generate and consume.** Nobody edits generated files, and custom logic lives in hand-written traits or feature modules. Run every `bcg:generate` with `--modified=fail`, so an edit stops the run before it writes anything.
- **Scaffold and own.** Developers add methods to generated classes and edit the generated methods. Run every `bcg:generate` with `--missing=keep-deleted`, so deleted members stay deleted. The default `--modified=keep` keeps their edits. After a plan or template change, check `bcg:status` for `conflict` members.
- **Upgrade.** A new generator version or a Drupal upgrade changes the templates. Check `bcg:status` for edits worth keeping, preview with `drush bcg:generate --modified=overwrite --dry-run --diff`, then run the command again without `--dry-run --diff`. Custom members survive the overwrite, with 2 exceptions. The run deletes a file the plan no longer produces, and it replaces a file that [merges as a whole](manifest.md#merge-states). Move custom code out of such a file first.

Write the choice down in your project's documentation, so every developer runs the same option.

A run merges member by member. It replaces an unedited method and keeps an edited one in the same file, along with custom methods, imports and interfaces. A member is kept or replaced whole, so resolve a `conflict` member by hand.

## Regenerate after a field or bundle change

Regenerate every layer after you add, change or remove a field or a bundle, and after an upstream theme or profile changes its config. The examples use `--modified=fail` from the "Generate and consume" workflow.

1. Optional: edit the `plan` section of a manifest when the change needs a decision, such as a new shared field that needs a concept or a method that needs another name.

2. Check the plans against the fields:

    ```bash
    drush bcg:validate
    ```

3. Preview the changes:

    ```bash
    drush bcg:generate --modified=fail --dry-run --diff
    ```

4. Write the files, then rebuild the caches so Drupal discovers new classes:

    ```bash
    drush bcg:generate --modified=fail
    drush cr
    ```

5. Confirm that the code matches the manifests. The command prints `All ... files are current.`:

    ```bash
    drush bcg:generate --modified=fail --check
    ```

A run deletes a generated file the plan no longer produces, such as the class of a removed bundle. It keeps a file the manifest has no record of. It also keeps an edited file, unless you pass `--modified=overwrite`. Remove the custom code that uses a deleted class or interface before you commit.

The persistent entity cache stores serialized entities with their class name. After you rename or move a bundle class, rebuild the caches right after the deployment.

To list every file and member that isn't current:

```bash
drush bcg:status
```

An edited or outdated file gets 1 row per changed member. A file that is new, missing or obsolete gets 1 row, and so does a file that merges as a whole.

## Check field coverage

`bcg:coverage` resolves the class each bundle loads as and parses each method for the field names it reads on `$this`. A read through a referenced entity covers nothing. It lists the accessor and module that cover each field, and reports 2 kinds of problem:

- **An uncovered field** has no accessor in any module, and isn't in the `exclude` list of a manifest.
- **A stale accessor** reads a field the bundle doesn't carry. It's an error in a module that `--site-modules` lists. In any other module, the report shows it as a `stale` row.

Before you commit a field or bundle change, run the report with `--check`. It exits with code 1 on an uncovered field, on a stale accessor in a module that `--site-modules` lists, or on a manifest that fails to load:

```bash
drush bcg:coverage --check --site-modules=yoursite_entity --show=uncovered
```

`--show=uncovered` limits the table to the uncovered fields. When every field is covered or excluded, the command prints `No uncovered fields.` and the totals.

## Replace hand-written bundle classes

On a site whose bundle classes were written by hand, generate the new classes into a new module and hand each bundle over 1 at a time. Core applies `#[Bundle]` attributes before any alter hook runs, so a generated module with `fill_in` registration leaves existing classes that carry `#[Bundle]` in charge.

To move a site from hand-written classes to generated ones:

1. Move the registration of every existing class to the `#[Bundle]` attribute. A class that registers through its own `hook_entity_bundle_info_alter()` competes with the generated hook, and the order of the 2 hooks decides which class claims the bundle.

2. Create a new module with an info file. Rebuild the caches so Drupal finds the module, then draft its plan:

    ```bash
    drush cr
    drush bcg:plan base_entity
    ```

    Set `registration: fill_in` in the drafted plan.

3. Generate its classes, then install the module:

    ```bash
    drush bcg:generate
    drush pm:install -y base_entity
    drush cr
    ```

4. Compare each existing class with its replacement:

    ```bash
    drush bcg:migration base_entity --format=markdown
    ```

    The report lists each method of the existing class, the fields it reads and the generated method that replaces it. It also lists logic with no replacement, and the code in `modules/custom` and `themes/custom` that names the existing class or calls a method the cut-over affects.

    The report marks 3 problems as a `[collision]`:

    - An existing method checks access, and its replacement doesn't. Move the check to the code that calls the getter.
    - An existing method and a generated method share a name but read different fields. Change each call to the generated method that reads the field you need.
    - No generated method matches both the name and the field of an existing method, and 2 or more generated methods read that field. Pick the replacement by hand.

5. Move the logic with no replacement to a feature module, or to a hand-written trait that the plan lists under `bundles`. After a plan change, regenerate, so the generated class uses the new trait:

    ```bash
    drush bcg:generate
    drush cr
    ```

6. Remove the `#[Bundle]` attribute from the old class, 1 bundle at a time, then rebuild the caches. The generated `fill_in` hook then assigns the generated class to that bundle:

    ```bash
    drush cr
    ```

The `bcg_test_legacy` and `bcg_test_generated` modules in the repository's [`tests/modules` directory](https://github.com/drevops/bundle_class_generator/tree/1.x/tests/modules) hold the classes before and after a cut-over.

## What's next

- [The manifest](manifest.md): every manifest key, field type, merge state and validation error.
- [The bundle class skill](../skills/convert-consumer-drupal-bundle-classes/SKILL.md): an AI agent skill that runs these workflows and makes the grouping decisions.
