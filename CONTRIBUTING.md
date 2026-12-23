# Contributing to ShelterKit Pets

Part of [ShelterKit](README.md#part-of-shelterkit). Bug reports and pull
requests are welcome. Support questions belong on the WordPress.org forum, as
`.github/ISSUE_TEMPLATE/config.yml` explains, and security problems should be
reported privately as described in [SECURITY.md](SECURITY.md).

## Requirements

- PHP 8.1 or newer. 8.1 is the floor the plugin header promises, and CI pins
  its jobs to it, because syntax that parses on a newer PHP can be a fatal
  error on 8.1.
- WordPress 6.9 or newer
- Composer, and Node 20+ for the JavaScript and CSS linters

## Setup

```sh
composer install
npm ci
```

Use `npm ci`, not `npm install`. CI installs exactly what `package-lock.json`
pins, and a `node_modules` resolved earlier can pass a lint rule that CI fails.

There is **no build step**. Blocks render on the server, editor scripts use the
`wp.*` globals, and the Interactivity stores are plain ES modules, so what is in
the repository is what runs.

For a local site, any WordPress 6.9+ with this directory in
`wp-content/plugins/` works. The repository also ships a
[wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/)
config that starts WordPress 6.9 on PHP 8.1 with the plugin active
(`npm start`, then `http://localhost:8888`; `npm run stop` to stop). It needs
Docker.

## Quality checks

Run these before opening a pull request. CI runs all of them on every one.
Most come from shelterkit-dev's shared workflow, so their CI jobs are named
"Shared CI / ..."; the Config Contract Validator is Pets' own. Branch
protection requires only "CI passed", which fails when any of them fails.

| Command | CI job | Catches |
| --- | --- | --- |
| `composer lint` | Shared CI / PHP Coding Standards | WordPress coding standards, every `WordPress.Security.*` sniff included |
| `php -l` on each file | Shared CI / PHP 8.1 syntax, and each PHP version up to 8.6 | A file that doesn't parse on a PHP version Pets runs on |
| `npm run lint:js` / `npm run lint:css` | Shared CI / JS & CSS Lint | `@wordpress/scripts` ESLint and Stylelint rules |
| `php bin/validate-config.php` | Config Contract Validator | Config and code disagreeing; its checks are listed below |
| `bin/versions.php check` | Shared CI / Version consistency | A version declaration disagreeing with the plugin header, or the readme's requirements disagreeing with `composer.json` and the WordPress versions CI tests |
| `composer test:unit` | Shared CI / PHPUnit (each run) | Pure logic, no WordPress |
| `composer test:integration` | Shared CI / PHPUnit (PHP 8.1, WP 6.9), and on WP 7.1 and 7.2; PHPUnit (PHP 8.6, WP 7.2) | Behaviour against a real WordPress and database; see [tests/README.md](tests/README.md) |
| `bin/build-dist.sh` | Shared CI / Build and Plugin Check | A file reaching the package that git doesn't track or `build-allow` doesn't list, a PHP file without its direct-access guard, or a required file missing |
| Plugin Check on the build | Shared CI / Build and Plugin Check | What WordPress.org's own review tooling reports |

### Coding standards

`phpcs.xml.dist` is the full `WordPress` ruleset. **Errors fail the build;
warnings do not.** The warnings that remain are advisory: a nonce recommended
on screens that only read, `file_get_contents()` on files inside the plugin,
and hook callbacks that do not use every parameter a hook passes them.

Tabs, not spaces, as everywhere else in the codebase.

A `phpcs:ignore` must name the sniff and say why on the same line, and it
applies only to the **next** line, so nothing may be inserted between the two.

### The config validator

`bin/validate-config.php` is static analysis with no WordPress loaded. It
checks the agreements a config-driven plugin can break without any error at
runtime:

1. Every `Config::get_path()` / `get_item()` string resolves to a real key.
2. Every `computed` field has an arm in `Pet_Hydrator::compute_field()`.
3. Every name in the profile lists and in `staff_only_fields` is a real field.
4. Every ability has a resolvable callback and a known permission.
5. Taxonomies and `attribute_terms` reference things that exist.
6. `actions.X` / `callbacks.X` in block markup exist in a store.
7. The sync's change-detection hash covers every field the sync reads.
8. (Retired: version consistency is `bin/versions.php check`.)
9. Screenshot captions pair with screenshot files.
10. `uninstall.php` knows every name Site Editor customizations were filed under.
11. Provider response paths are declared and well formed.
12. (Retired: the readme's WordPress range is `bin/versions.php check`.)
13. Every block attribute the server honours can be set in the editor, and
    every editor control is read by something.
14. Post-type comparisons in editor scripts name a real post type.
15. No Interactivity directive sits on or inside an `<svg>`.
16. `uninstall.php` deletes every taxonomy `taxonomies.json` declares.
17. A second `watch`, `init` or `run` directive on an element uses a
    three-hyphen unique ID (`data-wp-watch---name`), which WordPress 7.2
    requires.
18. A `single_choice` taxonomy shows its admin column, which Quick Edit's
    dropdown hangs off, and `add_new_in_editor` appears only with
    `single_choice`.

### Plugin Check

Run it against the **built** package, never the repository, and pass the slug:

```sh
bin/build-dist.sh
wp plugin check build/shelterkit-pets --slug=shelterkit-pets
```

The repository reports errors on development files users never receive, and
misses whatever packaging actually produced. Plugin Check derives the expected
text domain from the directory name, so `--slug` keeps a build checked from any
other folder from reporting every string as a mismatch.

Plugin Check's own warnings are mostly block `render.php` variables it takes
for globals. WordPress includes those files inside a function, so they are
local; CI ignores Plugin Check warnings for that reason.

## Tests

[tests/README.md](tests/README.md) explains the two suites and how to run the
integration one locally. Three conventions, all earned:

- **A fix comes with the test that would have caught it.** Then revert the fix
  and watch the test fail. A guard that cannot fail proves nothing, and several
  here once could not.
- **Exercise abilities through `WP_Ability::execute()`**, not by calling the
  callback. That is the path REST, MCP and the block bindings take, and it is
  where output validation and redaction happen.
- **A skipped test verifies nothing.** If a test needs something the
  environment lacks, provide it; do not mark the test skipped.

## How the code is organised

```
shelterkit-pets.php  → bootstrap, autoloader, activation, the migration rail
config/              → JSON: entities, abilities, post types, taxonomies, schemas
config/providers/    → one file per shelter platform: how it names things
includes/core/       → Config loader, CPT registry, Query builder, Pet_Hydrator
includes/abilities/  → ability callbacks, registered through Provider
includes/import/     → CSV import: heading matching, validation, preview
includes/export/     → CSV and JSON export, sharing one column schema with import
includes/cli/        → WP-CLI commands
includes/shelterkit/ → files shared with the other ShelterKit plugins
blocks/              → 21 server-rendered blocks
templates/, parts/   → block templates, the kennel card, the floating UI
assets/              → editor scripts, Interactivity stores, stylesheets
tests/               → unit and integration suites
bin/                 → build, version bump, validator, test and screenshot tooling
```

### What a pet is, and what a platform calls it

`config/entities.json` declares what a pet *has*. Each
`config/providers/<slug>.json` is the only place that knows how one platform
*spells* it: field names, value translation (`f` becomes `Female`), polarity
(`invert: true`, for a platform that records "not good with cats" where the
entity records "good with cats") and nested response paths. Adding a platform
means adding a file, not editing PHP, and the validator checks every provider
map against the entity.

### Abilities are the public boundary

Business logic lives in abilities: small operations with JSON Schema input and
output and a permission callback. Blocks, REST routes, the admin and WP-CLI are
thin consumers.

Every ability's output passes through `Pet_Hydrator::redact()` where abilities
are registered (`Provider::register_ability()`). That removes the fields named
in `entities.json` `staff_only_fields`, such as microchip numbers, for anyone
who cannot edit the pet. **Hydration itself never redacts**, because export and
import need those fields and a WP-CLI export runs as no user at all. Anything
that hands pet data to the public must go through an ability.

### Stored data changes through the migration rail

To change the shape of stored data, bump `PETSYNC_DB_VERSION` and add an
entry to `petsync_get_migrations()`, with a line for it in the `migrate`
command's `DESCRIPTIONS`. 3.0.0 removed migrations 1 to 12 once every known
site had passed them, so the list starts at 13; take the number after the
last one there.
A migration must be idempotent. A new install runs none of them:
`petsync_is_new_install()` records the current version instead. So a migration
must never be the only place something a new install needs gets created. It
may return `false` to stop the rail, so the step runs again rather than being
silently marked done. Never reuse a version number: an install already at that
version will not run it again. `wp shelterkit-pets migrate --dry-run` shows
what would run.

The rail refuses data older than `PETSYNC_DB_VERSION_MIN` (12, what 2.2.0
leaves) and shows administrators a notice to install 2.2.0 first, because a
later migration run on it would record a version whose earlier steps never
ran. Removing migrations means raising that floor, and only once no site can
still be below it.

### A taxonomy page is the archive with a filter

Each pet taxonomy is public, so WordPress would give every term a page of its
own. `Petsync\Core\Term_Links` makes a term's link the pet archive with the
listing grid's filter for it (`filter_breed=beagle`, `compat_goodWithDogs=1`),
redirects term pages there permanently, and keeps the taxonomies out of core's
sitemaps. A new taxonomy needs a matching `filter_*` key in the grid's
`render.php`, or its links land on the unfiltered archive.

### Presentation belongs in CSS, not in the kennel card's markup

The kennel card ships as a template part. Once a shelter edits it in the Site
Editor, WordPress serves their copy from the database and never reads the
shipped file again. A fix written as a block attribute in `parts/kennel-card.php`
therefore misses exactly the sites most likely to have hit the bug. Markup
decides which fields appear and in what order; measurements and print mechanics
live in `assets/css/kennel-cards.css`, which reaches every site.

### Habits this codebase relies on

- **IDs are `intval()` with a `> 0` check, never `absint()`.** `absint( -17 )`
  is 17, a real and unrelated pet. This has been fixed three times.
- **Every script that calls `__()` is registered with
  `wp_set_script_translations()`**, and a `block.json` script needs a
  hand-written `.asset.php` naming its dependencies. Without the first, its
  translations never load; without the second, it can run before the packages
  it uses exist. `ScriptTranslationsTest` and `ScriptDependenciesTest` enforce
  both.
- **The front-end script modules write no text of their own.** They can't use
  `__()` while the plugin supports WordPress 6.9, so they take every message
  and label from `get_i18n_strings()` in `includes/blocks/register-stores.php`,
  through `text()` in `utils.js`. A count goes in brackets after a label
  ("♥ Favorites (3)"), because a script can't choose a plural form.
  `ScriptTextTest` fails on English written into a script.
- **Templates and template parts are PHP files that print their markup**, with
  any text a visitor reads passed through `esc_html_e()`. An `.html` template
  is read as it is, so its text can't be translated. Validator check 23
  enforces this.
- **No inline `<script>` or `<style>`.** Enqueue a file, or pass values as
  custom properties on a block's wrapper.
- **`@since` names the release of this plugin that first shipped the thing.**
  Code written before 1.0.0 says 1.0.0. The code it started from had its own
  version numbers, which reached 4.3.0, so a number copied from there is
  wrong. The shared ShelterKit files are the exception: they count the profile
  class's own versions.

## Screenshots

The WordPress.org screenshots in `.wordpress-org/` are generated, not taken by
hand, from a demo site loaded with the fictional shelter in `assets-src/demo/`:

1. Make a fresh WordPress site with ShelterKit Pets active, pretty
   permalinks and Twenty Twenty-Five as the theme, for example a new Local
   site. The shots so far use Twenty Twenty-Five, and a new site can start
   on another theme. Never a real shelter's site: the script checks that
   Shelter Details name the demo shelter, and refuses otherwise.
2. Load the demo shelter:
   `wp eval-file wp-content/plugins/shelterkit-pets/bin/demo-site.php import`.
3. Once: `npm install`, then `npx playwright install chromium`.
4. Capture:

   ```sh
   SKP_URL=http://larkspurlane.local SKP_SITE_ROOT="$HOME/Local Sites/larkspurlane/app/public" npm run screenshots
   ```

Look at every image before committing. The archive and the pet page are JPEG,
because they are mostly photographs; the rest are PNG.

The script drives Playwright's own Chromium, pinned by the exact Playwright
version in `package.json`. An older Playwright paired with a newer browser
stopped drawing frames after every form submission. It logs in by minting
auth cookies through wp-cli, so it needs no password; pass `SKP_WP_ARGS` if
wp-cli needs extra arguments to reach the database. `SKP_WP_ARGS` is split
on spaces, so a `--require` file must sit at a path without one, which
rules out Local's own `Local Sites` folder. It refuses to capture a
kennel card sheet with a card that overflows its cell. The kennel cards print
the site's address. To give them a tidy one while the site runs somewhere
else, see `SKP_ORIGIN` in the header of `bin/screenshots.mjs`.

Shot 6 previews `assets-src/demo/intake.csv`, a sheet with something to show:
animals to add, an update, a refused status and an ignored column. Nothing
is imported.

**The Live Preview runs the same loader.** The WordPress.org listing's Live
Preview (`.wordpress-org/blueprints/blueprint.json`) copies `bin/` and
`assets-src/demo/` from GitHub at the release tag into WordPress Playground,
outside the plugin's folder, and runs
`wp eval-file /tmp/shelterkit-pets-demo/bin/demo-site.php import`. So the
loader must keep finding its data through `dirname( __DIR__ )`, must not
reach the network, and must work with the plugin version of the same tag.
Playground runs WordPress on SQLite, not MySQL.

**Numbering is load-bearing.** `screenshot-N` pairs with the Nth line of the
`== Screenshots ==` block in `readme.txt`. A gap or a mismatch fails silently
on WordPress.org: captions attach to the wrong image. The `SHOTS` array in
`bin/screenshots.mjs` is the source of that order, and the script refuses to
run if it and the readme disagree on the count.

## What must not change

These are stored in sites' databases, in saved post content, in visitors'
browsers or in people's own scripts and spreadsheets. Renaming any of them
breaks existing installs, and once the plugin is listed there is no install
that can be reached to fix it up.

- The post type `vcps_pet`, the nine `vcps_pet_*` taxonomies, and every
  `_pet_*` post and user meta key. The taxonomies were `pet_*` before 2.0,
  and keep those old names in two public places: as URL slugs,
  so the `/pet_breed/beagle/` a search engine indexed still resolves, and as
  REST bases, so `/wp/v2/pet_breed` and `/wp/v2/vcps_pet?pet_breed=` keep
  working for clients on other sites.
- The options `petsync_settings`, `petsync_last_sync`,
  `petsync_last_sync_stats`, `petsync_sync_log`, `petsync_db_version` and
  `petsync_preview_pet_id`, and the shared `shelterkit_organization`
- The capability type `vcps_pet`, the ten capabilities WordPress derives
  from it (`edit_vcps_pets`, `edit_others_vcps_pets` and the rest, listed in
  `Petsync\Core\Capabilities`), and the role `vcps_pet_staff`. They are
  stored in every site's roles, and role editors and other plugins check them
  by name. `phpcs.xml.dist` lists the ten too.
- The cron hook `petsync_scheduled_sync`
- **The 21 `petsync/*` block names, their attribute names and enum values**
  (including the adoption action's `formMode` value `petstablished`), and the
  nine `petsync/*` Interactivity store namespaces. These are written into saved
  post content.
- The template and template-part slugs, and the `shelterkit-pets` `wp_theme`
  name Site Editor customizations are filed under
- Block-binding source names and keys, which are stored in saved block
  markup
- The `petsync/v1` REST namespace and the thirteen `petsync/*` ability names, with
  their input and output field names
- The `petsync_*` and `shelterkit_profile_*` action and filter hooks
- The `pet_favorites` and `pet_comparison` cookies, and the
  `petstablished_favorites` and `petstablished_comparison` localStorage keys
  that hold visitors' saved lists in their own browsers
- URL parameters people bookmark and share: `compare`, and the archive's
  `filter_*` and `compat_*` filters. Every term link, menu item and taxonomy
  page redirect points at them.
- CSV export column headings. They land in spreadsheets no migration can
  reach, so if one must change, the importer has to accept the old heading
  forever.
- The WP-CLI commands `wp shelterkit-pets export|import|migrate`. Never
  `wp shelterkit`, which belongs to the ShelterKit family as a whole; this
  plugin used it until 2.0.0

The `Petsync\` namespace, `Petsync_` classes, `PETSYNC_` constants, `petsync-`
script handles and admin page slugs are internal, and deliberately do **not**
track the plugin's public name. That separation is what made the ShelterKit
rename a day's work rather than a week's.

## The shared ShelterKit files

`includes/shelterkit/` holds `ShelterKit_Profile` and
`ShelterKit_Profile_Versions`, carried by every ShelterKit plugin. Each plugin
registers its copy and its version at file scope, and on `plugins_loaded` the
highest version present is the one that loads. That is Action Scheduler's
pattern, and it means no ShelterKit plugin depends on a sibling being
installed. The classes are neither namespaced nor prefixed with this plugin's
name, because every copy must declare the same class; `phpcs.xml.dist` allows
the `ShelterKit` prefix for that directory alone.

**Never edit these files here.** Their source is
[shelterkit-profile](https://github.com/jwincek/shelterkit-profile), and
`bin/sync-shelter-profile.sh` makes the copy from a tagged release:

```sh
bin/sync-shelter-profile.sh v1.4.0   # take a release
bin/sync-shelter-profile.sh --check  # what CI runs
```

The copy differs from the source only in the text domain, which the sync sets
to this plugin's slug. Plugin Check rejects a foreign text domain as an error,
and translation tools extract by domain, so a copy carrying a sibling's domain
would leave every label untranslatable. The sync also sets the version passed
to `register()` in `shelterkit-pets.php`. The "Shared profile matches its
release" CI job re-makes the copy from the release it claims to be and fails on
any difference. To change the profile, change shelterkit-profile, tag a
release, and sync it into each plugin.

The copy is every file in the release's `src/`, and the sync script is part
of the release too: a sync replaces `bin/sync-shelter-profile.sh` with the
release's own, and `--check` fails if they differ.

Don't register the Shelter Details screen here. Since 1.5.0 the copy that
loads puts it at Settings → Shelter Details itself, so it no longer moves
between plugins' menus. `ShelterKit_Profile::add_settings_page()` still
exists for plugins written for 1.4.0, and ignores the menu it is given.

Pets carries release v1.7.0. Since that release Shelter Details, not Pets,
has the Site Health test for missing contact details, the `AnimalShelter`
structured data and its "Search engines" setting, and the kennel card's
contact line (the `address_phone` binding key). Pets' `petsync/shelter`
bindings source only hands over to `shelterkit/profile`. 1.7.0 also added
the accent as text (`--shelterkit-accent-text`), 1.6.0 the shared accent,
1.5.0 the `shelterkit/profile` source and the Shelter patterns, and 1.4.0
the Brand color (#168).

### The shared scripts

`bin/install-wp-tests.sh`, `bin/check-screenshots.sh`, `bin/versions.php`,
`bin/build-dist.sh` and `bin/sync-shelterkit-dev.sh` are copies of the scripts
in [shelterkit-dev](https://github.com/jwincek/shelterkit-dev), taken from the
release that `release.yml` pins. **Never edit them here either**: change
shelterkit-dev, tag a release, then sync it:

```sh
bin/sync-shelterkit-dev.sh vX.Y.Z   # take a release; moves the release.yml pins to it
bin/sync-shelterkit-dev.sh          # after Dependabot moves the pins: copy what they name
bin/sync-shelterkit-dev.sh --check  # what CI runs
```

The "Shared scripts match shelterkit-dev" CI job fails on an edited copy, a
lost executable bit, or copies from a different release than the pins, so a
Dependabot pull request that moves the pins needs the sync run on its branch.
Each shared script starts with a notice saying where it lives; a script in
`bin/` without that notice belongs to this plugin.

Pets carries `bin/check-screenshots.sh` with the others, but its release
doesn't run it: validator check 9 already covers the screenshots.

`bin/build-dist.sh` reads its settings from `extra.shelterkit-dev` in
`composer.json`: `build-allow` lists the top-level files and folders the
package may contain, and `build-require` the paths it must contain. A new
top-level runtime folder needs adding to `build-allow`, or the build fails.
