# Contributing

This guide is for developers working on this extension. Follow it to build a local Drupal site with the extension, check the coding standards and run the tests.

## Local development

1. Install the following tools:
   - PHP with SQLite support, in the version that your Drupal major needs. The build defaults to the newest major in this list, as [Drupal versions](#drupal-versions) describes:
     - PHP 8.4 or newer for Drupal 11
   - Composer
   - Node.js 22.22.2 or later with npm, for the JavaScript tools that the build installs
2. Clone this repository.
3. Build the site:

   ```bash
   scripts/eddy-tooling          # Install the tooling
   vendor/bin/eddy-assemble      # Assemble the codebase
   vendor/bin/eddy-start         # Start the PHP server
   vendor/bin/eddy-provision     # Provision the Drupal website
   ```

   The build ends by printing the site URL and a one-time login link.

## Building website

The build runs in 3 stages: it assembles the codebase, starts the PHP server and provisions a Drupal site with this extension enabled. The [`drevops/eddy-tooling`](https://github.com/drevops/eddy-tooling) package provides a command for each stage. `scripts/eddy-tooling` installs that package into `vendor/`. CI runs the same commands to build and test this extension.

Never modify `scripts/eddy-tooling`, by hand or with AI. It comes from Eddy. A scaffold update replaces it with the copy from the new release. To change what a tooling command does, declare a patch for the package, as [Patching dependencies](#patching-dependencies) shows.

`scripts/eddy-tooling` installs the newest release that the constraint in `scripts/.eddy-tooling-version` allows. When the file is missing, it installs the newest release and records its constraint there, such as `~1.4.0`. Commit the file, or every fresh checkout and CI run installs the newest release on its own. Each scaffold update refreshes the constraint to the newest release. To hold the extension on other releases, change the line and commit the file. The script runs Composer again only in these cases:

- The constraint changes.
- The patches declared for the package change, or a local patch file changes.
- A command of the package is missing from `vendor/bin`.

To pick up a newer release that the constraint allows, remove `vendor/` and build again.

The assembled codebase goes in the `build` directory, with the extension's files symlinked into the Drupal site. Before the assemble command replaces an earlier build, it stops the PHP server that serves that build.

To reinstall the Drupal site without assembling the codebase again, run `vendor/bin/eddy-provision` on its own.

`vendor/bin/eddy-info` prints a read-only summary of the environment, such as the PHP, Drupal and Drush versions, the site URL and the database path. `vendor/bin/eddy-login` prints a new one-time login link.

### Drupal versions

The `DRUPAL_VERSION` variable sets the Drupal version that the build assembles. The build takes the first of these sources that holds a value, and an empty value counts as unset:

1. `DRUPAL_VERSION` in your shell, such as a prefix to the build command.
2. A `DRUPAL_VERSION` line in the `.env` file of the project root.
3. The newest Drupal major in the `core_version_requirement` of the `.info.yml` file that has a stable release. When none of them has one, the build takes the lowest.

To build another Drupal version for 1 run, set `DRUPAL_VERSION` when you run the build:

```bash
# Newest stable Drupal 11 release.
DRUPAL_VERSION=11 vendor/bin/eddy-assemble

# Newest Drupal 11.4.x patch release.
DRUPAL_VERSION=11.4.0 vendor/bin/eddy-assemble

# Newest Drupal 11 beta, release candidate or stable release.
DRUPAL_VERSION=11@beta vendor/bin/eddy-assemble

# Newest stable Drupal 12 release, or newest pre-release if none.
DRUPAL_VERSION=12 vendor/bin/eddy-assemble

# After any of them, start the server and install the site.
vendor/bin/eddy-start
vendor/bin/eddy-provision
```

To keep a version for every build, add a line such as `DRUPAL_VERSION=11` to `.env`. Use it to build an older major on a PHP version that the default major doesn't support.

The build pins Drupal core to the newest release that matches `DRUPAL_VERSION` and prints that release. A version without a stable release resolves to its newest pre-release.

The build resolves its dependencies for 1 PHP version: the `config.platform.php` of `composer.dev.json` or `composer.json` when either sets one, and the PHP that runs the build otherwise. A `config.platform.php` in your global Composer configuration doesn't apply. Before the build changes anything, it checks that PHP version and the PHP that runs the build against the requirement of the Drupal release. When either doesn't meet the requirement, the build stops and names the PHP version that the release requires.

Every other dependency installs its most stable release that supports that core and that PHP version. It installs a pre-release or a development branch only when no stable release fits. The build output lists every dependency from a development branch.

### Patching dependencies

The build installs [`cweagans/composer-patches`](https://github.com/cweagans/composer-patches) 2.x and applies the patches declared in the `patches` section of `composer.json`, or of a `composer.dev.json` in the project root. Keep local patch files in the `patches` directory and reference them by their path:

```json
"extra": {
    "patches": {
        "drupal/core": {
            "Describe what the patch fixes": "patches/core-fix.patch"
        }
    }
}
```

A patch that no longer applies fails the build. `scripts/eddy-tooling` applies the patches declared for `drevops/eddy-tooling` when it installs the tooling into `vendor/`, so those patches stay out of the build.

`composer.json` ships with the extension, so a site that installs the extension with composer-patches 2.x applies the patches declared there too. That site has no `patches/` directory, so reference each patch in `composer.json` by a public URL.

### Providing `GITHUB_TOKEN`

To avoid GitHub API rate limits, set the `GITHUB_TOKEN` environment variable to a GitHub personal access token. The build passes the token to its own Composer commands through `COMPOSER_AUTH` and leaves your global Composer configuration as it is.

When `COMPOSER_AUTH` is already set, in your shell or in `.env`, the build uses it as it is and leaves `GITHUB_TOKEN` out. If that `COMPOSER_AUTH` holds no GitHub credentials, add the token to it as `{"github-oauth": {"github.com": "<token>"}}`, or remove it from both your shell and `.env`.

### Provisioning the website

The provision command installs a Drupal site from the `standard` profile. It enables the extension and every `drupal/*` module and theme in the `suggest` section of `composer.json`. To install from another profile, set the `DRUPAL_PROFILE` environment variable.

The start command serves the site on `localhost` and prints its URL. To serve the site on another host name, set the `WEBSERVER_HOST` environment variable.

The start command resolves the port, `WEBSERVER_PORT`, in this order:

1. **`WEBSERVER_PORT` exported in the shell** - used as is. For a one-off run, prefix a command with `WEBSERVER_PORT=9000`.
2. **A `WEBSERVER_PORT` line in the `.env` file of the project root** - used as is. The start command leaves the line unchanged, so the `start`, `stop`, `provision`, `drush` and `login` commands all use the same port.
3. **Neither** - the start command finds the first free port from 8000 to 8099 and writes it to `.env` as `WEBSERVER_PORT=NNNN`.

The stop command looks for the server on the port that this order resolves. To have the start command pick a new port in place of the one in `.env`:

1. Run the stop command while `.env` still names the old port.
2. Delete the `WEBSERVER_PORT` line from `.env`.
3. Run the start command again.

The assemble, start and stop commands stop only the webserver that serves the `build/web` directory of this project. Another process on the port keeps running, such as the server of another project that recorded the same port. In that case, the start command fails and names the process. Stop that process, or set `WEBSERVER_PORT` in `.env` to a free port.

The site's database is the SQLite file `build/site_bundle_class_generator.sqlite`. To browse its tables, open the file in [DB Browser for SQLite](https://sqlitebrowser.org/).

### Step-debugging with XDebug

The development server can run with [XDebug](https://xdebug.org/docs/install) step-debugging. Install the XDebug PHP extension on your host first, so that `php -v` prints `with Xdebug`. Then restart the server with XDebug turned on or off:

```bash
XDEBUG=1 vendor/bin/eddy-start    # restart with XDebug enabled
vendor/bin/eddy-start             # restart without XDebug
```

The XDebug settings apply only to the development server, so the tests still collect code coverage with [pcov](https://github.com/krakjoe/pcov).

With XDebug on, every request starts a debug session, so a browser extension that sets the XDebug trigger has no effect. To skip debugging, stop listening in your IDE.

## Coding standards

The following tools check the codebase. The `drevops/eddy-tooling` package supplies the configuration file of each tool and copies it into the build. A file in the project root replaces the tooling's copy as a whole:
- PHPCS checks PHP code against the `Drupal`, `DrupalPractice`, `DrevOps` and `PHPCompatibility` standards.
- PHPStan analyzes PHP code statically.
- Drupal Rector finds deprecated PHP code and fixes it.
- Twig CS Fixer checks Twig templates.
- ESLint checks JavaScript code.
- Stylelint checks CSS code.
- CSpell checks the spelling.

To change a configuration file, copy the tooling's version into the project root, edit the copy, then run the build again:

```bash
vendor/bin/eddy-eject phpcs.xml    # Copy the tooling's phpcs.xml into the project root
vendor/bin/eddy-info               # List the committed files and the generated files
```

To run every check:

```bash
cd build
vendor/bin/phpcs
vendor/bin/phpstan
vendor/bin/rector --clear-cache --dry-run
vendor/bin/twig-cs-fixer
npm run lint-js
npm run lint-css
cd ..
vendor/bin/eddy-lint-spell
```

### Fixing coding standards issues

To fix the issues that have an automatic fix, run the fixers:

```bash
cd build
vendor/bin/rector --clear-cache
vendor/bin/phpcbf
vendor/bin/twig-cs-fixer --no-cache --fix
npm run lint-fix-js
npm run lint-fix-css
cd ..
```

### PHPStan baseline

`phpstan-baseline.neon` in the project root lists the errors that PHPStan ignores. `phpstan.neon` includes it, and Drupal.org GitLab CI reads the same file, so both ignore the same errors.

To write every error that PHPStan reports into the baseline, assemble the codebase, then run:

```bash
vendor/bin/eddy-phpstan-baseline
```

Run the command again after you fix an error, so the baseline drops it. Commit `phpstan-baseline.neon`.

## Testing

To run every test:

```bash
vendor/bin/eddy-browser-start
export WEBDRIVER_PORT="$(vendor/bin/eddy-info webdriver-port)"
export WEBDRIVER_BACKEND="$(vendor/bin/eddy-info webdriver-backend)"
export WEBDRIVER_HOST="$(vendor/bin/eddy-info webdriver-host)"
export WEBSERVER_PORT="$(vendor/bin/eddy-info webserver-port)"
webserver_host="$(vendor/bin/eddy-info webserver-host)"
if [ "$webserver_host" = "0.0.0.0" ]; then webserver_host=127.0.0.1; fi
export SIMPLETEST_BASE_URL="http://${webserver_host}:${WEBSERVER_PORT}"
export BROWSERTEST_OUTPUT_DIRECTORY="$PWD/.logs/browser_output"
cd build
php -d pcov.directory=.. vendor/bin/phpunit
npm test
cd ..
```

The PHPUnit tests live in the `tests/src` directory. The tooling places its `phpunit.xml` in the build to configure PHPUnit to run the tests. It uses Drupal core's bootstrap file, `web/core/tests/bootstrap.php`, to boot Drupal before the tests run. A PHPUnit configuration file that you commit to the project root replaces the tooling's copy of the same name.

To run 1 test suite:

```bash
export WEBSERVER_PORT="$(vendor/bin/eddy-info webserver-port)"
webserver_host="$(vendor/bin/eddy-info webserver-host)"
if [ "$webserver_host" = "0.0.0.0" ]; then webserver_host=127.0.0.1; fi
export SIMPLETEST_BASE_URL="http://${webserver_host}:${WEBSERVER_PORT}"
export BROWSERTEST_OUTPUT_DIRECTORY="$PWD/.logs/browser_output"
cd build
php -d pcov.directory=.. vendor/bin/phpunit --testsuite unit
php -d pcov.directory=.. vendor/bin/phpunit --testsuite kernel
php -d pcov.directory=.. vendor/bin/phpunit --testsuite functional
```

### Running FunctionalJavascript tests

FunctionalJavascript tests drive a real browser through WebDriver. By default, they use the Google Chrome installed on your machine, with a matching `chromedriver` that the first run downloads.

To run the FunctionalJavascript tests with Chrome:

```bash
vendor/bin/eddy-start
vendor/bin/eddy-provision
vendor/bin/eddy-browser-start
export WEBDRIVER_PORT="$(vendor/bin/eddy-info webdriver-port)"
export WEBDRIVER_BACKEND="$(vendor/bin/eddy-info webdriver-backend)"
export WEBDRIVER_HOST="$(vendor/bin/eddy-info webdriver-host)"
export WEBSERVER_PORT="$(vendor/bin/eddy-info webserver-port)"
webserver_host="$(vendor/bin/eddy-info webserver-host)"
if [ "$webserver_host" = "0.0.0.0" ]; then webserver_host=127.0.0.1; fi
export SIMPLETEST_BASE_URL="http://${webserver_host}:${WEBSERVER_PORT}"
export BROWSERTEST_OUTPUT_DIRECTORY="$PWD/.logs/browser_output"
cd build
php -d pcov.directory=.. vendor/bin/phpunit --testsuite functional-javascript
cd ..
vendor/bin/eddy-browser-stop
```

To run the browser in a Selenium container, start Docker and set `WEBDRIVER_BACKEND=selenium`. The container can't reach the `localhost` of your host, so start the webserver on all interfaces with `WEBSERVER_HOST=0.0.0.0`. Other machines on your network can then open the site too, so the last command stops the webserver:

```bash
WEBSERVER_HOST=0.0.0.0 vendor/bin/eddy-start
vendor/bin/eddy-provision
WEBDRIVER_BACKEND=selenium vendor/bin/eddy-browser-start
export WEBDRIVER_PORT="$(vendor/bin/eddy-info webdriver-port)"
export WEBDRIVER_HOST="$(vendor/bin/eddy-info webdriver-host)"
export WEBSERVER_PORT="$(vendor/bin/eddy-info webserver-port)"
webserver_host="$(vendor/bin/eddy-info webserver-host)"
if [ "$webserver_host" = "0.0.0.0" ]; then webserver_host=127.0.0.1; fi
export SIMPLETEST_BASE_URL="http://${webserver_host}:${WEBSERVER_PORT}"
export BROWSERTEST_OUTPUT_DIRECTORY="$PWD/.logs/browser_output"
cd build
WEBDRIVER_BACKEND=selenium php -d pcov.directory=.. vendor/bin/phpunit \
  --testsuite functional-javascript
cd ..
vendor/bin/eddy-browser-stop
vendor/bin/eddy-stop
```

With Chrome, the browser reaches the webserver at `localhost`. From the Selenium container, the browser uses `host.docker.internal` on macOS and `172.17.0.1` on other systems. To use another address, set `WEBDRIVER_HOST`.

Each project uses its own WebDriver port with either backend, so several projects can run FunctionalJavascript tests at the same time. The first browser start claims the first free port from 4444 and stores it in `.env`. To use a specific port, set `WEBDRIVER_PORT`.

The `BundleClassGeneratorFunctionalJavascriptTestBase` base class points the WebDriver endpoint at that port, so extend it in every FunctionalJavascript test. A test that extends `WebDriverTestBase` directly uses the default endpoint from `phpunit.xml`, unless it exports its own `MINK_DRIVER_ARGS_WEBDRIVER`.

The commands in this section export the backend, host and port that `eddy-info` reads from your shell and `.env`, so `.env` values reach the tests.

### Running specific tests

To run some of the tests, pass a test file path or a PHPUnit option, such as `--filter` or `--group`, to a test command. PHPUnit runs inside `build`, so a test path starts at the extension's symlink in the assembled site:

```bash
export WEBSERVER_PORT="$(vendor/bin/eddy-info webserver-port)"
webserver_host="$(vendor/bin/eddy-info webserver-host)"
if [ "$webserver_host" = "0.0.0.0" ]; then webserver_host=127.0.0.1; fi
export SIMPLETEST_BASE_URL="http://${webserver_host}:${WEBSERVER_PORT}"
export BROWSERTEST_OUTPUT_DIRECTORY="$PWD/.logs/browser_output"
cd build
php -d pcov.directory=.. vendor/bin/phpunit \
  web/modules/custom/bundle_class_generator/tests/src/Unit/MyUnitTest.php
php -d pcov.directory=.. vendor/bin/phpunit --group=wip
php -d pcov.directory=.. vendor/bin/phpunit --filter=MyUnitTest::testSomething
```

## Repository settings

Maintainers turn on these settings in the repository's **Settings**, so the workflows and the release flow in [RELEASING.md](RELEASING.md) run with the least access they need:

| Setting | Value |
|---|---|
| Immutable releases | On |
| Secret scanning | On |
| Push protection | On |
| Dependabot alerts | On |
| Private vulnerability reporting | On |
| Default workflow token | Read-only |
| Default branch ruleset | Required checks, with no deletion and no force push, on the default branch and the major branches, such as `2.x` |
| `tags` ruleset | Only the maintain and admin roles create, move or delete a tag |
| `release` environment | Required reviewers approve each version tag before it deploys |

Each workflow grants its jobs the access they need, so the read-only token breaks none of them. Reporters use private vulnerability reporting, as [SECURITY.md](SECURITY.md) describes.

To apply these settings, the `release` environment and the labels, export a GitHub token as `EDDY_GITHUB_TOKEN` and run this command from the repository root:

```bash
curl -fsSL https://eddy.drevops.com/install > eddy-install.php && php eddy-install.php github && rm eddy-install.php
```

[Configure the GitHub repository](https://eddy.drevops.com/installation#configure-the-github-repository) lists the permissions the token needs.

The `Audit` workflow, `audit.yml`, uploads OpenSSF Scorecard, CodeQL and Semgrep results to the **Security** tab. On a private repository, the uploads need GitHub Advanced Security.
