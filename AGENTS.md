# AGENTS.md

How coding agents should work on ShelterKit Pets. Read
[CONTRIBUTING.md](CONTRIBUTING.md) before changing anything: it covers setup,
the quality checks, how the code is organised, the habits the code relies on,
and the names that must never change. [RELEASING.md](RELEASING.md) covers
releases, and [tests/README.md](tests/README.md) the test suites. This file
lists what is easy to get wrong despite them.

## Files this repository only carries

- **`includes/shelterkit/` and `bin/sync-shelter-profile.sh`** are copies from
  [shelterkit-profile](https://github.com/jwincek/shelterkit-profile).
- **Every script in `bin/` that starts with the shelterkit-dev notice** is a
  copy from [shelterkit-dev](https://github.com/jwincek/shelterkit-dev):
  `build-dist.sh`, `check-screenshots.sh`, `install-wp-tests.sh`,
  `sync-shelterkit-dev.sh` and `versions.php`.

Never edit either kind here: CI compares each copy with the release it claims
to be, and fails on any difference. Change the source repository, release it,
then sync, as CONTRIBUTING's "The shared ShelterKit files" explains.

## What fails quietly, or late

- **No real Petstablished requests,** in a test, a script or CI. A request
  needs a shelter's API key and returns adopters' personal details. Answer
  HTTP in a test with a `pre_http_request` filter, as `SyncAdoptionsTest`
  does.
- **Validator checks keep their numbers.** Tests and docs refer to
  `bin/validate-config.php`'s checks by number, so a retired check stays in
  the list as "(Retired: ...)", and a new one takes the next free number.
- **Pets commits no translation template.** A step elsewhere that says to
  regenerate the POT, such as in a shelterkit-profile release, is for the
  plugins that commit one.
- **After changing `composer.json`, refresh only the lock's hash:**
  `composer update --lock --no-install --no-scripts --no-plugins`. Then check
  that `composer.lock` changed only its `content-hash`: a Composer older than
  the one that wrote the lock also rewrites `plugin-api-version`, which should
  be put back.
- **A fix comes with the test that would have caught it,** and that test fails
  once the fix is reverted. Try it. CONTRIBUTING's "Tests" section says why.

## Pull requests and releases

A person reviews and merges pull requests, and decides when to release. Agents
prepare both, and don't merge.

- **Work on a branch** and open a pull request. `main` is what releases are
  tagged from.
- **Never push a `v*` tag unless asked.** It starts the release workflow,
  which publishes to GitHub and WordPress.org.
- **Add an entry under `## [Unreleased]` in [CHANGELOG.md](CHANGELOG.md)** for
  anything a site, a developer or a contributor would notice. Tooling and CI
  changes go under `### Internal`; a change only to docs needs none.
- **Put every `@` word in backticks** in commit messages, pull request
  descriptions, issues, comments and release notes, docblock tags such as
  `@since` and `@param` included. GitHub links a bare one to the account of
  that name, and in a pull request, issue or comment notifies that person.

## This repository is public

Nothing about a particular shelter, site, person or machine goes into code,
tests, fixtures, commits, pull requests or issues: no real pet, adopter or
staff data, no API keys, no site URLs, no local paths. Invent example data.

## Markdown

Hard-wrap Markdown at about 79 columns, like the other docs here.
