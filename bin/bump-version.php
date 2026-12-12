<?php
/**
 * Version bumper for ShelterKit Pets.
 *
 * The plugin version is declared in a lot of places — the header, the
 * PETSYNC_VERSION constant, readme.txt's Stable tag, package.json, package-lock.json,
 * and one per block.json. Hand-editing that many files per release is how the
 * header and Stable tag drift apart, and a Stable tag that doesn't match the
 * tagged release makes WordPress.org serve the wrong code or nothing at all.
 *
 * This rewrites all of them from a single argument. `bin/validate-config.php`
 * check 8 fails the build if they ever disagree again.
 *
 * Usage:
 *   php bin/bump-version.php 1.0.1
 *   php bin/bump-version.php 1.0.1 --dry-run
 *
 * Note: block.json versions are core's asset cache-buster (wp-includes/blocks.php).
 * They are kept in lockstep with the plugin version deliberately — that way every
 * release busts block asset caches, which is what you want when a release can
 * change any block's CSS or view.js.
 *
 * Exit code: 1 on bad input or if nothing could be written.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

$root = dirname( __DIR__ );
$args = array_slice( $argv, 1 );

$dry_run = in_array( '--dry-run', $args, true );
$version = null;

foreach ( $args as $arg ) {
	if ( ! str_starts_with( $arg, '--' ) ) {
		$version = $arg;
		break;
	}
}

if ( null === $version ) {
	fwrite( STDERR, "Usage: php bin/bump-version.php <version> [--dry-run]\n" );
	exit( 1 );
}

// WordPress.org sorts versions with PHP's version_compare, which wants a plain
// dotted numeric form. Reject anything it would order unpredictably.
if ( ! preg_match( '/^\d+\.\d+(\.\d+)?$/', $version ) ) {
	fwrite( STDERR, "Error: '$version' is not a dotted numeric version (e.g. 1.0.1).\n" );
	exit( 1 );
}

// The main plugin file, identified by its "Plugin Name:" header, as
// validate-config.php and build-dist.sh do. Deriving it from the directory
// name missed the header and PETSYNC_VERSION in any checkout not named
// shelterkit-pets (a worktree, or a clone named after the repository) while
// still bumping the other 23 files, which validator check 8 then reported.
$main_file = $root . '/shelterkit-pets.php';
foreach ( glob( $root . '/*.php' ) ?: [] as $candidate ) {
	$head = (string) file_get_contents( $candidate, false, null, 0, 8192 );
	if ( preg_match( '/^[ \t]*\*?[ \t]*Plugin Name:[ \t]*\S/mi', $head ) ) {
		$main_file = $candidate;
		break;
	}
}
$changes   = [];
$errors    = [];

/**
 * Apply a regex substitution to a file, recording what changed.
 *
 * @param string $path        Absolute file path.
 * @param string $pattern     Pattern with one capture group around the version.
 * @param string $replacement Replacement using $1/$2 backreferences.
 * @param string $label       Human label for output.
 * @param int    $limit       How many matches to replace; -1 for all.
 */
$patch = static function ( string $path, string $pattern, string $replacement, string $label, int $limit = 1 ) use ( $root, &$changes, &$errors, $dry_run ): void {
	if ( ! is_file( $path ) ) {
		$errors[] = "missing file: " . str_replace( $root . '/', '', $path );
		return;
	}

	$src = (string) file_get_contents( $path );
	$out = preg_replace( $pattern, $replacement, $src, $limit, $count );

	if ( null === $out || 0 === $count ) {
		$errors[] = "no match for $label in " . str_replace( $root . '/', '', $path );
		return;
	}

	if ( $out === $src ) {
		return; // Already at target version.
	}

	if ( ! $dry_run ) {
		file_put_contents( $path, $out );
	}
	$changes[] = str_replace( $root . '/', '', $path ) . "  ($label)";
};

// Plugin header — the source of truth.
$patch( $main_file, '/^(\s*\*\s*Version:\s*)\S+/m', '${1}' . $version, 'header' );

// Runtime constant.
$patch( $main_file, "/(define\(\s*'PETSYNC_VERSION'\s*,\s*')[^']+(')/", '${1}' . $version . '${2}', 'constant' );

// readme.txt Stable tag — the one WordPress.org actually reads.
$patch( $root . '/readme.txt', '/^(Stable tag:\s*)\S+/mi', '${1}' . $version, 'Stable tag' );

// package.json.
$patch( $root . '/package.json', '/("version"\s*:\s*")[^"]+(")/', '${1}' . $version . '${2}', 'package.json' );

// package-lock.json repeats it twice: at the top, and for the root package
// under packages[""]. npm rewrites both only when it regenerates the lock, so
// every release before 2.1.0 left them behind.
$patch( $root . '/package-lock.json', '/("version"\s*:\s*")[^"]+(")/', '${1}' . $version . '${2}', 'package-lock.json' );
$patch( $root . '/package-lock.json', '/("packages"\s*:\s*\{\s*""\s*:\s*\{[^{}]*?"version"\s*:\s*")[^"]+(")/', '${1}' . $version . '${2}', 'package-lock.json root package' );

// Every block.json — core uses this as the block's asset version.
foreach ( glob( $root . '/blocks/*/block.json' ) ?: [] as $block_json ) {
	$patch( $block_json, '/("version"\s*:\s*")[^"]+(")/', '${1}' . $version . '${2}', 'block asset version' );
}

// The Live Preview blueprint fetches the demo shelter and its loader from
// GitHub at this release's tag, so the preview runs the loader that matches
// the plugin WordPress.org installs. Every ref, not just the first.
$patch( $root . '/.wordpress-org/blueprints/blueprint.json', '/("ref"\s*:\s*"v)[^"]+(")/', '${1}' . $version . '${2}', 'Live Preview demo ref', -1 );

// ── Report ───────────────────────────────────────────────────────────────────
$prefix = $dry_run ? '[dry-run] ' : '';

if ( $changes ) {
	echo $prefix . 'Set version ' . $version . ' in ' . count( $changes ) . " file(s):\n";
	foreach ( $changes as $c ) {
		echo "  $c\n";
	}
} else {
	echo $prefix . "Everything already at $version — nothing to do.\n";
}

if ( $errors ) {
	echo "\nProblems:\n";
	foreach ( $errors as $e ) {
		echo "  ! $e\n";
	}
	exit( 1 );
}

if ( ! $dry_run ) {
	echo "\nNext: update the CHANGELOG.md and readme.txt changelog sections by hand,\n";
	echo "then run `php bin/validate-config.php` to confirm everything agrees.\n";
}
