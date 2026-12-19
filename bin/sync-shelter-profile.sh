#!/usr/bin/env bash
#
# Make this plugin's copy of the shared ShelterKit shelter profile from a
# tagged release of https://github.com/jwincek/shelterkit-profile, or check
# that the copy is exactly what that release makes.
#
# The copy differs from the release in one way: the text domain. The source
# uses the placeholder domain shelterkit, and this rewrites it to the plugin's
# own, read from the Text Domain header of its main file. WordPress.org's
# Plugin Check treats a foreign domain as an error, and `wp i18n make-pot`
# extracts by domain, so the copy must carry its host's.
#
# It also sets the version in the main file's ShelterKit_Profile_Versions::
# register() call, which is what the registry compares at runtime and so must
# equal ShelterKit_Profile::VERSION.
#
# The copy is every file in the release's src/. This script is part of the
# release too: a sync replaces bin/sync-shelter-profile.sh with the release's
# own, and --check fails if they differ, so a plugin always makes and checks
# its copy the way the release it carries does.
#
# Usage:
#   bin/sync-shelter-profile.sh v1.4.0   # replace the copy with release v1.4.0
#   bin/sync-shelter-profile.sh          # re-make the copy from the release it carries
#   bin/sync-shelter-profile.sh --check  # fail unless the copy is exactly that release
#
# Environment:
#   SHELTERKIT_PROFILE_SOURCE  A local checkout of shelterkit-profile to use
#                              instead of cloning the tag. For developing the
#                              profile itself; its src/ is used as it stands.
#   SHELTERKIT_PROFILE_REPO    The repository to clone. Defaults to GitHub.
#
# The canonical copy of this script lives in the shelterkit-profile repository.
# Plugins carry the copy from the release they take, unchanged.

set -euo pipefail

REPO="${SHELTERKIT_PROFILE_REPO:-https://github.com/jwincek/shelterkit-profile.git}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="${ROOT}/includes/shelterkit"
SCRIPT="${ROOT}/bin/sync-shelter-profile.sh"

die() {
  echo "sync-shelter-profile: $*" >&2
  exit 1
}

check=0
want=""
case "${1:-}" in
  --check) check=1 ;;
  "") ;;
  v[0-9]*.[0-9]*.[0-9]* | [0-9]*.[0-9]*.[0-9]*) want="${1#v}" ;;
  *) die "unknown argument '$1'. Pass a release such as v1.4.0, or --check." ;;
esac

# The plugin's main file is the one with a Plugin Name header. Never derive
# anything from the directory name: CI clones into a folder named after the
# repository.
main=""
for f in "${ROOT}"/*.php; do
  if grep -qE '^[[:space:]/*#@]*Plugin Name:' "$f"; then
    [ -z "$main" ] || die "more than one file in ${ROOT} has a Plugin Name header."
    main="$f"
  fi
done
[ -n "$main" ] || die "no file in ${ROOT} has a Plugin Name header."

domain="$(sed -n 's/^[[:space:]/*#@]*Text Domain:[[:space:]]*//p' "$main" | head -1 | tr -d '[:space:]')"
printf '%s' "$domain" | grep -qE '^[a-z0-9-]+$' \
  || die "$(basename "$main") has no usable Text Domain header (found '${domain}')."
[ "$domain" != "shelterkit" ] || die "the plugin's text domain is the source's placeholder."

# The version of a profile class file, from its VERSION constant.
version_of() {
  sed -n "s/^[[:space:]]*public const VERSION = '\([0-9.]*\)';.*/\1/p" "$1" | head -1
}

carried=""
[ -f "${DEST}/class-shelterkit-profile.php" ] && carried="$(version_of "${DEST}/class-shelterkit-profile.php")"

if [ -z "$want" ]; then
  if [ -n "${SHELTERKIT_PROFILE_SOURCE:-}" ] && [ "$check" -eq 0 ]; then
    want="$(version_of "${SHELTERKIT_PROFILE_SOURCE}/src/class-shelterkit-profile.php")"
  else
    want="$carried"
  fi
  [ -n "$want" ] || die "this plugin carries no copy yet. Name a release, such as v1.4.0."
fi

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

if [ -n "${SHELTERKIT_PROFILE_SOURCE:-}" ]; then
  src="${SHELTERKIT_PROFILE_SOURCE}/src"
  [ -d "$src" ] || die "SHELTERKIT_PROFILE_SOURCE has no src/ directory."
else
  # Fetch the tag's ref rather than clone --branch: a shallow clone of an
  # annotated tag warns "is not a commit!", though it works.
  git init --quiet "${tmp}/repo" \
    && git -C "${tmp}/repo" fetch --quiet --depth 1 --no-tags "$REPO" "refs/tags/v${want}" \
    && git -C "${tmp}/repo" -c advice.detachedHead=false checkout --quiet FETCH_HEAD \
    || die "could not fetch release v${want} from ${REPO}."
  src="${tmp}/repo/src"
fi

got="$(version_of "${src}/class-shelterkit-profile.php")"
[ "$got" = "$want" ] || die "release v${want} declares ShelterKit_Profile::VERSION '${got}'."

# The profile is whatever the release's src/ holds.
FILES=""
for f in "${src}"/*; do
  if [ -f "$f" ]; then FILES="${FILES} $(basename "$f")"; fi
done

# The release's own copy of this script. Releases before 1.5.0 kept it in
# bin/ too, but did not check it.
release_script="${src}/../bin/sync-shelter-profile.sh"
[ -f "$release_script" ] || release_script=""

# Make the copy: the source with its placeholder domain replaced. The quoted
# 'shelterkit' appears in the source only as a text domain (the source
# repository's tests enforce that), so nothing else is touched.
mkdir -p "${tmp}/out"
for f in $FILES; do
  LC_ALL=C sed "s/'shelterkit'/'${domain}'/g" "${src}/${f}" > "${tmp}/out/${f}"
  if grep -q "'shelterkit'" "${tmp}/out/${f}"; then
    die "the placeholder domain survived in ${f}."
  fi
done

registered() {
  sed -n "s/.*ShelterKit_Profile_Versions::register([[:space:]]*'\([^']*\)'.*/\1/p" "$main"
}
calls="$(grep -c 'ShelterKit_Profile_Versions::register(' "$main" || true)"
[ "$calls" = "1" ] || die "$(basename "$main") must call ShelterKit_Profile_Versions::register() exactly once (found ${calls})."

if [ "$check" -eq 1 ]; then
  fail=0
  for f in $FILES; do
    if [ ! -f "${DEST}/${f}" ]; then
      echo "MISSING  includes/shelterkit/${f}" >&2
      fail=1
    elif ! cmp -s "${tmp}/out/${f}" "${DEST}/${f}"; then
      echo "DIFFERS  includes/shelterkit/${f} is not what release v${want} makes:" >&2
      diff -u "${tmp}/out/${f}" "${DEST}/${f}" | head -40 >&2 || true
      fail=1
    fi
  done
  for f in "${DEST}"/*; do
    [ -e "$f" ] || continue
    case " $FILES " in
      *" $(basename "$f") "*) ;;
      *) echo "EXTRA    includes/shelterkit/$(basename "$f") is not part of the profile." >&2; fail=1 ;;
    esac
  done
  if [ "$(registered)" != "$want" ]; then
    echo "VERSION  $(basename "$main") registers '$(registered)', but the copy is ${want}." >&2
    fail=1
  fi
  if [ -n "$release_script" ] && ! cmp -s "$release_script" "$SCRIPT"; then
    echo "DIFFERS  bin/sync-shelter-profile.sh is not release v${want}'s copy of it." >&2
    fail=1
  fi
  if [ "$fail" -ne 0 ]; then
    echo "" >&2
    echo "The copy must be exactly what a release makes. To change the profile, change" >&2
    echo "jwincek/shelterkit-profile, tag a release, then run bin/sync-shelter-profile.sh vX.Y.Z." >&2
    exit 1
  fi
  echo "includes/shelterkit is release v${want} with text domain '${domain}'."

  # A newer release is worth knowing about, but is not an error: plugins take
  # one up when they are ready to.
  if [ -z "${SHELTERKIT_PROFILE_SOURCE:-}" ]; then
    newest="$(git ls-remote --tags --refs "$REPO" 'v*' 2>/dev/null \
      | sed -n 's#.*refs/tags/v\([0-9][0-9]*\.[0-9][0-9]*\.[0-9][0-9]*\)$#\1#p' \
      | sort -t. -k1,1n -k2,2n -k3,3n | tail -1)"
    if [ -n "$newest" ] && [ "$newest" != "$want" ]; then
      highest="$(printf '%s\n%s\n' "$newest" "$want" | sort -t. -k1,1n -k2,2n -k3,3n | tail -1)"
      if [ "$highest" = "$newest" ]; then
        msg="shelterkit-profile v${newest} is available; this plugin carries v${want}."
        if [ -n "${GITHUB_ACTIONS:-}" ]; then echo "::notice::${msg}"; else echo "$msg"; fi
      fi
    fi
  fi
  exit 0
fi

mkdir -p "$DEST"
for f in $FILES; do
  cp "${tmp}/out/${f}" "${DEST}/${f}"
done
perl -i -pe "s/(ShelterKit_Profile_Versions::register\\(\\s*')[^']*(')/\${1}${want}\${2}/" "$main"
[ "$(registered)" = "$want" ] || die "could not set the version in $(basename "$main")'s register() call."

echo "includes/shelterkit is now release v${want} with text domain '${domain}'."
if [ -n "$carried" ] && [ "$carried" != "$want" ]; then
  echo "It was ${carried}. Regenerate the POT: the profile's strings are part of it."
fi

# Last, because it replaces the file running now. A rename gives the new
# script a new file, and bash goes on reading the old one to the end.
if [ -n "$release_script" ] && ! cmp -s "$release_script" "$SCRIPT"; then
  cp "$release_script" "${SCRIPT}.new"
  chmod +x "${SCRIPT}.new"
  mv -f "${SCRIPT}.new" "$SCRIPT"
  echo "bin/sync-shelter-profile.sh is now release v${want}'s copy."
fi
