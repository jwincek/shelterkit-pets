# Releasing ShelterKit Pets

A release is a pull request that bumps the version and writes the changelogs,
then a tag pushed from `main`. The tag drives everything else.

## The release pull request

Each pull request adds its own entries under `[Unreleased]` in `CHANGELOG.md`,
written for the people who run the plugin, while the details are fresh. The
release gathers them under the version number. On a branch named
`chore/vX.Y.Z`:

1. **Set every version declaration:**

   ```sh
   bin/versions.php set X.Y.Z --dry-run   # what it would change
   bin/versions.php set X.Y.Z
   ```

   That rewrites the plugin header, `PETSYNC_VERSION`, `readme.txt`'s
   `Stable tag`, `package.json` and `package-lock.json`, all 21 `block.json`
   files and the release tag in the Live Preview blueprint. It also renames
   `CHANGELOG.md`'s `[Unreleased]` to `[X.Y.Z] - date` and updates its link
   references. Its check, which CI runs as "Version consistency", fails until
   `readme.txt` has the `= X.Y.Z =` entry from step 4.

2. **Decide whether the release needs a "What's new" note.** Most do not.
   Add one to `Petsync_Whats_New::notes()`, keyed by the version, only when
   the release changes how someone works or adds something they would not
   find by themselves: one or two sentences, for the capability it concerns.
   A note can also land with its feature, keyed to the coming version; it
   stays hidden until the version is bumped.

3. **Finish `CHANGELOG.md`.** Step 1 has renamed `[Unreleased]`; check it
   is grouped as Security, Added, Changed, Deprecated and Fixed, and
   read it through once as a whole: entries written one pull request at a time
   can repeat or contradict each other.

4. **Write `readme.txt`:** a `= X.Y.Z =` entry under `== Changelog ==`, and an
   entry under `== Upgrade Notice ==` of **300 characters or fewer**, which is
   all WordPress.org displays. Put whatever a shelter must act on first.

5. **Check `Tested up to`.** `bin/versions.php check` requires it to match
   the newest WordPress CI tests, so claiming a new version means adding it to
   `wp-versions` in `.github/workflows/ci.yml` and seeing the suite pass there.

6. **Run every check against the build:** the commands in
   [CONTRIBUTING.md](CONTRIBUTING.md#quality-checks), then Plugin Check
   against `build/shelterkit-pets` with `--slug=shelterkit-pets`.

7. **Do a clean-install pass** (below) when the release changes anything a
   fresh site meets differently: activation, uninstall, scripts, defaults.

### Choosing the number

- **Patch** for fixes that change no public contract.
- **Minor** for new settings, deprecations, and changes to what an ability, the
  REST API or a hook returns. 1.6.0 was minor because microchip numbers
  stopped being returned to visitors.
- **Major** for removing something deprecated, as 2.0.0 removed the old
  `wp shelterkit` commands, or for anything on the
  [must-not-change list](CONTRIBUTING.md#what-must-not-change).

## Publishing

After the release pull request is squash-merged:

```sh
git checkout main && git pull
git tag vX.Y.Z && git push origin vX.Y.Z
```

`.github/workflows/release.yml` then runs the release steps the ShelterKit
plugins share, from `release-plugin.yml` in
[jwincek/shelterkit-dev](https://github.com/jwincek/shelterkit-dev), at the
version `release.yml` pins. It:

1. refuses a tag that is not on `main`, or that disagrees with the plugin
   header or `readme.txt`'s `Stable tag`;
2. runs the config validator and builds the package, with its guard;
3. creates the GitHub Release with `shelterkit-pets-X.Y.Z.zip` attached;
4. deploys the same files to WordPress.org SVN: `trunk/`, `tags/X.Y.Z/`, and
   `.wordpress-org/` into `assets/`. This step is skipped until the
   `SVN_USERNAME` and `SVN_PASSWORD` secrets exist.

A pull request that changes the release setup or the version (the release PR
included) runs steps 1 and 2 as a dry run, publishing nothing, so a problem
shows before the tag. To change the steps themselves, change shelterkit-dev,
tag it, and move the pin here.

**Tag from `main`, never from the release branch.** A squash merge creates a
new commit, so a tag on the branch points at a commit `main` never took. The
content is identical, but the tag is orphaned from the history.

**Never create the GitHub Release by hand.** The tag must come first so the
checks run before anything is published. A hand-made release is how 1.1.1
shipped with no zip attached.

If a run fails after the tag is correct, re-run it from the Actions tab with
the tag as input. Every step is safe to repeat.

## The clean-install pass

The test suite runs inside one long-lived WordPress, and a development site has
other plugins that load things in a convenient order. Neither is what a new
user, or a WordPress.org reviewer, starts from. Before 1.6.0 this pass found
five bugs that a green suite and a working development site had both hidden,
among them an editor script that never ran on a clean site.

1. Install a fresh WordPress at the current release, with a default theme, no
   other plugins, default settings (plain permalinks), and `WP_DEBUG` and
   `WP_DEBUG_LOG` on.
2. Install **the built zip**, not the repository, and activate it.
   `debug.log` should stay empty. Activation should create only the four pet
   statuses and nine attribute terms; the Pet Staff role, and the pet
   capabilities on the Administrator, Editor, Author and Contributor roles;
   the options `petsync_db_version` and `petsync_versions`; and the
   `default_term_vcps_pet_status` option WordPress adds for the default
   status.
3. As an administrator, open every Pets screen and the pet editor, with the
   browser console open. Add a pet by hand, import a CSV, export, print kennel
   cards.
4. As a logged-out visitor, browse the archive and a pet page, favorite a pet
   from a card, and compare two.
5. Uninstall twice, once with **Delete all data** off and once with it on, and
   compare each table with a fresh site. With it off, the pets, terms, role,
   capabilities and settings stay. With it on, nothing of the plugin's should
   remain but Shelter Details' two shared options, `shelterkit_organization`
   and `shelterkit_structured_data`, if either was saved.

## WordPress.org

### First submission

WordPress.org reviews one plugin per author at a time, and each review takes
weeks, so the order of submissions matters.

1. Submit the zip attached to the GitHub Release at
   <https://wordpress.org/plugins/developers/add/>, not a local build.
2. The slug comes from the `Plugin Name` header and is permanent. It should be
   `shelterkit-pets`, which must also stay the text domain.
3. Once approved, confirm the slug WordPress.org actually assigned matches
   `slug:` in `release.yml`. Then add the `SVN_USERNAME` and `SVN_PASSWORD`
   repository secrets, and re-run the release workflow for the current tag to
   publish it.

### Listing assets

`.wordpress-org/` holds the banner, icons and `screenshot-N` files. The
deploy copies it to SVN `assets/`, which sits beside `trunk/` rather than inside
it, and `.distignore` keeps it out of the zip. `assets-src/` has the editable
sources and how to regenerate them.

Screenshots pair with the `== Screenshots ==` captions in `readme.txt` by
number, not by filename. A gap attaches captions to the wrong images without
any error; validator check 9 reports a mismatch.

### Live Preview

`.wordpress-org/blueprints/blueprint.json` is what WordPress.org's **Live
Preview** button opens in WordPress Playground. It installs ShelterKit Pets
from WordPress.org, logs in, loads the demo shelter, and opens on the Pets
list. The demo shelter and its loader come from GitHub at the tag named in
the blueprint, which `bin/versions.php set` sets to this release's tag, so
the preview always pairs the plugin WordPress.org serves with the loader from
the same commit. A change to `bin/demo-site.php` or `assets-src/demo/` reaches
the preview only at the next release. **Never delete or move a release tag:**
the live preview fetches from it.

To try a blueprint before it ships, open
`https://playground.wordpress.net/?blueprint-url=` followed by the raw GitHub
address of the file on a pushed branch. Once the pull request is merged, use
`main` instead: GitHub deletes a merged branch, and the old address returns
404, which Playground reports as a blueprint it could not download. Either
way it installs the released plugin, so it tests the released pair, not the
branch's code.

WordPress.org shows the button only to the plugin's committers until a
committer sets the preview to public in the **Advanced** view of the plugin's
page on WordPress.org. Check the preview there first, once per new blueprint.

The screenshots are generated from a demo site (see
[CONTRIBUTING.md](CONTRIBUTING.md#screenshots)). Regenerate them in the release
pull request when the release changes a screen they show, and look at every
one before committing.
