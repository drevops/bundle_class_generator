# Threat model: Bundle Class Generator
<!-- threat-model-format: 1 -->

## System
Bundle Class Generator (`bundle_class_generator`) is a Drupal 11 module that runs only as Drush commands (`bcg:*`). It reads bundles and fields from the active site or from a config directory, and reads a `bundle_class_generator.manifest.yml` plan in each module that has one. It writes PHP bundle classes, interfaces, traits, a bundle info alter hook and an accessor test into that module's directory.
The module has no routes, forms, permissions, config or web UI. Developers install it with `composer require --dev`, and the generated code never references the module. The module is enabled in local and development environments only, never on a production site (assumed).
The developer commits the generated files to the site's repository, and every environment that deploys that repository runs them (assumed).
Maintainers release the module by pushing a version tag on GitHub. `deploy.yml` then pushes the tag to the `DEPLOY_REMOTE` repository, which is the Drupal.org project repository (assumed).
`tests/`, `scripts/`, `.github/` and the tooling configuration don't run on a site, and `.gitattributes` marks them `export-ignore`. `skills/convert-consumer-drupal-bundle-classes/SKILL.md` ships in the archive as instructions for an AI agent that runs the `bcg:*` commands.

## Principals
- P1 Content-model administrator: a user of the site the developer runs Drush against, who edits bundle and field labels through the field UI or a config import. The developer's site often holds configuration exported from a shared or production site (assumed). Controls: bundle, field and bundle type labels, and through a config import the bundle and field machine names. Trusted for: nothing in the generated code or the terminal output.
- P2 Config directory author: whoever wrote the YAML files in a directory read with `source: dir` or `--source=dir`, such as a contrib theme's `config/install`. These files often come from third-party packages that the developer doesn't review (assumed). Controls: filenames, which become bundle and field machine names, and the `label`, `name`, `type`, `cardinality` and `settings.target_type` values. Trusted for: nothing in the generated code.
- P3 Manifest author: a contributor to the site repository who commits a `bundle_class_generator.manifest.yml` or edits one in a pull request. Reviewers read a manifest change less closely than a PHP change (assumed). Controls: every plan key (`namespace`, `class`, `method_names`, concept names, methods and descriptions, `traits`, `prefixes`, `source_dir`, `registration`) and the `files` records and `checksum`. Trusted for: what the plan generates inside its own module directory, and nothing outside it.
- P4 Developer running Drush: has a shell on the machine. Controls: the module code on disk and every command argument and option, such as `--destination`, `--templates`, `--output`, `--dir`, `--source-dir`, `--force` and `--modified=overwrite`. Trusted for: everything the shell user can do.
- P5 Pull request author on GitHub: anyone who opens a pull request against `main`, forks included. Controls: all code in the pull request, which `test.yml` and `audit.yml` run. Trusted for: nothing. Their runs get a read-only token and no deployment secret.
- P6 Upstream publishers: the `drevops/eddy-tooling` package, GitHub Actions, the Selenium and Semgrep images and the Composer and npm packages that CI resolves without a lock file. The npm dependencies and lock file, and the CSpell, ESLint, Stylelint, PHPCS, PHPStan and Rector configuration, come from `drevops/eddy-tooling`, outside this repository. Controls: code that runs in CI and in the local build. Trusted for: building and testing, within the pins and constraints in S5.
- P7 Maintainers: hold the maintain or admin role on the GitHub repository. Controls: pushes to `main`, version tags, approvals in the `release` environment, and repository secrets and variables. Trusted for: releases and deployment.

## Assets
- A1 Generated PHP in a module directory: code injected into it runs on every site that deploys the module, including production.
- A2 Files outside the module directory that the developer's shell user can write: an overwrite or delete there damages the project, other projects or the developer's account.
- A3 Hand edits in generated files: a wrong merge or retirement destroys custom code that the developer kept on purpose.
- A4 The developer's terminal and the AI agent that reads `bcg:*` output: escape sequences change what the developer reads. Injected text can steer an agent that follows the skill.
- A5 `DEPLOY_SSH_KEY` and the `DEPLOY_REMOTE` repository: push access to the code that every Drupal.org user of the module installs.
- A6 The `GITHUB_TOKEN` scopes that workflows grant: `contents: write` in `draft-release-notes.yml`, and `security-events: write` and `id-token: write` in `audit.yml`.

## Wanted
- W1 A label, machine name or plan value from P1, P2 or P3 reaches a generated PHP file outside a comment, or closes a docblock early. The file then runs code the plan didn't state. Where: S1, S2, S3. Why: generated code ships to production (assumed priority).
- W2 A manifest record, module path, namespace or symbolic link makes `bcg:generate` or `bcg:export` read, write or delete a file outside the module directory or outside `<destination>/<module>`. Where: S2, S3. Why: a reviewed YAML edit becomes a write anywhere the developer can write (assumed priority).
- W3 The merge deletes or overwrites hand-written code that the chosen policy keeps. Examples are an edited member under the default `--modified=keep` and a file that the manifest doesn't record. Where: S3. Why: custom code disappears without a warning (assumed priority).
- W4 Control characters or terminal escape sequences from P1 or P2 reach Drush output, or text in a label reads as an instruction to the agent that runs the skill. Where: S1, S4. Why: the output feeds a person and an AI agent (assumed priority).
- W5 A pull request, a fork, a non-version tag or a tag off the default branch reaches the deploy step with `DEPLOY_SSH_KEY`, or a version tag deploys outside the `release` environment. Where: S5. Why: the deploy step publishes code to Drupal.org (assumed priority).
- W6 CI or the build runs third-party code outside its pin or constraint, such as an unpinned action, an npm install script or a tooling release outside `scripts/.eddy-tooling-version`. Where: S5. Why: that code runs next to the deployment secrets (assumed priority).

## Not wanted

## Validation
- V1 A code generation finding names the input value, the principal that controls it and the rendered line where the value runs as PHP or breaks the file's structure.
- V2 A file-system finding names the manifest value, field source value or command option, and the absolute path read, written or deleted outside the module directory. It shows how the path passes `ManifestRepository::decode`, `ConceptTraitScheme::path` and `Generator::checkLinks`.
- V3 A finding whose only input is a P4 command-line option or path shows how P1, P2, P3 or P5 sets that value.
- V4 A CI finding names the workflow file, the triggering event, the principal that can cause the event and the secret or write permission it reaches.
- V5 To check a finding, run `scripts/eddy-tooling` and `vendor/bin/eddy-assemble` from the repository root. Then run `php -d pcov.directory=.. vendor/bin/phpunit --testsuite unit` or `--testsuite kernel` inside `build/`. The tests for the S1-S3 controls are `GeneratorLinkTest`, `LabelTest`, `NamingTest`, `PlanResolverTest`, `PlanLoaderTest` and `ManifestRepositoryTest` under `tests/src/Unit/`, and the command tests are in `tests/src/Kernel/CommandsTest.php`.

## Surfaces
### S1 Field sources
- paths: `src/Registry/**`
- reached by: P1, P2, P4
- input: bundle, field and bundle type labels from the active site (`SiteFieldSource`, `EntityTypeResolver`). Filenames and YAML values from a config directory (`ConfigDirectoryFieldSource`), whose path P4 passes with `--dir` or P3 sets with `source_dir`, absolute or relative to the Drupal root (`RegistryFactory::directorySource`).
- invariants:
  - I1 Every bundle, field and entity type label passes `Label::clean` in its value object's constructor. Each run of whitespace and `\p{C}` characters becomes 1 space, and `*/` becomes `* /`. Enforced: `src/Registry/Label.php` `Label::clean`, called from the constructors in `src/Registry/Bundle.php`, `src/Registry/Field.php` and `src/Registry/EntityTypeInfo.php`.
  - I2 A config directory is listed with `scandir()`, and only filenames that match `<prefix>.<segment>.yml` with no dot inside a segment are read. Each file is parsed with `Drupal\Component\Serialization\Yaml::decode` and never included or run as code. Enforced: `src/Registry/ConfigDirectoryFieldSource.php` `matching`, `yaml`.
- sinks: generated docblocks (through S3), and `bcg:fields` and `bcg:coverage` table and JSON output.

### S2 Manifests and plans
- paths: `src/Manifest/**`, `src/Plan/**`
- reached by: P3, P4
- input: the YAML of each `bundle_class_generator.manifest.yml` in an enabled module (`ManifestRepository::read`), and the settings that P4 passes to `bcg:export`.
- invariants:
  - I3 Every path in a manifest's `files` section is relative, with no drive letter and no empty, `.` or `..` segment. A manifest with any other path fails to load. Enforced: `src/Manifest/ManifestRepository.php` `decode`.
  - I4 A `files` section whose `checksum` doesn't match is untrusted. The run ignores its records, so it retires and deletes nothing, and Drush prints a warning. The checksum is a SHA-256 prefix with no secret key, so it detects an accidental edit and can't detect a forged one. Enforced: `ManifestRepository::decode`, `src/Manifest/Manifest.php` `records`, `BundleClassGeneratorCommands::warnUntrusted`.
  - I5 A layer's `module` matches `^[a-z][a-z0-9_]*$`, each `class` override is a PHP class name that isn't a reserved word, and `namespace` is a PHP namespace. Enforced: `src/Plan/PlanLoader.php` `fromArray`, `src/Plan/Naming.php` `isClassName`, `isNamespace`.
  - I6 Every bundle name, field name, method name, ID getter and resulting class name is a valid PHP name part or class name. Otherwise the plan fails to resolve and nothing renders. Enforced: `src/Plan/PlanResolver.php` `resolveBundle`, `checkFieldName`, `idGetter`; `src/Plan/Naming.php` `isNamePart`, `isClassName`.
- sinks: generated identifiers and paths (through S3), and the set of recorded files that a run may delete.

### S3 Code generation, merge and file writes
- paths: `src/Generator/**`, `src/Scheme/**`, `src/Merge/**`, `src/PlanRunner.php`, `templates/**`
- reached by: P1, P2 and P3 through S1 and S2. P4 through `--destination`, `--templates`, `--modified`, `--missing`, `--obsolete` and `--force`.
- input: the resolved plan, cleaned labels, concept descriptions, the files on disk, the recorded hashes and an optional template directory that takes precedence over `templates/`.
- invariants:
  - I7 Each generated class path joins `src/`, the namespace segments under `Drupal\<module>` and `<Name>.php`. Every segment is a PHP name. A namespace outside the module's root namespace is refused. Enforced: `src/Scheme/ConceptTraitScheme.php` `path`.
  - I8 No path under a module directory that a run reads, writes or deletes for a rendered or retired file passes through a symbolic link. A link to the module directory itself is allowed. Enforced: `src/Generator/Generator.php` `checkLinks`, called from `compare`.
  - I9 `apply` writes nothing when any file it would change no longer holds the content that `compare` read. Enforced: `Generator::apply`.
  - I10 A run retires only files that the trusted manifest records. It deletes one only when its hash still matches the record, or when the policy overwrites edits. Enforced: `src/PlanRunner.php` `compareChain`, `src/Merge/FileMerger.php` `retire`, `src/Merge/MergePolicy.php`.
  - I11 Labels and concept descriptions render only inside docblock comments, and every other template variable is an identifier that I5-I7 checked. Enforced: `templates/**`, `ConceptTraitScheme::accessorVariables`.
- sinks: `Filesystem::dumpFile` and `Filesystem::remove` in `Generator::apply`, the manifest write that `PlanRunner::manifestResult` prepares, and Twig rendering with autoescape off in `Generator::renderer`.

### S4 Drush commands and code analysis
- paths: `src/Drush/**`, `src/Analysis/**`, `bundle_class_generator.services.yml`, `skills/**`
- reached by: P4 directly. P1, P2 and P3 through the data that the commands print.
- input: command arguments and options, and the PHP source of enabled modules, which `bcg:migration`, `bcg:diagram` and `bcg:export` read through reflection and `nikic/php-parser`.
- invariants:
  - I12 The module's only entry points are the Drush commands in `BundleClassGeneratorCommands`. It defines no route, permission, form, controller or config schema. Enforced: `src/Drush/Commands/BundleClassGeneratorCommands.php`, `bundle_class_generator.services.yml`.
  - I13 Analysis parses module source with `nikic/php-parser` and reflects on classes the autoloader already finds. No code in `src/` includes a file by path, evaluates code or runs a shell command. Enforced: `src/Analysis/FieldReadParser.php`, `src/Analysis/ClassInspector.php`, `src/Analysis/MigrationReport.php`.
  - I14 A `PlanException`, an `IOException` or an invalid option ends `bcg:generate` and `bcg:export` with an `[error]` line and exit code 1 before `apply` runs. Enforced: `BundleClassGeneratorCommands::generate`, `export`, `failure`.
- sinks: terminal and JSON output, and `BundleClassGeneratorCommands::writeFile` for `bcg:diagram --output`.

### S5 CI, release and tooling pipeline
- paths: `.github/**`, `scripts/**`, `renovate.json`, `composer.json`, `.gitattributes`
- reached by: P5, P6, P7
- input: pull request code, pushes to `main`, pushed tags and the upstream packages, actions and images that CI pulls.
- invariants:
  - I15 Every workflow sets `permissions: {}` at the top and grants each job only the permissions it lists. Every checkout sets `persist-credentials: false`. Enforced: `.github/workflows/*.yml`.
  - I16 The deploy job runs only after `Test` succeeds on a `push` event whose head repository is this repository, so no pull request run reaches `DEPLOY_SSH_KEY`. Enforced: `.github/workflows/deploy.yml` job `if`.
  - I17 A version-tag deployment runs in the `release` environment, so it waits for that environment's required reviewers. The default branch and `.x` branches deploy without a review, and pushes to any other branch take the `release` environment too. Enforced: `deploy.yml` `environment` expression. The required reviewers and the `tags` ruleset live in the repository settings (assumed).
  - I18 The deploy script deploys a tag only when the tag points at the triggering commit, matches `^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$` and is an ancestor of the default branch. It deploys a branch only while the commit is still the branch tip. Enforced: `deploy.yml` step `Deploy to Remote`.
  - I19 Every third-party action is pinned by commit SHA, and the Selenium and Semgrep images by digest. Renovate keeps the digests pinned and waits 3 days after each release. Enforced: `.github/workflows/*.yml`, `renovate.json` `pinDigests`, `minimumReleaseAge`.
  - I20 `scripts/eddy-tooling` installs `drevops/eddy-tooling` within the constraint in `scripts/.eddy-tooling-version`, committed as `~1.4.0`. When that file is missing, the script installs the newest stable release (`*`) and writes the file. A `composer.dev.json` is optional and only declares patches for the package. Enforced: `scripts/eddy-tooling` `manifest`, `pin`.
  - I21 The build runs `npm ci` with `--ignore-scripts`, so package install scripts stay off. The repository holds no `package-lock.json` or `.npmrc`, so this control lives only in the tooling. Enforced: `assets/.npmrc` and `eddy-assemble` in the `drevops/eddy-tooling` package, outside this repository (assumed).
- sinks: the push to `DEPLOY_REMOTE` with `DEPLOY_SSH_KEY`, the draft release that `draft-release-notes.yml` writes, and the code scanning uploads in `audit.yml`.

## Global invariants
- G1 Generated code never references the generator, so a site runs the generated classes without the module enabled. Enforced: `templates/**`.
- G2 Every file write or delete that a manifest drives goes through `Generator::compare` and then `Generator::apply`. Enforced: `BundleClassGeneratorCommands::generate`, `export`, `src/PlanRunner.php` `compare`, `export`.
