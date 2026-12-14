# AGENTS.md

This file provides guidance to AI agents when working with code in this repository.

## Overview

Bundle Class Generator (`bundle_class_generator`) is a Drupal module. The project provides a complete development environment with CI configuration, testing setup, and deployment automation for publishing to Drupal.org.

## Development Commands

**HARD RULE - run each tool exactly as `CONTRIBUTING.md` shows.** This project has no command wrapper, so the commands below run directly. Most tools run from `build/`, which holds the config, plugins, and environment that CI uses, so a raw invocation from the repository root silently diverges from CI - it can pass locally while CI fails (or vice versa), or crash outright when a relative path resolves against the wrong directory.

**HARD RULE - never modify `scripts/eddy-tooling`.** It comes from Eddy as-is, and a scaffold update replaces it with the release's copy. To change what a tooling command does, declare a patch for the `drevops/eddy-tooling` package in a `composer.dev.json` in the project root. To hold the project on other tooling releases, change the constraint in `scripts/.eddy-tooling-version`, which the first run of `scripts/eddy-tooling` writes, and commit the file.

### Build and Environment Management

- `scripts/eddy-tooling` - Install the tooling commands into `vendor/bin/`. Run it before the commands below
- `vendor/bin/eddy-assemble` - Assemble codebase with dependencies
- `vendor/bin/eddy-start` - Start PHP development server
- `vendor/bin/eddy-stop` - Stop development server
- `vendor/bin/eddy-provision` - Install/provision Drupal site

### Code Quality

Run the linters and the tests with the commands that `CONTRIBUTING.md` lists.

### Drupal Commands

- `build/vendor/bin/drush -l "$(vendor/bin/eddy-info site-url)" <command>` - Run Drush commands
- `vendor/bin/eddy-login` - Get one-time login link

### Diagnostics

- `vendor/bin/eddy-info` - Print a read-only summary of PHP/Drupal/Composer/Drush/Node/npm and tooling versions, webserver host/port (with source), site URL, XDebug state, WebDriver port, build directory, database path, active profile and the tooling files that the project commits or `assemble` generates.

## Project Structure

**Key Directories:**
- `src/` - Extension source code: the plan, registry, generator, merge and analysis services, and the Drush commands in `src/Drush/Commands/`
- `templates/` - Twig templates the generator renders into PHP files
- `tests/src/` - PHPUnit tests (Unit/, Kernel/)
- `tests/fixtures/`, `tests/modules/`, `tests/src/Unit/Fixtures/` - Fixture config, test modules and fixture code the tests read
- `docs/` - Module documentation: the manifest reference and the maintenance workflows
- `skills/` - The AI agent skill that drives the Drush commands
- `build/` - Assembled Drupal codebase (symlinked extension)
- `vendor/` - The installed `drevops/eddy-tooling` package, whose commands (`vendor/bin/eddy-*`) assemble, start, provision and deploy the extension. Not committed and not part of the extension
- `scripts/eddy-tooling` - Installs the tooling package into `vendor/`, from the releases that the constraint in `scripts/.eddy-tooling-version` allows, and records the newest release there when the file is missing. CI runs it before the tooling commands
- `scripts/` - Custom lifecycle hooks: post-assemble (`assemble-*.sh`), post-provision (`provision-*.sh`), post-start (`start-*.sh`), and pre-stop (`stop-*.sh`). Run automatically during each phase in lexicographic order; non-zero exit aborts the parent. Excluded from distribution archives via `.gitattributes`

## Architecture

- **Drush-only tool**: The module has no UI, routes or configuration. The `bcg:*` Drush commands in `src/Drush/Commands/` are its only entry point
- **Autowired services**: Every service in `bundle_class_generator.services.yml` is autowired. Most are also aliased by their class; `EntityTypeResolver` is aliased by its interface and `SiteFieldSource` is injected by service ID
- **Plan-driven generation**: Each layer module holds a `bundle_class_generator.manifest.yml` with its plan and the hashes of the files the generator wrote, as `docs/manifest.md` describes
- **PHP 8.3**: The module and the code it generates support PHP 8.3, which the tooling's PHPCompatibility check enforces. Wrap a `new` expression in parentheses before accessing a member, and avoid functions added in PHP 8.4

## Environment Variables

- `DRUPAL_VERSION` - Target Drupal version (e.g., `10`, `11`, `11@alpha`, `12@beta`). Defaults to the highest major in the `core_version_requirement` of the `.info.yml` file that has a stable release
- `WEBSERVER_HOST` - Development server host (default: localhost)
- `WEBSERVER_PORT` - Development server port. Auto-discovered from range 8000-8099 and written to `.env` if not already set
- `WEBDRIVER_BACKEND` - FunctionalJavascript WebDriver backend: `chromedriver` (default, drives the locally installed Chrome with no Docker) or `selenium` (Docker container)
- `WEBDRIVER_PORT` - Port for the WebDriver endpoint (both backends). Auto-discovered from 4444 and written to `.env` if not already set, so several projects can run FunctionalJavascript tests simultaneously. The endpoint in `phpunit.xml` is the default for port 4444; tests reach the resolved port because the FunctionalJavascript base class rewrites the port in `MINK_DRIVER_ARGS_WEBDRIVER` from this variable, so FunctionalJavascript tests must extend that base class (or export their own `MINK_DRIVER_ARGS_WEBDRIVER`)
- `WEBDRIVER_HOST` - Address the FunctionalJavascript browser uses to reach the PHP webserver. Defaults to `localhost` with `chromedriver`, and to `host.docker.internal` (macOS) or `172.17.0.1` (other systems) with `selenium`
- `WEBSERVER_WAIT_TIMEOUT` - Seconds that `start` waits for the development server to accept connections (default: 5)
- `DRUPAL_PROFILE` - Install profile that `provision` installs the site from (default: `standard`)
- `XDEBUG` - Set to `1` to start the development server with XDebug step-debugging
- `CLOUDFLARE_TUNNEL` - Set to `1` to expose the development server through a public Cloudflare quick tunnel. `start` writes the tunnel URL to `.env` as `TUNNEL_URL`
- `GITHUB_TOKEN` - GitHub API token to avoid rate limits
- `DEBUG` - Set to `1` to stream the full output of the underlying commands (Composer, npm, Drush). By default this output is suppressed and shown only when a command fails

## Development Workflow

1. Build environment: `scripts/eddy-tooling`, then `vendor/bin/eddy-assemble`, `vendor/bin/eddy-start` and `vendor/bin/eddy-provision`
2. Develop Bundle Class Generator code in `src/`
3. Check standards: run the linters that `CONTRIBUTING.md` lists
4. Run tests: run the tests that `CONTRIBUTING.md` lists
5. Access site at the URL that `vendor/bin/eddy-info site-url` prints

## Code Quality Tools

The `drevops/eddy-tooling` package supplies the configuration file of each tool, and `assemble` copies it into `build/`. A file in the project root replaces the tooling's copy as a whole.

To change a file, run `vendor/bin/eddy-eject <file>` to copy the tooling's version into the project root, edit the copy, then run `assemble` again. `vendor/bin/eddy-info` lists the files that the project commits and the files that `assemble` generates.

- **CSpell**: Spell checking across the codebase (project words in `.cspell-project-words.txt`, which the tooling supplies until the project ejects it)
- **PHPCS**: Drupal, DrupalPractice, DrevOps and PHPCompatibility standards
- **PHPStan**: Static analysis with Drupal extensions (baseline at `phpstan-baseline.neon`)
- **Rector**: Automated refactoring and deprecation fixes
- **Twig CS Fixer**: Twig template formatting
- **ESLint**: JavaScript linting with Prettier formatting
- **Stylelint**: CSS linting

## CI/CD Support

- **GitHub Actions**: `.github/workflows/test.yml` and deployment
- **Matrix testing**:
  - Drupal 11 on PHP 8.3-8.5
- **Automated deployment**: Mirror to Drupal.org after CI passes, for branches and for version tags on the default branch
- **Code scanning**: `.github/workflows/audit.yml` uploads OpenSSF Scorecard, CodeQL and Semgrep results to code scanning
- **Release notes**: `.github/workflows/draft-release-notes.yml` keeps a draft release with the merged pull requests, through Release Drafter (config at `.github/release-drafter.yml`)
- **Pull request assignment**: `.github/workflows/assign-author.yml` assigns each pull request without an assignee to its author
- **Pull request template**: `.github/PULL_REQUEST_TEMPLATE.md` prefills the description of a new pull request
- **Workflow permissions**: Every workflow starts from `permissions: {}` and grants each job only what it needs
- **Releases**: `RELEASING.md` describes the release flow and `SECURITY.md` the security policy

## Important Notes

- The `build/` directory contains the assembled Drupal site
- Extension files are symlinked from root into `build/web/modules/custom/`
- `assemble` links each top-level file and directory of the project on its own, apart from `build/`, `vendor/` and names that start with a dot, so a top-level entry added after the build, such as a new `components/` or `templates/` directory, stays invisible to Drupal until `assemble`, `start` and `provision` run again. `assemble` replaces `build/`, including the site's `settings.php`, so `provision` reinstalls the site in a fresh database
- SQLite database created in `build/site_bundle_class_generator.sqlite`, so `assemble` and `reset` remove it with the build
- The PHP and JavaScript quality tools run from within the `build/` directory
- CSpell runs from the project root

## Updating the scaffold

When the user asks to update this project's scaffold (e.g. "update scaffold" or "update Eddy"), fetch the update skill from GitHub into the local `.claude/skills/` directory, then invoke it:

1. Create the target directory if it does not exist:

   ```bash
   mkdir -p .claude/skills/update-consumer-eddy
   ```

2. Download the skill:

   ```bash
   curl -fsSL -o .claude/skills/update-consumer-eddy/SKILL.md \
     https://raw.githubusercontent.com/drevops/eddy/main/.eddy/skills/update-consumer-eddy/SKILL.md
   ```

3. Invoke the `update-consumer-eddy` skill and follow its steps.

The skill directory is git-ignored - it is fetched on demand and not committed to the project.

## Drupal.org project page

When the user asks to update the extension's Drupal.org project page (e.g. "update the Drupal.org project page"), fetch the skill and its converter script from GitHub into the local `.claude/skills/` directory, then invoke it:

1. Create the target directory if it does not exist:

   ```bash
   mkdir -p .claude/skills/convert-drupal-project-page/scripts
   ```

2. Download the skill and its converter script:

   ```bash
   curl -fsSL -o .claude/skills/convert-drupal-project-page/SKILL.md \
     https://raw.githubusercontent.com/drevops/eddy/main/.eddy/skills/convert-drupal-project-page/SKILL.md
   curl -fsSL -o .claude/skills/convert-drupal-project-page/scripts/convert-drupal-project-page.php \
     https://raw.githubusercontent.com/drevops/eddy/main/.eddy/skills/convert-drupal-project-page/scripts/convert-drupal-project-page.php
   ```

3. Invoke the `convert-drupal-project-page` skill and follow its steps. It writes the page body to `.logs/project-page.html` for you to paste into the project's description on Drupal.org.

The skill directory is git-ignored - it is fetched on demand and not committed to the project.
