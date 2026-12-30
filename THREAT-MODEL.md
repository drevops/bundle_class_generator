# Threat model: Bundle Class Generator (`bundle_class_generator`)
<!-- threat-model-format: 1 -->

## System
`bundle_class_generator` is a Drupal 11 and 12 module that writes PHP files into "layer" modules from the plan in each layer's `bundle_class_generator.manifest.yml`. It generates bundle classes, concept interfaces and traits, a fill-in `hook_entity_bundle_info_alter()` class and accessor tests. It requires PHP 8.3 or later (`composer.json`, `bundle_class_generator.info.yml`).
The module has no web entry point: no routes, forms, permissions, settings or configuration. The `bcg:*` Drush commands are its only interface. A developer, the Drush operator, runs them from a shell with the filesystem rights of their own user (assumed).
It installs as a development dependency (`composer require --dev`) and is enabled in local development environments only (assumed). The generated code doesn't reference the generator, so it runs on sites that lack the module.
The assumed attacker is a contributor whose layer module, manifest or plan the Drush operator runs the `bcg:*` commands on (assumed). The PHP 8.3 floor and the lint configs from the `drevops/eddy-tooling` package add no surface, principal or invariant.
Shipped: `src/`, `templates/`, `docs/`, `skills/`, `bundle_class_generator.info.yml`, `bundle_class_generator.services.yml` and `composer.json`. `.gitattributes` leaves `tests/`, the skill evals in `skills/*/evals`, `scripts/`, `.github/`, `.ahoy.yml`, `.cspell-project-words.txt`, `renovate.json` and this file out of the archive. The repository commits no lint configs: `assemble` copies the PHPCS, PHPStan, Rector, CSpell and npm configs from `drevops/eddy-tooling` into `build/`.
GitHub Actions test every push and pull request to `1.x`. A deploy workflow mirrors branches and version tags to Drupal.org. The Drupal.org project has no security advisory coverage, so reports go through GitHub private vulnerability reporting as `SECURITY.md` describes (assumed).

## Principals
- P1 Layer contributor: a contributor to a module, theme or project whose layer module, manifest or plan the Drush operator runs the `bcg:*` commands on (assumed). Controls: the YAML of `bundle_class_generator.manifest.yml`, including every plan key, the `files` record and its `checksum`. Also controls the files and symbolic links in the layer module directory, hand edits, hand-written traits and the config YAML in a `source_dir` the plan names. Trusted for: nothing.
- P2 Site configuration author: a site builder who edits entity bundles and fields, or the author of a config export that a project or theme ships. Controls: bundle and field labels, machine names, field types, cardinality and reference targets, in active configuration or in `field.storage.*`, `field.field.*` and bundle YAML. Trusted for: site configuration only (assumed).
- P3 Pull request author: anyone who opens a pull request against `1.x` on GitHub, from a fork or a branch. Controls: every file in the pull request, including `scripts/.eddy-tooling-version` and a `composer.dev.json`. Trusted for: nothing.
- P4 Upstream suppliers: the `drevops/eddy-tooling` releases that `scripts/.eddy-tooling-version` allows, the Composer packages that CI resolves without a lock file, and the GitHub Actions and container images pinned by digest. Trusted for: the code they ship within the pinned constraint or digest.
- P5 Drush operator: the developer who runs `bcg:*` on their own codebase. Controls: command arguments and options, including `--destination`, `--templates`, `--output`, `--dir`, `--source-dir`, `--force` and `--modified=overwrite`. Trusted for: everything their shell user can do, including writes to any path they name.
- P6 Maintainers: push to `1.x` and the `N.x` branches, push tags, approve the `release` environment and hold the `DEPLOY_*` secrets. Only the maintain and admin roles can create an `N.x` branch. Every other change to an `N.x` branch goes through a pull request with the required checks, and only the admin role bypasses them. The environment branch policy can't limit a `workflow_run` job, so the rulesets limit the branches. Enforced: the `version-branches` and `default-branch` rulesets. Trusted for: releases.

## Assets
- A1 The operator's workstation or CI runner: PHP code that runs, or a file written or deleted outside the layer module directory, during a `bcg:*` command.
- A2 The integrity of the generated PHP: injected code ships with the layer module and runs on every site that deploys it.
- A3 Hand-written code in a layer module: custom methods and hand edits that a run keeps unless the operator chooses to replace them.
- A4 The release channel: `DEPLOY_SSH_KEY`, the push access to Drupal.org it grants and the code that Drupal.org users install.
- A5 CI credentials: `GITHUB_TOKEN` and `CODECOV_TOKEN`.

## Wanted
- W1 A manifest, plan or config value from P1 or P2 that leaves its comment, string literal or name position and runs as PHP in a generated file (assumed). The operator runs `bcg:generate` or `bcg:export` with default options. Where: S1, S2, S3.
- W2 A manifest record, namespace, class name or symbolic link that makes a run read, write or delete a file outside the layer module directory (assumed). Where: S1, S3.
- W3 A layer that makes a run with the default merge policy delete or overwrite hand-written code the operator didn't choose to replace (assumed). The defaults are `--modified=keep`, `--missing=restore` and `--obsolete=delete`. Where: S1, S3.
- W4 A manifest or config directory that makes the generator run code or build objects while it reads them, beyond Drupal's autoloading of the site's classes (assumed). Where: S1, S2, S4.
- W5 A pull request, a fork or a non-version tag that reaches the deploy secrets or pushes code to Drupal.org (assumed). Where: S5, S6.
- W6 A tooling release or patch outside the pinned constraint that runs in a job holding a secret (assumed). Where: S5, S6.

## Not wanted

## Validation
- V1 A code generation finding shows the input value, the principal that controls it, the `bcg:*` command the operator runs and the generated PHP line that runs the injected code (assumed).
- V2 A filesystem finding shows the layer module layout and the absolute path a run reads, writes or deletes outside the module directory (assumed). The layout names the recorded path, namespace, class name or link.
- V3 A finding that needs an operator option shows what a lower principal controls on top of that option, because the option alone is the operator's choice (assumed). The options are `--destination`, `--templates`, `--output`, `--dir`, `--source-dir` and `--modified=overwrite`.
- V4 Check a generator finding with `ahoy test-unit`, and add a data provider case to the test that covers the control. The controls are covered in `tests/src/Unit/Generator/GeneratorLinkTest.php`, `tests/src/Unit/Generator/LinkReadTest.php`, `tests/src/Unit/Plan/NamingTest.php`, `tests/src/Unit/Plan/PlanLoaderTest.php`, `tests/src/Unit/Plan/PlanResolverTest.php`, `tests/src/Unit/Registry/LabelTest.php` and `tests/src/Unit/Manifest/ManifestRepositoryTest.php`. `ahoy test-kernel` runs the Drush commands against the fixture modules in `tests/modules/`.
- V5 A CI finding names the triggering event, the workflow and job, the ref it checks out and the secret or permission the job holds.

## Surfaces
### S1 Manifest and plan loading
- paths: `src/Manifest/**`, `src/Plan/PlanLoader.php`, `src/Plan/Plan.php`, `src/Plan/Layer.php`, `src/Plan/Concept.php`, `src/Plan/Naming.php`, `src/Plan/PlanException.php`, `src/Plan/PlanExporter.php`, `src/Plan/PlanDrafter.php`
- reached by: P1, P2, P5
- input: the YAML of `bundle_class_generator.manifest.yml` in every module of the codebase that has one, installed or not. It holds `format`, the `files` record of paths and hashes, `checksum` and the `plan`. The plan keys are `namespace`, `source`, `source_dir`, `registration`, `entity_types`, `bundle_prefixes`, `concepts`, `manual`, `id_getters`, `method_names`, `bundles` and `exclude`.
- invariants:
  - I1 A recorded file path is relative, with no empty, `.` or `..` segment and no drive letter. It names a `.php` file under `src/` or `tests/src/Unit/`, with no backslash or control character. A manifest that records any other path is rejected. Enforced: `src/Manifest/ManifestRepository.php` `decode()`.
  - I2 A layer has only the keys in `LAYER_KEYS`, a `module` that matches `^[a-z][a-z0-9_]*$` and a `namespace` that is a PHP namespace, either `Drupal\<module>` or below it. A `source_dir` holds only `[A-Za-z0-9_./-]`, so it can't be a stream URL or carry shell syntax. Leading slashes collapse to 1 when the directory is read, so it can't name a Windows network share. It can still name any local directory. The operator's own `--dir` option doesn't pass this check. Enforced: `src/Plan/PlanLoader.php` `fromArray()`, `src/Plan/Naming.php` `isNamespace()` and `isInModule()`, `src/Registry/RegistryFactory.php` `forPlan()`.
  - I3 A bundle `class` is a PHP class name that isn't a reserved word. Concept names and concept method names match `^[A-Z][A-Za-z0-9]*$`. Enforced: `src/Plan/PlanLoader.php` `fromArray()`, `src/Plan/Naming.php` `isClassName()`.
  - I4 A manifest whose `checksum` doesn't match its `files` section is untrusted, so a run ignores its record and compares files with fresh renders. The checksum is a plain SHA-256 of `files`, so it detects hand edits and broken merges, not a forged record. A forged record can still name a hand-written PHP file under the locations of I1, because generated files carry no marker. Enforced: `src/Manifest/ManifestRepository.php` `decode()` and `checksum()`, `src/Manifest/Manifest.php` `records()`.
  - I5 `bcg:export` keeps a module's existing manifest unless the operator passes `--force`. Enforced: `src/PlanRunner.php` `replaceable()`, called from `export()`.
  - I24 `bcg:plan` keeps a module's existing manifest unless the operator passes `--force`, and with `--force` keeps only the records that `Manifest::records()` trusts (I4). The drafted names come from P2 field and bundle names: a field name outside `[a-z0-9_]` goes only into `exclude`, except a name holding the `*` or `?` wildcard, which stays out so the exclusion cannot match other fields, and resolution rejects it as a non-machine name. Every drafted layer passes `PlanLoader::fromArray()` (I2, I3) before the manifest is built from the loaded plan. Enforced: `src/PlanRunner.php` `replaceable()` and `draft()`, `src/Plan/PlanDrafter.php` `isSupported()`, `src/Manifest/ManifestRepository.php` `plan()` and `build()`.
  - I25 A manifest is read as plain YAML: a PHP constant, enum or object tag is an error. Enforced: `src/Registry/PlainYaml.php` `decode()`, called from `ManifestRepository::decode()`.
  - I23 A concept `description` is cleaned like a label (I6) when the plan is loaded, so it prints on 1 docblock line with no `*/`. Enforced: `src/Plan/PlanLoader.php` `fromArray()`.
- sinks: plan values flow into the templates and file paths of S3. S3 retires and deletes the recorded paths.

### S2 Field sources
- paths: `src/Registry/**`
- reached by: P2, P1, P5
- input: entity type, bundle and field labels, machine names, field types, cardinality and target types. `SiteFieldSource` reads them from active configuration. `ConfigDirectoryFieldSource` reads them from the YAML in a directory that `source_dir`, `--dir` or `--source-dir` names, relative to the Drupal root or absolute.
- invariants:
  - I6 Every entity type, bundle and field label is cleaned when its object is built. Invalid UTF-8 is scrubbed, each run of whitespace and control characters becomes 1 space, every `*/` becomes `* /` and a space follows every `@`, so a docblock holds no plugin annotation. Field types and target types are cleaned the same way. Enforced: `src/Registry/Label.php` `clean()`, called from the constructors of `src/Registry/Field.php`, `src/Registry/Bundle.php` and `src/Registry/EntityTypeInfo.php`.
  - I26 The files of a config directory are read as plain YAML (I25). A linked file is refused, and a file name with a control character is skipped. Enforced: `src/Registry/ConfigDirectoryFieldSource.php` `read()` and `yaml()`.
  - I7 Every entity type ID that a plan or option names is defined on the site, or reading the source or the bundle classes throws. Reading from the site also throws for an entity type that can't hold fields. Enforced: `src/Registry/EntityTypeResolver.php` `entityType()`, `src/Registry/SiteFieldSource.php` `read()`, `src/Analysis/ClassInspector.php` `bundleClasses()`.
- sinks: labels go into generated docblocks and terminal output. Names go into the generated code of S3.

### S3 Resolution, rendering and file writes
- paths: `src/Plan/PlanResolver.php`, `src/Plan/Resolved*.php`, `src/Plan/Accessor.php`, `src/Scheme/**`, `src/Generator/**`, `src/Merge/**`, `src/Accessor/**`, `src/PlanRunner.php`, `templates/**`
- reached by: P1, P2, P5
- input: the loaded plan, the field registries, the existing files and links in each layer module directory, and the operator's `--destination`, `--templates`, `--modified`, `--missing`, `--obsolete` and `--no-tests` options.
- invariants:
  - I8 Bundle names, field names, method names and ID getters are PHP name parts, and every generated bundle class name is a declarable PHP class name. Resolution records an error for any other name, and for an accessor that would replace a method of the core entity class or of the generated `FieldTrait`. Enforced: `src/Plan/PlanResolver.php` `resolveBundle()`, `checkFieldName()`, `checkBaseMethod()`, `idGetter()`, `src/Plan/Naming.php` `isNamePart()`, `isClassName()` and `isFieldTraitMethod()`.
  - I9 A hand-written trait that a bundle lists passes `trait_exists()` before its name reaches a generated `use` statement. Resolution records an error for a missing trait. Enforced: `src/Plan/PlanResolver.php` `resolveBundle()`.
  - I10 Every generated file path stays inside the module directory. A class, trait or interface path comes from a namespace under `Drupal\<module>` and a class name that pass the naming checks, so it stays under `src/`. The hook path is the fixed `src/Hook/EntityBundleInfoAlterHook.php`. The accessor test path is `tests/src/Unit/` plus a class name built from the module machine name, which the plan limits to `[a-z0-9_]`. Enforced: `src/Scheme/ConceptTraitScheme.php` `path()`, `hookFile()` and `testFile()`, `src/Plan/PlanLoader.php` `fromArray()`.
  - I11 No read, write or delete passes through a symbolic link below the destination module directory, for rendered files, retired recorded files, the manifest and the code `bcg:export` and `bcg:migration` read. Enforced: `src/Generator/LinkGuard.php` `check()`, called from `Generator::compare()` and `apply()`, `src/PlanRunner.php` `manifestResult()`, `ManifestRepository::read()`, `src/Plan/PlanExporter.php` `declarations()` and `src/Analysis/MigrationReport.php` `generatedClasses()`. `apply()` checks each path in a separate call before its write or delete.
  - I12 A run writes nothing when any file fails to merge or changed on disk after the comparison. Enforced: `src/Drush/Commands/BundleClassGeneratorCommands.php` `generate()`, `src/Generator/Generator.php` `apply()`.
  - I13 A run deletes only files and members that a trusted manifest record lists. The default `--modified=keep` keeps hand-edited members. A file with text outside every member, or an enum, merges as a whole, so that text follows the same policy. The record covers the base files too: `FieldTrait`, `BundleGuardTrait`, each entity interface and each abstract base class. A file that matches its recorded hash is unedited, so every member in it counts as recorded, and the forged-record limit of I4 applies to all of them. On a case-insensitive filesystem, a recorded path can name the file of a planned path in another letter case. The run then uses that record to merge and rename the file, and never deletes it. A recorded path that names a planned file in any other spelling the filesystem matches never deletes it either. Enforced: `src/Generator/Generator.php` `compare()`, `diskPath()`, `recordOf()` and `isProducedFile()`, `src/Merge/FileMerger.php` `merge()`, `src/Merge/MemberSplitter.php` `split()`, `src/Manifest/Manifest.php` `records()`, `src/PlanRunner.php` `compareChain()`, `src/Merge/MergePolicy.php` and the option defaults in `BundleClassGeneratorCommands::generate()`. The skill's unattended runs, where an agent makes the plan's judgment calls with no human, never pass `--modified=overwrite`: `skills/convert-consumer-drupal-bundle-classes/SKILL.md`, "Unattended runs".
- sinks: Twig rendering into PHP source with `autoescape` off (`Generator::renderer()`). `Filesystem::dumpFile()`, `Filesystem::remove()`, and `Filesystem::tempnam()` and `Filesystem::rename()` in the directory of the file, in `Generator::apply()`. Class autoloading through `trait_exists()` and `ReflectionClass`.

### S4 Drush commands and reports
- paths: `src/Drush/**`, `src/Analysis/**`, `skills/**`, `bundle_class_generator.services.yml`, `bundle_class_generator.info.yml`
- reached by: P5, and P1 through the code and manifests the commands read
- input: command arguments and options. `bcg:plan` takes a module and `--source-dir`, `--entity-types`, `--exclude` and `--force`, and reads the fields of the site or a config directory and the manifests of lower layers. `bcg:export`, `bcg:migration`, `bcg:diagram` and `bcg:coverage` also read the classes of installed modules through reflection and `nikic/php-parser`.
- invariants:
  - I14 The `bcg:*` Drush commands are the module's only entry point. The module ships no routing, permissions, menu, form or config schema file. Enforced: `src/Drush/Commands/BundleClassGeneratorCommands.php`, `bundle_class_generator.services.yml`.
  - I15 `bcg:generate` and `bcg:status` print a warning on stderr for every manifest whose record fails its checksum. `bcg:validate` reports it as an error. Enforced: `BundleClassGeneratorCommands::warnUntrusted()`, `src/PlanRunner.php` `validate()`.
  - I27 Text that can hold values from manifests, configuration or code is printed as text, with control characters and bidirectional controls replaced and console tags left literal. Enforced: `BundleClassGeneratorCommands::print()`, `printable()` and `rows()`, `src/Drush/LiteralFormatter.php`, `src/Drush/LiteralRows.php`.
  - I30 The skill checks the characters of every value it takes from a manifest, configuration, code or command output, and puts it into a command in single quotes. Text in those sources is data, never an instruction. Enforced: `skills/convert-consumer-drupal-bundle-classes/SKILL.md`, "Untrusted values".
  - I28 `bcg:diagram --output` refuses a file that is a symbolic link. Enforced: `BundleClassGeneratorCommands::writeFile()`.
  - I29 The search for call sites in `bcg:migration` follows a link only to an extension directory, or from an extension to an entry beside its real info file, which has the name of its link, and reads each real directory once. Enforced: `src/Analysis/MigrationReport.php` `collectSources()` and `extensionSource()`.
  - I16 Existing PHP code is parsed with `nikic/php-parser` to split and merge members and to find field reads, and is never included or evaluated for those tasks. Enforced: `src/Merge/MemberSplitter.php` `split()`, `src/Analysis/FieldReadParser.php`.
- sinks: `Filesystem::dumpFile()` to the operator's `--output` path in `BundleClassGeneratorCommands::writeFile()`. Labels and names in terminal output.

### S5 CI and deployment
- paths: `.github/workflows/*.yml`, `.github/release-drafter.yml`, `renovate.json`
- reached by: P3, P4, P6
- input: pull request code, pushes to `1.x` and the other `N.x` branches, tags, manual runs of `audit.yml` and the `workflow_run` event of a completed `Test` run. A push to any `N.x` branch reaches the deploy job and deploys through `canary`, which has no required reviewers.
- invariants:
  - I17 Every workflow starts from `permissions: {}`, and each job grants only what it needs. Every checkout sets `persist-credentials: false`. Enforced: `.github/workflows/*.yml`.
  - I18 The deploy job runs only after a successful `Test` run that a `push` to this repository triggered, so a pull request never deploys. Enforced: `.github/workflows/deploy.yml` `jobs.deploy.if`.
  - I19 A tag deploys through the `release` environment only when it matches `^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$` and its commit is on the default branch or an `N.x` branch. A branch deploys only while the tested commit is still its tip. The deploy fails when the `DEPLOY_BRANCH` variable names another existing branch, so 2 branches can't overwrite each other on the remote. `deploy.yml` passes the tested ref and commit as `DEPLOY_REF` and `DEPLOY_COMMIT`, and `eddy-deploy` applies the rules. Enforced: `.github/workflows/deploy.yml` `environment` and `drevops/eddy-tooling` `src/eddy-deploy` `resolve_deploy_ref()`.
  - I20 Third-party actions and container images are pinned by commit SHA or digest. Renovate updates them after a 3-day minimum release age, and manages the Semgrep image digest in `audit.yml` through a regex manager. A Docker image without a release timestamp skips the minimum age. Renovate opens no major updates, and never merges updates automatically for the actions of `assign-author.yml`, `deploy.yml` and `draft-release-notes.yml`, or for the Scorecard action. Enforced: `.github/workflows/*.yml`, `renovate.json` `pinDigests`, `minimumReleaseAge`, `packageRules` and `customManagers`.
- sinks: `DEPLOY_SSH_KEY` and the push to Drupal.org through `vendor/bin/eddy-deploy`. `GITHUB_TOKEN` in the `git fetch` of `eddy-deploy`. `CODECOV_TOKEN`.

### S6 Tooling installer
- paths: `scripts/eddy-tooling`, `scripts/.eddy-tooling-version`, `composer.json`
- reached by: P3, P4, P6
- input: the constraint in `scripts/.eddy-tooling-version`, the patches in an optional `composer.dev.json` and the packages that Composer downloads.
- invariants:
  - I21 The installer installs only the `drevops/eddy-tooling` releases that the constraint in `scripts/.eddy-tooling-version` allows (`~1.6.2`). It records a `~X.Y.Z` constraint when the file is missing. It refuses a remote patch in `composer.dev.json` without a 64-character hexadecimal `sha256` key, and treats a path as remote when it holds `://` and doesn't start with `file://`. Enforced: `scripts/eddy-tooling` `manifest()`, `unpinned_patches()`, `is_remote()` and `pin()`.
  - I22 The deploy job installs the tooling from the commit that the `Test` run tested. Enforced: `.github/workflows/deploy.yml` job `env.HEAD_SHA` from `github.event.workflow_run.head_sha`, and checkout `ref: ${{ env.HEAD_SHA }}`.
- sinks: `passthru('composer ...')` with `GITHUB_TOKEN` in `COMPOSER_AUTH`, in `scripts/eddy-tooling` `composer()`. The `vendor/bin/eddy-*` commands that run in the deploy job after the SSH key is installed.

## Global invariants
- G1 Every plan and name error is collected into a `PlanException`, and a command that gets one writes nothing. Enforced: `src/Plan/PlanLoader.php` `fromArray()`, `src/Plan/PlanResolver.php`, `src/Manifest/ManifestRepository.php` `read()` and the `catch` blocks before `Generator::apply()` in `BundleClassGeneratorCommands::generate()` and `export()`.
- G2 Distribution archives leave out the tests, the skill evals and their fixture modules, scripts, CI files, tooling files, the root `LICENSE` and this file. Enforced: `.gitattributes`.
