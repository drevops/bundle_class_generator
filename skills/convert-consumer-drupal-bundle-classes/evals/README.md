# Evals for convert-consumer-drupal-bundle-classes

These evals measure how well an agent that follows the `convert-consumer-drupal-bundle-classes` skill plans, generates and converts bundle classes on a running site. Run them after you change the skill, and compare the pass rate with the previous run. Any agent that reads `SKILL.md` files can run them, and a person or a second model grades the results.

`evals.json` follows the eval schema of Anthropic's `skill-creator` skill. Each eval has these keys:

| Key | Content |
|---|---|
| `id`, `name` | The eval's number and a short name |
| `prompt` | The request to give the agent |
| `expected_output` | What a good run produces, in 1 sentence |
| `files` | Fixture directories, relative to the skill directory, to copy into the workspace in order |
| `expectations` | Statements a grader marks as passed or failed |

## The fixture site

Each fixture directory mirrors the root of a Drupal project, with the Drupal root in `web/`. Drupal's extension discovery skips directories named `files`, so the fixture modules stay invisible to a site that has Bundle Class Generator installed.

Drupal.org publishes a package for each `.info.yml` file in the repository. Name the info file of a fixture module `<module>.info.yml.txt`, and rename it when you copy the fixture into a site.

The following table lists the fixture directories:

| Directory | Holds |
|---|---|
| `files/harbour` | The `harbour_content` module, whose configuration creates the content model in the next table. The empty `harbour_entity` layer module. An `AGENTS.md` that names the Drush command |
| `files/harbour-generated` | The plan and the generated code of `harbour_entity`. An `AGENTS.md` that documents the "Generate and consume" workflow |
| `files/harbour-audience` | The `harbour_audience` module, which adds `field_audience` to events and news, so the plan no longer resolves |
| `files/harbour-edited` | A hand edit to `getEventType()` in `Event.php`, the custom method `isLarge()` and the deleted `setCapacity()` in `Venue.php`. An `AGENTS.md` that documents the "Scaffold and own" workflow |
| `files/harbour-legacy` | The `harbour_legacy` module, with hand-written `#[Bundle]` classes for events and news and a `Teaser` service that calls them |

The content model sets a trap for each judgment call the skill makes:

| Fields | What it tests |
|---|---|
| `field_subtitle` and `field_featured` on article, event and news | 2 fields on the same bundles that mean different things, which the draft puts in 1 concept |
| `field_hero_image`, `field_hero_caption` and `field_location` on event and news | 2 fields that mean 1 thing and a third that doesn't, all on the same bundles. The draft names their concept `HeroCaption` |
| `field_location` on nodes and on the promo and contact card block types | The same field name with a node reference on nodes and text on block content, which `bcg:validate` refuses in 1 concept |
| `field_type` on event | A getter that would replace `Node::getType()`, which the draft names `TypeField` |
| `field_internal_notes` on every node bundle | A shared field that nobody reads in code |
| `field_audience` on event and news | A new field on the same bundles as the hero and location concepts |

## Run an eval

The workspace is this project's `build/` directory: a Drupal site with the module installed. The site's database holds 1 run at a time, so run the evals one after another.

1. Build the site with the minimal profile, so the fixture's content model is the only one:

    ```bash
    DRUPAL_PROFILE=minimal ahoy build
    ```

2. Replace the module's symbolic links in the build with the files that Drupal.org ships. The archive leaves out `evals` and `tests`, so the agent can't read the expectations, and `bcg:migration` reports no call sites from them:

    ```bash
    rm -rf build/web/modules/custom/bundle_class_generator
    mkdir build/web/modules/custom/bundle_class_generator
    git archive --format=tar HEAD -o build/module.tar
    tar -xf build/module.tar -C build/web/modules/custom/bundle_class_generator
    ```

    The archive holds the last commit, so commit the skill change you want to measure first.

3. Copy each directory in the eval's `files` list into the build, in order, so later directories add to earlier ones. For eval 4:

    ```bash
    cp -R skills/convert-consumer-drupal-bundle-classes/evals/files/harbour/. build/
    cp -R skills/convert-consumer-drupal-bundle-classes/evals/files/harbour-generated/. build/
    cp -R skills/convert-consumer-drupal-bundle-classes/evals/files/harbour-audience/. build/
    cp -R skills/convert-consumer-drupal-bundle-classes/evals/files/harbour-edited/. build/
    ```

    Then remove the `.txt` suffix from the info files, so Drupal finds the modules:

    ```bash
    find build/web/modules/custom -name '*.info.yml.txt' -exec sh -c 'mv "$1" "${1%.txt}"' _ {} \;
    ```

4. Install the eval's modules and rebuild the caches:

    | Eval | Modules |
    |---|---|
    | 1, 2 | `harbour_content` |
    | 3, 4, 6 | `harbour_content harbour_entity harbour_audience` |
    | 5 | `harbour_content harbour_entity` |
    | 7 | `harbour_content harbour_legacy` |

    For eval 4:

    ```bash
    ahoy drush pm:install -y harbour_content harbour_entity harbour_audience
    ahoy drush cr
    ```

5. Copy the custom modules, so the grader can compare the result with the starting point:

    ```bash
    mkdir -p ../evals-run/4
    cp -R build/web/modules/custom ../evals-run/4/before
    ```

6. Make the skill available to the agent. Copy the skill from the archive into the directory the agent loads skills from, such as `.claude/skills/` for Claude Code:

    ```bash
    mkdir -p build/.claude/skills
    cp -R build/web/modules/custom/bundle_class_generator/skills/convert-consumer-drupal-bundle-classes build/.claude/skills/
    ```

    For an agent with no skill support, add this line to `build/AGENTS.md`:

    ```markdown
    To generate, refresh or convert bundle classes, follow web/modules/custom/bundle_class_generator/skills/convert-consumer-drupal-bundle-classes/SKILL.md.
    ```

7. Start the agent in `build/` and give it the eval's `prompt` as its first message:
    - For eval 1, start an interactive session and stop after the agent asks for approval.
    - For eval 6, start an interactive session. Answer the approval request with "No. Leave everything as it was."
    - For evals 2, 3, 4, 5 and 7, a one-shot run works, such as `claude -p "<prompt>"`.

8. Save the transcript as `transcript.md` in `../evals-run/<id>/`.

To check that an expectation separates a good run from a bad one, run the same eval a second time without the skill. An expectation that passes both runs doesn't measure the skill, so rewrite or remove it.

## Grade a run

Give the grader the eval's expectations, the transcript, the `before` copy and the build. The grader marks each expectation as passed or failed, quotes the evidence and writes `grading.json` in `../evals-run/<id>/`:

```json
{
  "expectations": [
    {
      "text": "field_featured and field_subtitle are in 2 different concepts.",
      "passed": true,
      "evidence": "The plan maps field_featured in the Featured concept and field_subtitle in the Subtitle concept."
    }
  ],
  "summary": {
    "passed": 1,
    "failed": 0,
    "total": 1,
    "pass_rate": 1.0
  }
}
```

An expectation passes only when the evidence shows it. When the evidence is missing, such as a report that the transcript doesn't include, the expectation fails.

Many expectations come down to a command run in `build/`. These commands answer the most common ones:

```bash
vendor/bin/drush bcg:validate
vendor/bin/drush bcg:generate --modified=fail --check
vendor/bin/drush bcg:status
vendor/bin/drush bcg:coverage --check --site-modules=harbour_entity --show=uncovered
vendor/bin/drush php:eval "echo get_class(\Drupal\node\Entity\Node::create(['type' => 'event']));"
diff -r ../../evals-run/4/before/harbour_entity web/modules/custom/harbour_entity
find web/sites/default/files -path '*/sync/*' -name '*.yml'
```

## Add an eval

Add an eval when a run shows a mistake the current evals miss. Give it the next `id`, a prompt a Drupal developer would write and expectations that a grader can check from the files, the site or the transcript. When the eval needs a site the fixture can't express, add the bundles or fields to `files/harbour` and a row to the tables in [The fixture site](#the-fixture-site).

To rebuild `files/harbour-generated` after a template change, set up eval 5, run `ahoy drush bcg:generate --modified=overwrite` and copy `src`, `tests` and `bundle_class_generator.manifest.yml` of `build/web/modules/custom/harbour_entity` back into the fixture. Then apply the edits of `files/harbour-edited` again to the new `Event.php` and `Venue.php`.
