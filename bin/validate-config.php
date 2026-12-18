<?php
/**
 * Config-contract validator for ShelterKit Pets.
 *
 * Static analysis — no WordPress, no Composer dependencies. It cross-checks
 * the JSON config (config/*.json) against the PHP that consumes it, catching
 * the config-drift bug classes a config-driven plugin is most exposed to:
 *
 *   1. config-path  — every Config::get_path()/get_item() string literal
 *                     resolves to a real key (would have caught the
 *                     entities.pet -> entities.vcps_pet rename regression).
 *   2. computed     — entities.json `computed` keys <-> Pet_Hydrator::
 *                     compute_field() match arms (a declared computed field
 *                     with no arm silently hydrates to null).
 *   3. profiles     — every name in summary/grid/comparison_fields and in
 *                     staff_only_fields resolves to a real
 *                     base/taxonomy/field/api_field/computed field.
 *   4. abilities    — every abilities.json ability has a resolvable callback
 *                     and a known permission; no dead callback mappings.
 *   5. taxonomies   — entity taxonomies reference real taxonomies, and every
 *                     attribute_terms key is a declared entity field.
 *   6. interactivity (heuristic) — actions.X / callbacks.X referenced in
 *                     block render.php are defined in a view.js / store.
 *   7. hash-coverage — every literal $data['key'] the sync reads is in
 *                     get_consumed_api_keys(), so the change-detection hash
 *                     can't silently miss a field (stale-display risk).
 *   8. versions      — the plugin header, PETSYNC_VERSION, readme.txt's
 *                     Stable tag, package.json, every block.json and the
 *                     Live Preview blueprint's release tag agree.
 *   9. screenshots   — readme captions pair with the screenshot-N files in
 *                     .wordpress-org/ (a warning until the files exist).
 *  10. uninstall-namespaces — uninstall.php knows every wp_theme name the
 *                     plugin has filed Site Editor customizations under.
 *  11. api-shapes    — the provider response paths Pet_Hydrator resolves are
 *                     declared and well-formed.
 *  12. wp-tested     — readme.txt's "Requires at least" and "Tested up to"
 *                     match the floor and ceiling of the CI matrix, so both
 *                     claims are backed by a suite that actually ran.
 *  13. block-controls — attributes and their controls agree in BOTH
 *                     directions: every attribute the server honours can be
 *                     set in the editor, and every control the editor offers
 *                     is read by something.
 *  14. post-types    — postType comparisons in editor scripts name a post
 *                     type that actually exists.
 *  15. svg-directives — no Interactivity directive sits on or inside an
 *                     <svg>, which the server-side processor refuses with a
 *                     notice on every render.
 *  16. uninstall-taxonomies — uninstall.php deletes every taxonomy
 *                     taxonomies.json declares.
 *  17. directive-ids — a second watch, init or run directive on one element
 *                     is told apart with three hyphens, not two.
 *  18. single-choice — a single_choice taxonomy shows its admin column, which
 *                     Quick Edit's dropdown hangs off, and add_new_in_editor
 *                     appears only on a single_choice taxonomy.
 *  19. wporg-blocks  — every block.json is one the WordPress.org listing
 *                     accepts, with a title, description and dashicon, and a
 *                     registerBlockType() call passes only behaviour (edit,
 *                     save, deprecated, transforms, merge), never metadata.
 *  20. block-supports — every supports.typography key in block.json is one
 *                     WordPress reads.
 *  21. block-text    — a text setting with a translated default declares no
 *                     default in block.json, and reads through
 *                     petsync_block_text().
 *  22. labels        — every post type, taxonomy, editor field, editor panel
 *                     and ability the config declares has translated words
 *                     in Petsync\Core\Labels, and the config holds none.
 *
 * Usage:
 *   php bin/validate-config.php [--format=human|json]
 *
 * Exit code: 1 if any ERROR-level issue is found (warnings do not fail CI).
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

$root   = dirname( __DIR__ );
$format = 'human';
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( str_starts_with( $arg, '--format=' ) ) {
		$format = substr( $arg, strlen( '--format=' ) );
	}
}

/** Collected issues: each ['level' => 'error'|'warning', 'check' => string, 'message' => string]. */
$issues = [];

/** Record an issue. */
$add = static function ( string $level, string $check, string $message ) use ( &$issues ): void {
	$issues[] = compact( 'level', 'check', 'message' );
};

/** Load + decode a config JSON file (no $ref resolution — only top-level keys are checked). */
$load_json = static function ( string $rel ) use ( $root, $add ): ?array {
	$path = $root . '/' . $rel;
	if ( ! is_file( $path ) ) {
		$add( 'error', 'config', "Missing config file: $rel" );
		return null;
	}
	$data = json_decode( (string) file_get_contents( $path ), true );
	if ( ! is_array( $data ) ) {
		$add( 'error', 'config', "Invalid JSON in $rel: " . json_last_error_msg() );
		return null;
	}
	return $data;
};

/** Read a PHP/JS source file as text. */
$read = static function ( string $rel ) use ( $root ): string {
	$path = $root . '/' . $rel;
	return is_file( $path ) ? (string) file_get_contents( $path ) : '';
};

// ── Load configs ────────────────────────────────────────────────────────────
$entities_json   = $load_json( 'config/entities.json' );
$abilities_json  = $load_json( 'config/abilities.json' );
$taxonomies_json = $load_json( 'config/taxonomies.json' );
$posttypes_json  = $load_json( 'config/post-types.json' );

$entity_key = 'vcps_pet';
$entity     = $entities_json['entities'][ $entity_key ] ?? null;
if ( null === $entity ) {
	$add( 'error', 'config', "entities.json has no '$entity_key' entity (key renamed?)." );
}

// ── Check 1: Config::get_path()/get_item() string literals resolve ───────────
$php_files = [];
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( $f->getExtension() === 'php' ) {
		$php_files[] = $f->getPathname();
	}
}
// The main plugin file, identified by its "Plugin Name:" header.
//
// Not hardcoded (it once pointed at the pre-rename petstablished-sync.php and
// was silently skipped by every check) and not derived from the directory name
// either — the checkout directory is not reliably the slug, since CI clones
// into a folder named after the repository. Only the header is authoritative.
$main_file = null;
foreach ( glob( $root . '/*.php' ) ?: [] as $candidate ) {
	$head = (string) file_get_contents( $candidate, false, null, 0, 8192 );
	if ( preg_match( '/^[ \t]*\*?[ \t]*Plugin Name:[ \t]*\S/mi', $head ) ) {
		$main_file = $candidate;
		break;
	}
}

if ( null === $main_file ) {
	$add( 'error', 'config', 'No PHP file at the repo root carries a "Plugin Name:" header — checks below will not cover the main plugin file.' );
} else {
	$php_files[] = $main_file;

	// WordPress.org requires the text domain to equal the slug, and the slug is
	// taken from the main file's name. A mismatch here is what makes
	// translations silently fail to load after a rename.
	$main_head   = (string) file_get_contents( $main_file, false, null, 0, 8192 );
	$slug        = basename( $main_file, '.php' );
	$text_domain = preg_match( '/^[ \t]*\*?[ \t]*Text Domain:[ \t]*(\S+)/mi', $main_head, $td ) ? $td[1] : null;

	if ( null === $text_domain ) {
		$add( 'error', 'config', 'No "Text Domain:" header in ' . basename( $main_file ) . '.' );
	} elseif ( $text_domain !== $slug ) {
		$add( 'error', 'config', "Text Domain '$text_domain' does not match the plugin slug '$slug' — WordPress.org requires them to be identical, and translations will not load." );
	}
}

foreach ( $php_files as $path ) {
	$src = (string) file_get_contents( $path );
	$rel = str_replace( $root . '/', '', $path );

	// Config::get_item( 'name', 'key' )
	if ( preg_match_all( "/Config::get_item\(\s*'([^']+)'\s*,\s*'([^']+)'/", $src, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $hit ) {
			$cfg = $load_json( "config/{$hit[1]}.json" );
			if ( is_array( $cfg ) && ! array_key_exists( $hit[2], $cfg ) ) {
				$add( 'error', 'config-path', "$rel: Config::get_item('{$hit[1]}', '{$hit[2]}') — key '{$hit[2]}' not in {$hit[1]}.json" );
			}
		}
	}

	// Config::get_path( 'name', 'dot.path' )
	if ( preg_match_all( "/Config::get_path\(\s*'([^']+)'\s*,\s*'([^']+)'/", $src, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $hit ) {
			$cfg = $load_json( "config/{$hit[1]}.json" );
			if ( ! is_array( $cfg ) ) {
				continue;
			}
			$node    = $cfg;
			$ok      = true;
			foreach ( explode( '.', $hit[2] ) as $seg ) {
				if ( ! is_array( $node ) || ! array_key_exists( $seg, $node ) ) {
					$ok = false;
					break;
				}
				$node = $node[ $seg ];
			}
			if ( ! $ok ) {
				$add( 'error', 'config-path', "$rel: Config::get_path('{$hit[1]}', '{$hit[2]}') — path does not resolve in {$hit[1]}.json" );
			}
		}
	}
}

// ── Build the valid field-name universe for this entity ──────────────────────
$base_fields    = [ 'id', 'name' ]; // Always emitted by Pet_Hydrator::hydrate().
$tax_keys       = array_keys( $entity['taxonomies'] ?? [] );
$field_keys     = array_keys( $entity['fields'] ?? [] );
$api_field_keys = array_keys( $entity['api_fields'] ?? [] );
$computed_keys  = array_keys( $entity['computed'] ?? [] );
$valid_fields   = array_merge( $base_fields, $tax_keys, $field_keys, $api_field_keys, $computed_keys );

// ── Check 2: computed dispatch coverage (entities.computed <-> compute_field) ─
$hydrator = $read( 'includes/core/class-pet-hydrator.php' );
$match_arms = [];
if ( preg_match( '/function compute_field\(.*?match\s*\(\s*\$name\s*\)\s*\{(.*?)\n\t\t\};/s', $hydrator, $mm ) ) {
	preg_match_all( "/'([a-z0-9_]+)'\s*=>/i", $mm[1], $am );
	$match_arms = $am[1];
} else {
	$add( 'warning', 'computed', 'Could not locate Pet_Hydrator::compute_field() match block to verify dispatch.' );
}
foreach ( $computed_keys as $ck ) {
	if ( $match_arms && ! in_array( $ck, $match_arms, true ) ) {
		$add( 'error', 'computed', "computed field '$ck' is declared in entities.json but has no arm in compute_field() — it will hydrate to null." );
	}
}
foreach ( $match_arms as $arm ) {
	if ( ! in_array( $arm, $computed_keys, true ) ) {
		$add( 'warning', 'computed', "compute_field() has a match arm '$arm' with no entities.json `computed` declaration — dead/unreachable via hydration." );
	}
}

// ── Check 3: profile field-list integrity ────────────────────────────────────
// staff_only_fields too: a misspelt name there would redact nothing and say
// nothing, which is the one way that list can fail.
foreach ( [ 'summary_fields', 'grid_fields', 'comparison_fields', 'staff_only_fields' ] as $list ) {
	foreach ( (array) ( $entity[ $list ] ?? [] ) as $name ) {
		if ( ! in_array( $name, $valid_fields, true ) ) {
			$add( 'error', 'profiles', "$list references '$name', which is not a declared base/taxonomy/field/api_field/computed field." );
		}
	}
}

// ── Check 4: ability callbacks + permissions ─────────────────────────────────
$ability_names = array_keys( $abilities_json['abilities'] ?? [] );
$provider      = $read( 'includes/abilities/class-provider.php' );

// Parse the resolve_callback() $explicit_map (name => FQN).
$explicit_map = [];
if ( preg_match( '/\$explicit_map\s*=\s*\[(.*?)\];/s', $provider, $em ) ) {
	if ( preg_match_all( "/'([^']+)'\s*=>\s*'([^']+)'/", $em[1], $pairs, PREG_SET_ORDER ) ) {
		foreach ( $pairs as $p ) {
			$explicit_map[ $p[1] ] = str_replace( '\\\\', '\\', $p[2] );
		}
	}
}

// Collect every function FQN defined in the ability files.
$defined_fns = [];
foreach ( glob( $root . '/includes/abilities/*.php' ) as $af ) {
	$src = (string) file_get_contents( $af );
	if ( ! preg_match( '/namespace\s+([^;]+);/', $src, $nm ) ) {
		continue;
	}
	$ns = trim( $nm[1] );
	if ( preg_match_all( '/^\s*function\s+(\w+)\s*\(/m', $src, $fm ) ) {
		foreach ( $fm[1] as $fn ) {
			$defined_fns[ $ns . '\\' . $fn ] = true;
		}
	}
}

$known_perms = [ 'public', 'logged_in', 'public_with_session', 'admin', 'manage_options', 'edit_posts', 'edit_pets' ];
foreach ( $ability_names as $name ) {
	if ( ! isset( $explicit_map[ $name ] ) ) {
		$add( 'error', 'abilities', "ability '$name' has no callback mapping in Provider::resolve_callback() \$explicit_map — it will not register." );
	} elseif ( ! isset( $defined_fns[ $explicit_map[ $name ] ] ) ) {
		$add( 'error', 'abilities', "ability '$name' maps to {$explicit_map[$name]}() which is not defined in includes/abilities/." );
	}
	$perm = $abilities_json['abilities'][ $name ]['permission'] ?? 'public';
	if ( is_string( $perm ) && ! in_array( $perm, $known_perms, true ) ) {
		$add( 'warning', 'abilities', "ability '$name' permission '$perm' is not a known keyword — falls through to current_user_can('$perm')." );
	}
}
// Dead mappings: explicit_map entries with no matching ability.
foreach ( array_keys( $explicit_map ) as $mapped ) {
	if ( ! in_array( $mapped, $ability_names, true ) ) {
		$add( 'warning', 'abilities', "Provider \$explicit_map maps '$mapped' but no such ability exists in abilities.json — dead mapping." );
	}
}

// ── Check 5: taxonomy + attribute_terms consistency ──────────────────────────
$registered_tax = array_keys( $taxonomies_json['taxonomies'] ?? [] );
foreach ( (array) ( $entity['taxonomies'] ?? [] ) as $key => $cfg ) {
	$tax = $cfg['taxonomy'] ?? null;
	if ( $tax && ! in_array( $tax, $registered_tax, true ) ) {
		$add( 'error', 'taxonomies', "entity taxonomy '$key' => '$tax' is not registered in taxonomies.json." );
	}
}
// Provider maps: one file per platform, each holding that platform's spelling.
// Validating all of them means a new provider is checked the day it is added,
// not the day its pets come out blank.
$providers = [];
foreach ( glob( __DIR__ . '/../config/providers/*.json' ) ?: [] as $pfile ) {
	$decoded = json_decode( (string) file_get_contents( $pfile ), true );
	if ( ! is_array( $decoded ) ) {
		$add( 'error', 'providers', 'config/providers/' . basename( $pfile ) . ' is not valid JSON.' );
		continue;
	}
	$providers[ basename( $pfile, '.json' ) ] = $decoded;
}
if ( empty( $providers ) ) {
	$add( 'error', 'providers', 'config/providers/ holds no maps — no synced pet could resolve a single field.' );
}

$attr_tax = $entity['attribute_taxonomy'] ?? null;
if ( $attr_tax && ! in_array( $attr_tax, $registered_tax, true ) ) {
	$add( 'error', 'taxonomies', "attribute_taxonomy '$attr_tax' is not registered in taxonomies.json." );
}

// A provider's taxonomies map drives every single-value term the sync writes.
// An unregistered target means wp_set_object_terms() silently writes nothing.
// A value map translates a provider's vocabulary into ours ('f' => 'Female').
// A malformed one is silent: apply_values() simply matches nothing and the raw
// provider value passes through, so 'f' becomes a vcps_pet_sex term called "f".
$check_values = static function ( $values, string $where ) use ( $add ): void {
	if ( ! is_array( $values ) || [] === $values ) {
		$add( 'error', 'providers', "$where declares an empty or non-array 'values' — it would translate nothing." );
		return;
	}
	$seen = [];
	foreach ( $values as $from => $to ) {
		if ( ! is_string( $to ) || '' === trim( $to ) ) {
			$add( 'error', 'providers', "$where maps '$from' to an empty or non-string value." );
		}
		// apply_values() matches case- and whitespace-insensitively, so two
		// keys differing only in case would make the winner arbitrary.
		$norm = strtolower( trim( (string) $from ) );
		if ( isset( $seen[ $norm ] ) ) {
			$add( 'error', 'providers', "$where has two 'values' keys that differ only in case or whitespace ('{$seen[ $norm ]}' and '$from') — matching is case-insensitive, so which one wins is arbitrary." );
		}
		$seen[ $norm ] = $from;
	}
};

foreach ( $providers as $pslug => $pmap ) {
	$tax_source_map = (array) ( $pmap['taxonomies'] ?? [] );
	if ( empty( $tax_source_map ) ) {
		$add( 'error', 'providers', "providers/$pslug.json has no taxonomies map — a sync from it would assign no single-value terms at all." );
	}
	foreach ( $tax_source_map as $src_key => $cfg ) {
		// Either a bare taxonomy slug or { "to": …, "values": { … } }.
		if ( is_string( $cfg ) ) {
			$tax = $cfg;
		} elseif ( is_array( $cfg ) && isset( $cfg['to'] ) && is_string( $cfg['to'] ) ) {
			$tax = $cfg['to'];
			if ( array_key_exists( 'values', $cfg ) ) {
				$check_values( $cfg['values'], "providers/$pslug.json taxonomies.$src_key" );
			}
		} else {
			$add( 'error', 'providers', "providers/$pslug.json taxonomies.$src_key must be a taxonomy slug or an object with a 'to'." );
			continue;
		}
		if ( ! in_array( $tax, $registered_tax, true ) ) {
			$add( 'error', 'providers', "providers/$pslug.json maps '$src_key' => '$tax', which is not registered in taxonomies.json." );
		}
	}
}
// A provider map names canonical fields on the left. A typo there is invisible
// at runtime — the hydrator simply never finds the field and leaves it '', which
// looks exactly like a provider that does not carry it.
foreach ( $providers as $pslug => $pmap ) {
	// Checked against api_fields + fields ONLY, not $valid_fields. A computed
	// field is derived from other data, so the hydrator never looks for it in a
	// provider response — mapping 'description' (computed from post_content)
	// looked valid against $valid_fields and hydrated nothing.
	$mappable = array_merge(
		array_keys( (array) ( $entity['api_fields'] ?? [] ) ),
		array_keys( (array) ( $entity['fields'] ?? [] ) )
	);
	foreach ( (array) ( $pmap['fields'] ?? [] ) as $field => $cfg ) {
		if ( ! in_array( $field, $mappable, true ) ) {
			$hint = in_array( $field, $computed_keys, true )
				? " — it is a computed field, derived rather than read from a response"
				: '';
			$add( 'error', 'providers', "providers/$pslug.json maps '$field', which is not a declared entity field$hint — it would hydrate nothing." );
		}
		if ( empty( $cfg['from'] ) || ! is_string( $cfg['from'] ) ) {
			$add( 'error', 'providers', "providers/$pslug.json field '$field' needs a non-empty string 'from'." );
		}
		if ( array_key_exists( 'values', (array) $cfg ) ) {
			$check_values( $cfg['values'], "providers/$pslug.json fields.$field" );
		}
		// `invert` flips a resolved tristate. On anything else the hydrator
		// ignores it, so a map could declare a polarity that silently does not
		// apply — and polarity is the one thing this codebase has already
		// shipped backwards (4838f0a).
		if ( array_key_exists( 'invert', (array) $cfg ) ) {
			if ( ! is_bool( $cfg['invert'] ) ) {
				$add( 'error', 'providers', "providers/$pslug.json fields.$field has a non-boolean 'invert'." );
			}
			$declared_type = $entity['api_fields'][ $field ]['type'] ?? '';
			if ( 'tristate' !== $declared_type ) {
				$add( 'error', 'providers', "providers/$pslug.json fields.$field declares 'invert' but the field is type '$declared_type', not tristate — the inversion would be silently ignored." );
			}
		}
	}
}

// The post section drives post_title / post_content / post_status, and appends
// add a second term to a taxonomy. Both are provider keys, so only the roles and
// targets can be checked here — but a missing title or content key is fatal:
// every synced pet would come in called "Unnamed Pet" with an empty body.
foreach ( $providers as $pslug => $pmap ) {
	$post_keys = (array) ( $pmap['post'] ?? [] );
	foreach ( [ 'title', 'content' ] as $role ) {
		if ( empty( $post_keys[ $role ] ) || ! is_string( $post_keys[ $role ] ) ) {
			$add( 'error', 'providers', "providers/$pslug.json declares no post.$role — every pet synced from it would have an empty post_$role." );
		}
	}
	foreach ( array_keys( $post_keys ) as $role ) {
		if ( ! in_array( $role, [ 'title', 'content', 'private_when' ], true ) ) {
			$add( 'warning', 'providers', "providers/$pslug.json declares post.$role, which the sync does not read." );
		}
	}
	if ( empty( $pmap['identity'] ) || ! is_string( $pmap['identity'] ) ) {
		$add( 'error', 'providers', "providers/$pslug.json declares no 'identity' — the sync could not tell one pet from another, and every sync would re-create every pet." );
	}
	foreach ( (array) ( $pmap['appends'] ?? [] ) as $src => $tax ) {
		if ( ! in_array( $tax, $registered_tax, true ) ) {
			$add( 'error', 'providers', "providers/$pslug.json appends '$src' to '$tax', which is not registered in taxonomies.json." );
		}
	}
	// adoptions is optional. Declared, it must name the status, or
	// Provider_Map::adoptions() quietly treats the provider as having none and
	// the sync never learns of an adoption.
	if ( array_key_exists( 'adoptions', $pmap ) ) {
		$adoptions = $pmap['adoptions'];
		if ( ! is_array( $adoptions ) || ! is_string( $adoptions['status'] ?? null ) || '' === trim( $adoptions['status'] ) ) {
			$add( 'error', 'providers', "providers/$pslug.json declares adoptions without a non-empty string 'status' — the sync would never ask which pets were adopted." );
		} elseif ( array_key_exists( 'date', $adoptions ) && ( ! is_string( $adoptions['date'] ) || '' === trim( $adoptions['date'] ) ) ) {
			$add( 'error', 'providers', "providers/$pslug.json adoptions.date must be a non-empty string key, or be left out." );
		}
		foreach ( array_keys( is_array( $adoptions ) ? $adoptions : [] ) as $role ) {
			if ( ! in_array( $role, [ 'status', 'date' ], true ) ) {
				$add( 'warning', 'providers', "providers/$pslug.json declares adoptions.$role, which the sync does not read." );
			}
		}
	}
}

// attribute_terms is keyed on OUR field names, not the provider's, because the
// terms are derived from the hydrated entity. Checking it against $api_keys
// would compare the two sides of the very indirection this replaced.
foreach ( array_keys( (array) ( $entity['attribute_terms'] ?? [] ) ) as $field ) {
	if ( ! in_array( $field, $valid_fields, true ) ) {
		$add( 'error', 'taxonomies', "attribute_terms key '$field' is not a declared entity field — the term would never be applied." );
	}
}

// ── Check 5b: editable_fields are real, grouped, and readable back ───────────
// Manual entry writes post meta that Pet_Hydrator reads in preference to the
// API snapshot. A field declared editable but missing from api_fields would be
// written by the editor and never read back — a silent data black hole.
$editable_fields = (array) ( $entity['editable_fields'] ?? [] );
$editable_groups = (array) ( $entity['editable_field_groups'] ?? [] );
$api_field_names = array_keys( (array) ( $entity['api_fields'] ?? [] ) );
// An editable field may be backed by a provider mapping (api_fields) or by
// storage in its own right (fields, e.g. gallery_ids). Either is readable back;
// neither means the editor writes into a void.
$entity_field_names = array_keys( (array) ( $entity['fields'] ?? [] ) );
$backed_names       = array_merge( $api_field_names, $entity_field_names );

foreach ( $editable_fields as $field => $cfg ) {
	if ( ! in_array( $field, $backed_names, true ) ) {
		$add( 'error', 'editable-fields', "editable_fields '$field' is declared in neither api_fields nor fields — the editor would write meta the hydrator never reads back." );
	}

	$group = $cfg['group'] ?? null;
	if ( null === $group || ! in_array( $group, $editable_groups, true ) ) {
		$add( 'error', 'editable-fields', "editable_fields '$field' is in group '" . ( $group ?? '(none)' ) . "', which is not declared in editable_field_groups — its panel would never render." );
	}

	$control = $cfg['control'] ?? 'text';
	if ( ! in_array( $control, [ 'text', 'url', 'textarea', 'tristate', 'media' ], true ) ) {
		$add( 'error', 'editable-fields', "editable_fields '$field' uses control '$control', which assets/js/pet-fields.js does not implement (it would silently fall back to a text input)." );
	}

	// A tristate control on a non-tristate field (or the reverse) round-trips
	// badly: the hydrator casts by the api_fields type, not the control.
	$declared_type = $entity['api_fields'][ $field ]['type'] ?? ( $entity['fields'][ $field ]['type'] ?? null );
	if ( null !== $declared_type ) {
		$is_tristate_control = 'tristate' === $control;
		$is_tristate_type    = 'tristate' === $declared_type;
		if ( $is_tristate_control !== $is_tristate_type ) {
			$add( 'warning', 'editable-fields', "editable_fields '$field' uses control '$control' but api_fields declares type '$declared_type' — the hydrator casts by type, so the two should agree." );
		}
	}
}

// A group with no fields renders an empty panel.
foreach ( $editable_groups as $group_slug ) {
	$used = array_filter( $editable_fields, static fn( $c ) => ( $c['group'] ?? null ) === $group_slug );
	if ( ! $used ) {
		$add( 'warning', 'editable-fields', "editable_field_groups '$group_slug' has no fields — it would render an empty panel." );
	}
}

// ── Check 6: interactivity state/action/callback references resolve ──────────
//
// Failures in this layer are silent: a directive naming something no store
// defines throws nothing, logs nothing, and fails no test. It simply does not
// work in the browser. Nothing else in CI can see that, which is why this check
// earns its complexity.
//
// The previous version of this check was namespace-blind — it pooled every
// store's method names into one flat set, so a reference in petsync/slider was
// satisfied by a definition in petsync/grid. It also only looked at `actions.`
// and `callbacks.`, never `state.`, which is where derived getters live. Both
// gaps hid a real bug (a hero-image crossfade that never fired), so the check is
// now resolved per namespace and covers all three kinds.

/** Blank out comments, preserving byte offsets so line numbers stay correct. */
$ia_strip = static function ( string $s ): string {
	$blank = static fn( array $m ): string => preg_replace( '/[^\n]/', ' ', $m[0] );
	$s     = preg_replace_callback( '#/\*.*?\*/#s', $blank, $s );
	$s     = preg_replace_callback( '#^\s*//[^\n]*#m', $blank, $s );
	$s     = preg_replace_callback( '#<!--.*?-->#s', $blank, $s );
	return $s;
};

/** $i points at '{'; return the offset just past its match, string-aware. */
$ia_brace = static function ( string $s, int $i ): int {
	$d = 0; $n = strlen( $s ); $in = false; $q = '';
	while ( $i < $n ) {
		$c = $s[ $i ];
		if ( $in ) {
			if ( '\\' === $c ) { $i += 2; continue; }
			if ( $c === $q ) { $in = false; }
		} elseif ( '"' === $c || "'" === $c || '`' === $c ) {
			$in = true; $q = $c;
		} elseif ( '{' === $c ) { ++$d;
		} elseif ( '}' === $c ) { if ( 0 === --$d ) { return $i + 1; } }
		++$i;
	}
	return $n;
};

/** Top-level keys of an object-literal body (outer braces already removed). */
$ia_keys = static function ( string $body ): array {
	$keys = []; $i = 0; $n = strlen( $body ); $depth = 0;
	$in = false; $q = ''; $item_start = true;
	while ( $i < $n ) {
		$c = $body[ $i ];
		if ( $in ) {
			if ( '\\' === $c ) { $i += 2; continue; }
			if ( $c === $q ) { $in = false; }
			++$i; continue;
		}
		if ( '"' === $c || "'" === $c || '`' === $c ) { $in = true; $q = $c; ++$i; continue; }
		if ( '{' === $c || '[' === $c || '(' === $c ) { ++$depth; ++$i; continue; }
		if ( '}' === $c || ']' === $c || ')' === $c ) { --$depth; ++$i; continue; }
		if ( 0 === $depth ) {
			if ( $item_start && preg_match( '/^\s*(?:(?:async|get|set)\s+)*\*?\s*([A-Za-z_$][\w$]*)\s*(?=[:(])/', substr( $body, $i ), $m ) ) {
				$keys[]     = $m[1];
				$i         += strlen( $m[0] );
				$item_start = false;
				continue;
			}
			if ( ',' === $c ) { $item_start = true; }
		}
		++$i;
	}
	return $keys;
};

// What each namespace defines, from JS stores…
$ia_defined = [];
foreach ( array_merge(
	glob( $root . '/assets/js/*.js' ),
	glob( $root . '/assets/js/interactivity/*.js' ),
	glob( $root . '/blocks/*/view.js' )
) as $jf ) {
	$src = $ia_strip( (string) file_get_contents( $jf ) );
	if ( ! preg_match_all( '/store\(\s*[\'"]([\w\/-]+)[\'"]\s*,\s*\{/', $src, $sm, PREG_OFFSET_CAPTURE ) ) {
		continue;
	}
	foreach ( $sm[0] as $k => $whole ) {
		$ns   = $sm[1][ $k ][0];
		$ob   = strpos( $src, '{', $whole[1] + strlen( $whole[0] ) - 1 );
		$body = substr( $src, $ob + 1, $ia_brace( $src, $ob ) - $ob - 2 );
		foreach ( [ 'state', 'actions', 'callbacks' ] as $kind ) {
			if ( ! preg_match( '/(^|[,{\s])' . $kind . '\s*:\s*\{/', $body, $km, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$sb  = strpos( $body, '{', $km[0][1] );
			$sub = substr( $body, $sb + 1, $ia_brace( $body, $sb ) - $sb - 2 );
			foreach ( $ia_keys( $sub ) as $key ) {
				$ia_defined[ $ns ][ $kind ][ $key ] = true;
			}
		}
	}
}
// …and from state seeded server-side.
foreach ( array_merge(
	glob( $root . '/includes/*.php' ),
	glob( $root . '/includes/**/*.php' ),
	glob( $root . '/blocks/*/render.php' )
) as $pf ) {
	$src = (string) file_get_contents( $pf );
	if ( ! preg_match_all( '/wp_interactivity_state\(\s*[\'"]([\w\/-]+)[\'"]\s*,\s*(?:\[|array\()/', $src, $wm, PREG_OFFSET_CAPTURE ) ) {
		continue;
	}
	foreach ( $wm[0] as $k => $whole ) {
		$ns = $wm[1][ $k ][0];
		$st = $whole[1] + strlen( $whole[0] ) - 1;
		$d  = 0; $i = $st; $n = strlen( $src );
		while ( $i < $n ) {
			if ( '[' === $src[ $i ] || '(' === $src[ $i ] ) { ++$d; } elseif ( ']' === $src[ $i ] || ')' === $src[ $i ] ) { if ( 0 === --$d ) { break; } }
			++$i;
		}
		if ( preg_match_all( '/[\'"](\w+)[\'"]\s*=>/', substr( $src, $st, $i - $st ), $km ) ) {
			foreach ( $km[1] as $key ) {
				$ia_defined[ $ns ]['state'][ $key ] = true;
			}
		}
	}
}

// Which namespace is in scope where. Covers the three declaration forms used
// here: literal attribute, attrs-array entry, and array assignment.
$ns_re    = '/data-wp-interactive[\'"]?\]?\s*(?:=>|=)\s*[\'"]([\w\/-]+)[\'"]/';
$ia_files = array_merge(
	glob( $root . '/blocks/*/render.php' ),
	glob( $root . '/blocks/*/partials/*.php' ),
	glob( $root . '/blocks/*/template-default.php' ),
	glob( $root . '/parts/*.php' )
);
// A partial declares no namespace of its own; it inherits the one in scope at
// its include site.
$ia_inherited = [];
foreach ( $ia_files as $pf ) {
	$src = $ia_strip( (string) file_get_contents( $pf ) );
	if ( ! preg_match_all( '/(?:include|require)(?:_once)?\s*\(?\s*__DIR__\s*\.\s*[\'"]([^\'"]+)[\'"]/', $src, $im, PREG_OFFSET_CAPTURE ) ) {
		continue;
	}
	preg_match_all( $ns_re, $src, $dm, PREG_OFFSET_CAPTURE );
	foreach ( $im[1] as $k => $target ) {
		$prev = null;
		foreach ( $dm[1] as $d ) {
			if ( $d[1] < $im[0][ $k ][1] ) { $prev = $d[0]; }
		}
		if ( null !== $prev ) {
			$ia_inherited[ realpath( dirname( $pf ) . '/' . ltrim( $target[0], '/' ) ) ?: '' ] = $prev;
		}
	}
}

foreach ( $ia_files as $pf ) {
	$src  = $ia_strip( (string) file_get_contents( $pf ) );
	$name = str_replace( $root . '/', '', $pf );
	preg_match_all( $ns_re, $src, $dm, PREG_OFFSET_CAPTURE );
	if ( ! preg_match_all( '/data-wp-[a-z-]+(?:--[\w.:-]+)?\s*(?:=>|=)\s*[\'"]([^\'"]+)[\'"]/', $src, $rm, PREG_OFFSET_CAPTURE ) ) {
		continue;
	}
	foreach ( $rm[1] as $k => $expr ) {
		$pos = $rm[0][ $k ][1];
		if ( ! preg_match_all( '/(?:([\w\/-]+)::)?\b(actions|state|callbacks)\.([\w$]+)/', $expr[0], $refs, PREG_SET_ORDER ) ) {
			continue;
		}
		$scope = $ia_inherited[ realpath( $pf ) ?: '' ] ?? null;
		foreach ( $dm[1] as $d ) {
			if ( $d[1] <= $pos ) { $scope = $d[0]; }
		}
		foreach ( $refs as $ref ) {
			[ , $explicit, $kind, $member ] = $ref;
			$ns = '' !== $explicit ? $explicit : $scope;
			if ( null === $ns ) {
				$add( 'warning', 'interactivity', "$name: {$kind}.{$member} has no data-wp-interactive namespace in scope." );
				continue;
			}
			if ( isset( $ia_defined[ $ns ][ $kind ][ $member ] ) ) {
				continue;
			}
			// Several stores deliberately re-expose the global petsync store.
			if ( 'petsync' !== $ns && isset( $ia_defined['petsync'][ $kind ][ $member ] ) ) {
				continue;
			}
			$line = substr_count( substr( $src, 0, $pos ), "\n" ) + 1;
			$add( 'error', 'interactivity', "$name:$line references {$kind}.{$member} in namespace '{$ns}', which defines no such member." );
		}
	}
}

// ── Check 7: change-detection hash covers every consumed API field ───────────
$sync_src = $read( 'includes/class-petsync-sync.php' );
// Petsync_Sync::PROVIDER is the only platform this sync talks to, so its map is
// the one whose spellings the change-detection hash must cover.
$sync_provider = preg_match( "/const PROVIDER\s*=\s*'([a-z0-9-]+)'/", $read( 'includes/class-petsync-sync.php' ), $pm ) ? $pm[1] : '';
$consumed      = [];
foreach ( (array) ( $providers[ $sync_provider ]['fields'] ?? [] ) as $cfg ) {
	if ( ! empty( $cfg['from'] ) ) {
		$consumed[ $cfg['from'] ] = true;
	}
}
if ( empty( $consumed ) ) {
	$add( 'error', 'hash-coverage', "Petsync_Sync::PROVIDER is '$sync_provider' but config/providers/$sync_provider.json declares no fields — nothing would hydrate." );
}
// attribute_terms needs no entry here: it is keyed on canonical field names,
// and the api_key behind each one is already recorded by the loop above.
// computed_sources is no longer a literal list — it is derived from the same
// provider map, so record what that derivation yields: the identity key, the
// post title key, and the root segment of each declared shape path.
$pmap_for_sync             = $providers[ $sync_provider ] ?? [];
$consumed[ (string) ( $pmap_for_sync['identity'] ?? '' ) ]      = true;
$consumed[ (string) ( $pmap_for_sync['post']['title'] ?? '' ) ] = true;
$consumed[ (string) ( $pmap_for_sync['shapes']['images']['list'][0] ?? '' ) ] = true;
foreach ( (array) ( $pmap_for_sync['shapes']['intake_date']['paths'] ?? [] ) as $path ) {
	$consumed[ (string) ( ( (array) $path )[0] ?? '' ) ] = true;
}
unset( $consumed[''] );
// Taxonomy source keys, from the same provider map.
foreach ( array_keys( (array) ( $providers[ $sync_provider ]['taxonomies'] ?? [] ) ) as $k ) {
	$consumed[ $k ] = true;
}
// Extra keys listed inside get_consumed_api_keys() (post/taxonomy drivers).
if ( preg_match( '/function get_consumed_api_keys\(.*?\n\t\}/s', $sync_src, $m ) ) {
	preg_match_all( "/'([a-z_]+)'/", $m[0], $em );
	foreach ( $em[1] as $k ) {
		$consumed[ $k ] = true;
	}
}
$envelope = [ 'collection', 'pagination' ]; // Response wrapper, not per-pet.
if ( preg_match_all( "/\\\$data\[\s*'([a-z_]+)'\s*\]/", $sync_src, $dm ) ) {
	foreach ( array_unique( $dm[1] ) as $key ) {
		if ( ! in_array( $key, $envelope, true ) && ! isset( $consumed[ $key ] ) ) {
			$add( 'error', 'hash-coverage', "sync reads \$data['$key'] but it is not in get_consumed_api_keys() — changes to it won't trigger a re-sync (stale-display risk)." );
		}
	}
}

// ── Check 8: version consistency across every file that declares one ─────────
// The plugin header is the single source of truth. Everything else must agree.
// readme.txt's Stable tag is the one that actually breaks users: if it does not
// match the tagged release, WordPress.org serves the wrong code or nothing.
$version_sources = [];

if ( isset( $main_file ) && is_file( $main_file ) ) {
	$main_src = (string) file_get_contents( $main_file );

	if ( preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $main_src, $m ) ) {
		$version_sources[ basename( $main_file ) . ' (header)' ] = $m[1];
	} else {
		$add( 'error', 'version', 'No "Version:" header found in ' . basename( $main_file ) . '.' );
	}

	if ( preg_match( "/define\(\s*'PETSYNC_VERSION'\s*,\s*'([^']+)'/", $main_src, $m ) ) {
		$version_sources[ basename( $main_file ) . ' (PETSYNC_VERSION)' ] = $m[1];
	}
}

$readme_path = $root . '/readme.txt';
if ( is_file( $readme_path ) ) {
	$readme_src = (string) file_get_contents( $readme_path );
	if ( preg_match( '/^Stable tag:\s*(\S+)/mi', $readme_src, $m ) ) {
		$version_sources['readme.txt (Stable tag)'] = $m[1];
	} else {
		$add( 'error', 'version', 'readme.txt has no "Stable tag:" header — WordPress.org needs it to know which tag to serve.' );
	}
} else {
	$add( 'error', 'version', 'Missing readme.txt — required for WordPress.org.' );
}

$pkg_path = $root . '/package.json';
if ( is_file( $pkg_path ) ) {
	$pkg = json_decode( (string) file_get_contents( $pkg_path ), true );
	if ( isset( $pkg['version'] ) ) {
		$version_sources['package.json'] = $pkg['version'];
	}
}

$lock_path = $root . '/package-lock.json';
if ( is_file( $lock_path ) ) {
	$lock = json_decode( (string) file_get_contents( $lock_path ), true );
	if ( isset( $lock['version'] ) ) {
		$version_sources['package-lock.json'] = $lock['version'];
	}
	if ( isset( $lock['packages']['']['version'] ) ) {
		$version_sources['package-lock.json (packages[""])'] = $lock['packages']['']['version'];
	}
}

// Every block.json carries a version used by core as the asset cache-buster
// (see wp-includes/blocks.php — absent means WP falls back to its own version,
// which would not change when the plugin ships a CSS/JS fix).
foreach ( glob( $root . '/blocks/*/block.json' ) ?: [] as $block_json ) {
	$block = json_decode( (string) file_get_contents( $block_json ), true );
	if ( isset( $block['version'] ) ) {
		$version_sources[ 'blocks/' . basename( dirname( $block_json ) ) . '/block.json' ] = $block['version'];
	}
}

// The Live Preview blueprint loads the demo shelter from GitHub at a release
// tag. It must be this version's tag, or the preview runs a loader written for
// a different plugin than the one WordPress.org installs.
$blueprint_path = $root . '/.wordpress-org/blueprints/blueprint.json';
if ( is_file( $blueprint_path ) ) {
	$blueprint = json_decode( (string) file_get_contents( $blueprint_path ), true );
	if ( ! is_array( $blueprint ) ) {
		$add( 'error', 'version', '.wordpress-org/blueprints/blueprint.json is not valid JSON — WordPress.org would show no Live Preview.' );
	} else {
		$resources = [];
		$collect   = static function ( $node ) use ( &$collect, &$resources ): void {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( 'git:directory' === ( $node['resource'] ?? null ) ) {
				$resources[] = $node;
			}
			foreach ( $node as $child ) {
				$collect( $child );
			}
		};
		$collect( $blueprint );

		foreach ( $resources as $resource ) {
			$where = '.wordpress-org/blueprints/blueprint.json (ref for ' . ( $resource['path'] ?? '/' ) . ')';
			$ref   = (string) ( $resource['ref'] ?? '' );
			if ( 'tag' !== ( $resource['refType'] ?? null ) || ! str_starts_with( $ref, 'v' ) ) {
				$add( 'error', 'version', "$where must be a release tag (\"ref\": \"vX.Y.Z\", \"refType\": \"tag\"), so a change on main cannot break the preview." );
				continue;
			}
			$version_sources[ $where ] = substr( $ref, 1 );
		}
	}
}

$distinct = array_unique( array_values( $version_sources ) );
if ( count( $distinct ) > 1 ) {
	$canonical = $version_sources[ basename( $main_file ?? '' ) . ' (header)' ] ?? reset( $distinct );
	foreach ( $version_sources as $where => $found ) {
		if ( $found !== $canonical ) {
			$add( 'error', 'version', "$where declares $found but the plugin header says $canonical — run bin/bump-version.php to resync." );
		}
	}
}

// ── Check 9: screenshot captions match the screenshot files ─────────────────
// WordPress.org pairs `screenshot-N.png` in the SVN assets directory with the
// Nth line of the readme's Screenshots section. A mismatch does not error
// anywhere — the captions simply attach to the wrong images, or vanish.
if ( isset( $readme_src ) ) {
	$captions = [];
	if ( preg_match( '/^== Screenshots ==\s*(.*?)(?=^== )/ms', $readme_src, $m ) ) {
		if ( preg_match_all( '/^\s*(\d+)\.\s+\S/m', $m[1], $cm ) ) {
			$captions = array_map( 'intval', $cm[1] );
		}
	}

	$files = [];
	foreach ( glob( $root . '/.wordpress-org/screenshot-*.{png,jpg,gif}', GLOB_BRACE ) ?: [] as $shot ) {
		if ( preg_match( '/screenshot-(\d+)\./', basename( $shot ), $fm ) ) {
			$files[] = (int) $fm[1];
		}
	}
	sort( $files );

	if ( $captions ) {
		// Numbering must start at 1 and not skip — WordPress.org stops at the
		// first gap, so a missing 3 hides 4 onwards.
		$expected = range( 1, count( $captions ) );
		if ( $captions !== $expected ) {
			$add( 'error', 'screenshots', 'Screenshot captions are numbered ' . implode( ',', $captions ) . ' — they must run 1..' . count( $captions ) . ' with no gaps.' );
		}

		if ( ! $files ) {
			$add( 'warning', 'screenshots', count( $captions ) . ' screenshot caption(s) written, but no screenshot-N files in .wordpress-org/ yet.' );
		} elseif ( $files !== $expected ) {
			$add( 'error', 'screenshots', 'Screenshot files are numbered ' . implode( ',', $files ) . ' but there are ' . count( $captions ) . ' caption(s) — every caption needs a matching file and vice versa.' );
		}
	} elseif ( $files ) {
		$add( 'error', 'screenshots', count( $files ) . ' screenshot file(s) present with no == Screenshots == captions in readme.txt — they would appear unlabelled.' );
	}
}

// ── Check 10: uninstall knows every wp_theme namespace ──────────────────────
//
// Site Editor customizations are filed under a wp_theme term named after the
// plugin, so that name is a storage key. Petsync_Templates owns it;
// uninstall.php has to repeat it, because the plugin is not loaded during
// uninstall and the constant is unreachable there.
//
// A name written out in more than one place is exactly the drift that once
// needed a migration to repair, so it is checked rather than trusted. Getting
// this wrong leaves a deleted plugin's template posts and terms behind in the
// database.
$templates_src = $read( 'includes/class-petsync-templates.php' );
$uninstall_src = $read( 'uninstall.php' );

if ( '' !== $templates_src && '' !== $uninstall_src ) {
	$declared = [];

	if ( preg_match( "/const\s+THEME_NAMESPACE\s*=\s*'([^']+)'/", $templates_src, $cm ) ) {
		$declared[] = $cm[1];
	} else {
		$add( 'error', 'uninstall', 'Petsync_Templates::THEME_NAMESPACE not found — check 10 cannot verify uninstall coverage.' );
	}

	// The list uninstall.php actually deletes.
	$covered = [];
	if ( preg_match( '/\$theme_names\s*=\s*(?:array\(|\[)(.*?)(?:\)|\]);/s', $uninstall_src, $um ) ) {
		preg_match_all( "/'([^']+)'/", $um[1], $un );
		$covered = $un[1];
	} else {
		$add( 'error', 'uninstall', 'uninstall.php has no $theme_names list — Site Editor customizations would be left behind on delete.' );
	}

	foreach ( array_diff( $declared, $covered ) as $missing ) {
		$add( 'error', 'uninstall', "wp_theme namespace '$missing' is declared in Petsync_Templates but not deleted by uninstall.php — add it to \$theme_names." );
	}

	foreach ( array_diff( $covered, $declared ) as $extra ) {
		$add( 'warning', 'uninstall', "uninstall.php deletes wp_theme namespace '$extra', which Petsync_Templates does not declare — stale entry, or a rename that never reached the constants." );
	}
}

// ── Check 11: api_shapes the hydrator reads actually exist ──────────────────
// api_shapes declares provider response PATHS that an api_key cannot express.
// The hydrator resolves them at runtime with ?? fallbacks, so a missing or
// malformed shape degrades to a blank image or a pet that is never "new" —
// silently, and only on a site with real API data.
$required_shapes = [
	'images'      => [ 'list', 'url' ],
	'intake_date' => [ 'paths' ],
];

foreach ( $providers as $pslug => $pmap ) {
	$shapes = (array) ( $pmap['shapes'] ?? [] );

	foreach ( $required_shapes as $shape_name => $keys ) {
		if ( ! isset( $shapes[ $shape_name ] ) ) {
			$add( 'error', 'api-shapes', "providers/$pslug.json declares no shapes.$shape_name, which Pet_Hydrator reads." );
			continue;
		}
		foreach ( $keys as $key ) {
			$value = $shapes[ $shape_name ][ $key ] ?? null;
			if ( ! is_array( $value ) || [] === $value ) {
				$add( 'error', 'api-shapes', "providers/$pslug.json shapes.$shape_name.$key must be a non-empty array." );
			}
		}
	}

	// Every path segment must be a string or int — dig() walks them as array keys.
	foreach ( $shapes as $shape_name => $shape ) {
		foreach ( (array) $shape as $key => $value ) {
			$paths = ( 'paths' === $key ) ? (array) $value : [ $value ];
			foreach ( $paths as $path ) {
				foreach ( (array) $path as $segment ) {
					if ( ! is_string( $segment ) && ! is_int( $segment ) ) {
						$add( 'error', 'api-shapes', "providers/$pslug.json shapes.$shape_name.$key contains a path segment that is neither string nor int." );
					}
				}
			}
		}
	}
}

// ── Check 12: the readme's WordPress range is backed by CI runs ─────────────
// Both headers are CLAIMS. "Tested up to" is what Plugin Check fails on and
// what WordPress.org uses to decide whether to show the plugin in search;
// "Requires at least" is the one that breaks real users, because someone on an
// older WordPress installs it and it fatals.
//
// Neither is self-evidently true, so both are checked against the WordPress
// versions CI actually runs the suite against. Raise the matrix and the readme
// together, or a header promises something no test has ever exercised.
$tested_up_to    = null;
$requires_at_least = null;
$matrix          = [];

if ( isset( $readme_path ) && is_file( $readme_path ) ) {
	$readme_src = (string) file_get_contents( $readme_path );

	if ( preg_match( '/^Tested up to:\s*(\S+)/mi', $readme_src, $m ) ) {
		$tested_up_to = $m[1];
	} else {
		$add( 'error', 'wp-tested', 'readme.txt has no "Tested up to:" header — WordPress.org hides plugins without one from search results.' );
	}

	if ( preg_match( '/^Requires at least:\s*(\S+)/mi', $readme_src, $m ) ) {
		$requires_at_least = $m[1];
	} else {
		$add( 'error', 'wp-tested', 'readme.txt has no "Requires at least:" header.' );
	}
}

$ci_path = $root . '/.github/workflows/ci.yml';

if ( is_file( $ci_path ) ) {
	if ( preg_match( '/wp:\s*\[([^\]]*)\]/', (string) file_get_contents( $ci_path ), $m )
		&& preg_match_all( "/'([^']+)'/", $m[1], $vm ) ) {
		$matrix = $vm[1];
	} else {
		$add( 'warning', 'wp-tested', 'Could not parse the WordPress version matrix in ci.yml, so the readme range could not be verified.' );
	}
}

// 7.1 and 7.1.0 are the same release: wordpress.org ships X.Y for a ".0"
// release while wordpress-develop tags it X.Y.0, and install-wp-tests.sh
// already normalises between them.
$normalise = static fn( string $v ): string => (string) preg_replace( '/^(\d+\.\d+)\.0$/', '$1', trim( $v ) );

if ( $matrix ) {
	usort( $matrix, 'version_compare' );
	$ci_floor   = $normalise( (string) reset( $matrix ) );
	$ci_ceiling = $normalise( (string) end( $matrix ) );

	if ( $tested_up_to !== null && $normalise( $tested_up_to ) !== $ci_ceiling ) {
		$add(
			'error',
			'wp-tested',
			"readme.txt says \"Tested up to: $tested_up_to\" but the highest WordPress in the CI matrix is $ci_ceiling. "
			. 'Raise both together — the readme claim should not outrun what the suite has actually run against.'
		);
	}

	if ( $requires_at_least !== null && $normalise( $requires_at_least ) !== $ci_floor ) {
		$add(
			'error',
			'wp-tested',
			"readme.txt says \"Requires at least: $requires_at_least\" but the lowest WordPress in the CI matrix is $ci_floor. "
			. 'A floor nothing runs against is a guess, and it is the claim that fatals for real users rather than only affecting search.'
		);
	}
}


// ── Check 13: a server-honoured block attribute must be settable ─────────────
// render.php reading an attribute the editor never declares means the field it
// gates is stuck on its default forever. Nothing fails: the block renders, the
// attribute has a default, and the control simply is not there — so it reads as
// a design decision rather than an omission.
//
// Declaring the attribute and adding a control are BOTH required, and the
// declaration is the half that is easy to miss: an attribute the editor does
// not declare is one it cannot serialise, so a toggle without it appears to
// work and saves nothing.
//
// Attributes genuinely meant to be internal go in $block_control_exempt with a
// reason, so "no control" is a decision on the record rather than an oversight.
$block_control_exempt = [
	// 'petsync/example' => [ 'someAttribute' => 'why it has no control' ],
	'petsync/pet-slider' => [
		'excludePostId' => 'set by markup or code; Similar Pets mode already leaves out the pet on the page',
	],
];

/*
 * The ratchet. It is EMPTY, and that is the point — keep it that way.
 *
 * 30 attributes were unreachable when this check was written. All 30 now have
 * controls, so a gap listed here would be a stale entry and an error in its own
 * right.
 *
 * How it behaves: a gap NOT listed here is an error, so a new one cannot be
 * introduced. A listed gap is a warning, so a deliberate backlog does not block
 * CI. A listed entry that HAS a control is an error, so the list cannot rot
 * into stale suppressions. With the list empty, the first two rules collapse to
 * the one that matters: any attribute the server honours must be settable.
 *
 * If a future change needs to land a gap temporarily, add it here with the
 * issue number and delete the line when the control arrives.
 *
 * Until #167, the attribute declarations repeated in blocks-editor.js counted
 * as controls here. Removing them showed four settings that never had one,
 * which #172 added.
 */
$block_control_known_gaps = [];

$editor_js_path = $root . '/assets/js/blocks-editor.js';

if ( is_file( $editor_js_path ) ) {
	$editor_js = (string) file_get_contents( $editor_js_path );

	// Slice the file per registerBlockType() call. Searching the whole file
	// instead undercounts badly: an attribute named in ANOTHER block's section
	// looks present, which is how displayMode hid here.
	$sections = [];
	if ( preg_match_all( "/registerBlockType\(\s*'([^']+)'/", $editor_js, $m, PREG_OFFSET_CAPTURE ) ) {
		$count = count( $m[0] );
		foreach ( $m[1] as $i => $hit ) {
			$start           = (int) $m[0][ $i ][1];
			$end             = ( $i + 1 < $count ) ? (int) $m[0][ $i + 1 ][1] : strlen( $editor_js );
			$sections[ $hit[0] ] = substr( $editor_js, $start, $end - $start );
		}
	}

	foreach ( glob( $root . '/blocks/*/block.json' ) as $block_json ) {
		$dir  = dirname( $block_json );
		$json = json_decode( (string) file_get_contents( $block_json ), true );

		if ( ! is_array( $json ) ) {
			continue;
		}

		$name       = (string) ( $json['name'] ?? basename( $dir ) );
		$attributes = (array) ( $json['attributes'] ?? [] );
		$render     = $dir . '/render.php';

		if ( ! $attributes || ! is_file( $render ) ) {
			continue;
		}

		$render_src = (string) file_get_contents( $render );

		/*
		 * The editor surface for a block is its section in the shared
		 * blocks-editor.js PLUS any per-block editor script. pet-listing-grid
		 * keeps all 19 of its controls in blocks/pet-listing-grid/editor.js and
		 * says so in a comment where the shared file would otherwise duplicate
		 * them — reading only the shared file reported every one of them as an
		 * unreachable attribute. That was 15 false positives out of 45.
		 */
		$section = $sections[ $name ] ?? '';

		foreach ( [ 'editor.js', 'index.js' ] as $per_block ) {
			$path = $dir . '/' . $per_block;

			if ( is_file( $path ) ) {
				$section .= "\n" . (string) file_get_contents( $path );
			}
		}

		$exempt = (array) ( $block_control_exempt[ $name ] ?? [] );

		foreach ( array_keys( $attributes ) as $attribute ) {
			if ( isset( $exempt[ $attribute ] ) ) {
				continue;
			}

			$pattern = '/\b' . preg_quote( (string) $attribute, '/' ) . '\b/';

			if ( ! preg_match( $pattern, $render_src ) ) {
				/*
				 * The mirror image, and the worse of the two to ship: a control
				 * that exists and does nothing. The gallery had two — Show
				 * Thumbnails and Enable Lightbox — which moved, saved, and
				 * changed nothing on the page, because render.php never read
				 * them. A missing control looks like a decision; a dead one
				 * looks like a broken plugin.
				 *
				 * Consumers are wider than render.php: an attribute may be read
				 * by the block's view.js under the Interactivity API, or by its
				 * stylesheet through a custom property.
				 */
				$consumed = false;

				foreach ( array_merge( glob( $dir . '/*.php' ), glob( $dir . '/view.js' ), glob( $dir . '/*.css' ) ) as $consumer ) {
					if ( preg_match( $pattern, (string) file_get_contents( $consumer ) ) ) {
						$consumed = true;
						break;
					}
				}

				if ( ! $consumed && preg_match( $pattern, $section ) ) {
					$add(
						'error',
						'block-controls',
						"$name offers a control for '$attribute', but nothing reads it — render.php, view.js and the block stylesheet all ignore it. "
						. 'Honour it where it is meant to apply, or remove the control and the attribute.'
					);
				}

				continue;
			}

			if ( '' === trim( $section ) ) {
				$add( 'warning', 'block-controls', "$name has no editor registration in blocks-editor.js or a per-block editor script, so none of its attributes can be set." );
				break;
			}

			$known = in_array( $attribute, (array) ( $block_control_known_gaps[ $name ] ?? [] ), true );

			if ( ! preg_match( $pattern, $section ) ) {
				$add(
					$known ? 'warning' : 'error',
					'block-controls',
					"$name reads '$attribute' in render.php, but its editor registration never mentions it — "
					. 'the field it gates is stuck on its default. '
					. ( $known
						? 'Known gap, tracked in $block_control_known_gaps.'
						: 'Declare it in the block\'s attributes AND give it a control, or list it in $block_control_exempt with a reason.' )
				);
			} elseif ( $known ) {
				$add(
					'error',
					'block-controls',
					"$name '$attribute' is listed in \$block_control_known_gaps but now HAS a control. "
					. 'Remove the line — the list is a ratchet and must not collect stale entries.'
				);
			}
		}
	}
}


// ── Check 14: post-type literals in editor JS must name a real post type ─────
// Two blocks compared against 'pet' when the post type is 'vcps_pet'. Neither
// threw: one silently showed a "requires a pet context" placeholder on every
// screen so the block never previewed, the other told you "Pet bindings work in
// the Pet post type" while you were editing a pet. A wrong post-type string
// fails by being permanently false, which looks like a deliberately hidden
// feature rather than a bug.
$known_post_types = [
	'vcps_pet',
	// Core types an editor script may legitimately test against.
	'post',
	'page',
	'attachment',
	'wp_block',
	'wp_template',
	'wp_template_part',
	'wp_navigation',
];

foreach ( array_merge( glob( $root . '/assets/js/*.js' ), glob( $root . '/blocks/*/*.js' ) ) as $script ) {
	$src = (string) file_get_contents( $script );

	if ( ! preg_match_all( "/postType\s*===?\s*'([^']+)'/", $src, $m ) ) {
		continue;
	}

	foreach ( array_unique( $m[1] ) as $literal ) {
		if ( in_array( $literal, $known_post_types, true ) ) {
			continue;
		}

		$add(
			'error',
			'post-types',
			str_replace( $root . '/', '', $script ) . " compares postType against '$literal', which is not a registered post type. "
			. "The pet post type is 'vcps_pet'; a wrong literal here is permanently false and hides the feature it guards."
		);
	}
}

// ── Check 15: no Interactivity directives inside an <svg> ────────────────────
// WordPress's server-side processor refuses a directive on or inside an SVG
// element and logs a _doing_it_wrong notice on every render. The favorites
// modal bound `fill` on its icon this way, so every pet page logged two notices
// on a debug-enabled site. Found on a clean install, not by any test. The fix
// is to bind on an HTML ancestor and let CSS reach the SVG.
$markup_files = array_merge(
	glob( $root . '/blocks/*/render.php' ) ?: [],
	glob( $root . '/blocks/*/partials/*.php' ) ?: [],
	glob( $root . '/parts/*.php' ) ?: [],
	glob( $root . '/templates/*.php' ) ?: [],
	glob( $root . '/patterns/*.php' ) ?: []
);
foreach ( $markup_files as $markup_file ) {
	$markup = (string) file_get_contents( $markup_file );
	if ( preg_match_all( '#<svg\b.*?</svg>#s', $markup, $svgs, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $svgs[0] as [ $svg, $offset ] ) {
			if ( str_contains( $svg, 'data-wp-' ) ) {
				$line = substr_count( substr( $markup, 0, $offset ), "\n" ) + 1;
				$add( 'error', 'svg-directives', substr( $markup_file, strlen( $root ) + 1 ) . ":$line has an Interactivity directive inside an <svg>, which the server-side processor refuses with a notice on every render. Bind it on an HTML ancestor instead." );
			}
		}
	}
}

// The same mistake reached every favorite heart through PHP rather than a
// template: Petsync_Icons::get_heart_interactive() built a <path> carrying
// data-wp-bind--fill, so every pet page logged the notice, and the scan above
// never saw it. The icon helper builds only SVG, so no string literal in it
// may carry a directive at all. Comments are skipped, since they explain why.
$icons_file = $root . '/includes/class-petsync-icons.php';
if ( is_file( $icons_file ) ) {
	foreach ( token_get_all( (string) file_get_contents( $icons_file ) ) as $token ) {
		if ( is_array( $token )
			&& in_array( $token[0], [ T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE ], true )
			&& str_contains( $token[1], 'data-wp-' )
		) {
			$add( 'error', 'svg-directives', "includes/class-petsync-icons.php:{$token[2]} builds an Interactivity directive into an icon. The server-side processor refuses directives inside an <svg>; give the icon a class and style it from its HTML ancestor's state." );
		}
	}
}

// ── Check 16: uninstall knows every taxonomy name ───────────────────────────
// uninstall.php cannot load the plugin, so it lists the taxonomies from
// taxonomies.json itself. A name missing there leaves its terms in the database
// on delete, and nothing reports it. Same reasoning as check 10.
$uninstall_src = $read( 'uninstall.php' );

if ( '' !== $uninstall_src ) {
	$expected = array_keys( $taxonomies_json['taxonomies'] ?? [] );

	$covered = [];
	if ( preg_match( '/\$taxonomies\s*=\s*array\((.*?)\);/s', $uninstall_src, $um ) ) {
		preg_match_all( "/'([a-z_]+)'/", $um[1], $un );
		$covered = $un[1];
	} else {
		$add( 'error', 'uninstall', 'uninstall.php has no $taxonomies list — pet terms would be left behind on delete.' );
	}

	foreach ( array_diff( $expected, $covered ) as $missing ) {
		$add( 'error', 'uninstall', "taxonomy '$missing' is not in uninstall.php's \$taxonomies list, so its terms would outlive the plugin." );
	}

	foreach ( array_diff( $covered, $expected ) as $extra ) {
		$add( 'warning', 'uninstall', "uninstall.php deletes taxonomy '$extra', which taxonomies.json does not declare." );
	}
}

// ── Check 17: unique directive IDs use three hyphens ─────────────────────────
// watch, init and run take no suffix, so a second one on the same element
// needs a unique ID: data-wp-watch---cards. WordPress 6.9 deprecated the
// two-hyphen form, data-wp-watch--cards, and 7.2 skips it, so the directive
// silently never runs. The favorites modal's two watches were written that way.
$directive_files = array_merge(
	$markup_files,
	glob( $root . '/assets/js/*.js' ) ?: [],
	glob( $root . '/assets/js/*/*.js' ) ?: [],
	glob( $root . '/blocks/*/*.js' ) ?: []
);
foreach ( $directive_files as $directive_file ) {
	$source = (string) file_get_contents( $directive_file );
	if ( preg_match_all( '/data-wp-(?:watch|init|run)--(?!-)[A-Za-z0-9_]/', $source, $found, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $found[0] as [ $match, $offset ] ) {
			$line = substr_count( substr( $source, 0, $offset ), "\n" ) + 1;
			$add( 'error', 'directive-ids', substr( $directive_file, strlen( $root ) + 1 ) . ":$line uses a two-hyphen unique ID ({$match}…), which WordPress 7.2 ignores. Use three hyphens: data-wp-watch---name." );
		}
	}
}

// ── Check 18: single-choice taxonomies can be edited where they are offered ──
// WordPress prints a Quick Edit box per list column, and Petsync_Pet_List puts
// a single-choice taxonomy's dropdown in its column's. Without the column the
// dropdown never prints, and the free-text box it replaces is gone too, so the
// taxonomy could not be set from Quick Edit at all, with no error anywhere.
foreach ( (array) ( $taxonomies_json['taxonomies'] ?? [] ) as $tax_slug => $tax_cfg ) {
	if ( ! empty( $tax_cfg['single_choice'] ) && empty( $tax_cfg['show_admin_column'] ) ) {
		$add( 'error', 'single-choice', "taxonomies.json: '$tax_slug' is single_choice but not show_admin_column, so Quick Edit would offer no way to set it." );
	}
	if ( ! empty( $tax_cfg['add_new_in_editor'] ) && empty( $tax_cfg['single_choice'] ) ) {
		$add( 'error', 'single-choice', "taxonomies.json: '$tax_slug' has add_new_in_editor without single_choice, which nothing reads." );
	}
}

// ── Check 19: every block appears properly on the WordPress.org listing ──────
// The plugin page's Blocks section is built from block.json. The directory's
// importer discards a block.json that declares neither script nor editorScript.
// It then scrapes the title out of the JavaScript, so the block is listed with
// no description and the default icon: 20 of the 21 blocks were (#165). The
// icon is read from block.json only. The editor draws a string icon only as a
// dashicon, so block.json cannot carry an SVG.
//
// A registerBlockType() call may pass only behaviour: edit, save, deprecated,
// transforms, merge. WordPress spreads the call's settings over block.json, so
// any metadata repeated there replaces block.json in the editor while the server
// keeps using block.json. The descriptions of 11 blocks had drifted that way
// (#165). Repeated attributes meant Pet Listing Grid's filter switches never
// saved, and repeated supports kept every style control out of the editor
// (#167). The scan reads a call's own settings at two tabs of indentation,
// which is how the formatter lays them out; nested objects sit deeper.
foreach ( glob( $root . '/blocks/*/block.json' ) as $block_json ) {
	$rel  = substr( $block_json, strlen( $root ) + 1 );
	$json = json_decode( (string) file_get_contents( $block_json ), true );

	if ( ! is_array( $json ) ) {
		$add( 'error', 'wporg-blocks', "$rel is not valid JSON." );
		continue;
	}

	if ( empty( $json['script'] ) && empty( $json['editorScript'] ) ) {
		$add( 'error', 'wporg-blocks', "$rel declares neither script nor editorScript, so the WordPress.org listing ignores it and shows the block with no description or icon." );
	}

	foreach ( [ 'title', 'description', 'icon' ] as $key ) {
		if ( ! is_string( $json[ $key ] ?? null ) || '' === trim( $json[ $key ] ) ) {
			$add( 'error', 'wporg-blocks', "$rel has no $key. The WordPress.org listing reads it from block.json only." );
		}
	}

	if ( is_string( $json['icon'] ?? null ) && ! preg_match( '/^[a-z0-9-]+$/', $json['icon'] ) ) {
		$add( 'error', 'wporg-blocks', "$rel: icon must be a dashicon name. The editor draws a string icon only as a dashicon." );
	}
}

$behaviour_keys = [ 'edit', 'save', 'deprecated', 'transforms', 'merge' ];

foreach ( array_merge( glob( $root . '/assets/js/*.js' ) ?: [], glob( $root . '/blocks/*/*.js' ) ?: [] ) as $js_file ) {
	$js_src = (string) file_get_contents( $js_file );

	if ( ! preg_match_all( "/registerBlockType\(\s*'([^']+)'/", $js_src, $m, PREG_OFFSET_CAPTURE ) ) {
		continue;
	}

	$count = count( $m[0] );
	foreach ( $m[1] as $i => $hit ) {
		$start = (int) $m[0][ $i ][1];
		$end   = ( $i + 1 < $count ) ? (int) $m[0][ $i + 1 ][1] : strlen( $js_src );

		preg_match_all( '/^\t\t([A-Za-z_$][\w$]*)\s*[:(]/m', substr( $js_src, $start, $end - $start ), $keys );
		$metadata = array_values( array_diff( array_unique( $keys[1] ), $behaviour_keys ) );

		if ( $metadata ) {
			$add(
				'error',
				'wporg-blocks',
				substr( $js_file, strlen( $root ) + 1 ) . ": registerBlockType( '{$hit[0]}' ) sets " . implode( ', ', $metadata ) . '. Settings passed there replace block.json in the editor while the server keeps block.json. Put them in block.json.'
			);
		}
	}
}

// ── Check 20: every typography support is one WordPress reads ────────────────
// WordPress ignores a support key it does not know, with no notice. Font
// family and weight are still read only under their __experimental names, so
// Pet Slider's "fontFamily" and Adoption Action's "fontWeight" never showed a
// control or styled anything (#167).
$typography_keys = [
	'fontSize',
	'lineHeight',
	'textAlign',
	'textColumns',
	'textIndent',
	'__experimentalFontFamily',
	'__experimentalFontStyle',
	'__experimentalFontWeight',
	'__experimentalLetterSpacing',
	'__experimentalTextDecoration',
	'__experimentalTextTransform',
	'__experimentalWritingMode',
	'__experimentalDefaultControls',
	'__experimentalSkipSerialization',
];

foreach ( glob( $root . '/blocks/*/block.json' ) as $block_json ) {
	$json       = json_decode( (string) file_get_contents( $block_json ), true );
	$typography = $json['supports']['typography'] ?? null;

	if ( ! is_array( $typography ) ) {
		continue;
	}

	foreach ( array_diff( array_keys( $typography ), $typography_keys ) as $unknown ) {
		$add( 'error', 'block-supports', substr( $block_json, strlen( $root ) + 1 ) . ": supports.typography.$unknown is not a key WordPress reads, so it adds no control and styles nothing." );
	}
}

// ── Check 21: a translated default is not hidden behind a block.json one ────
// WordPress fills in block.json defaults before render.php runs, and they
// cannot be translated. So `$attributes['x'] ?? __( 'Home' )` never reaches
// the __() while block.json gives x a default: Pet Breadcrumb's "Home" and
// "Adoptable Pets", and eight button and heading texts in other blocks, were
// English on every site (#172). Without a default, `??` still lets an empty
// field through as an empty link or heading. petsync_block_text() handles
// both, and its attribute must declare no default.
foreach ( glob( $root . '/blocks/*/block.json' ) as $block_json ) {
	$dir        = dirname( $block_json );
	$json       = json_decode( (string) file_get_contents( $block_json ), true );
	$attributes = (array) ( $json['attributes'] ?? [] );

	foreach ( glob( $dir . '/*.php' ) as $php_file ) {
		$php  = (string) file_get_contents( $php_file );
		$file = substr( $php_file, strlen( $root ) + 1 );

		if ( preg_match_all( "/\\\$attributes\[\s*'(\w+)'\s*\]\s*\?\?\s*(?:esc_html|esc_attr)?_[_xe]\(/", $php, $m ) ) {
			foreach ( array_unique( $m[1] ) as $attribute ) {
				$add( 'error', 'block-text', "$file falls back to a translated '$attribute' with ??, which a block.json default or an empty field bypasses. Use petsync_block_text()." );
			}
		}

		if ( preg_match_all( "/petsync_block_text\(\s*\\\$attributes\s*,\s*'(\w+)'/", $php, $m ) ) {
			foreach ( array_unique( $m[1] ) as $attribute ) {
				if ( ! isset( $attributes[ $attribute ] ) ) {
					$add( 'error', 'block-text', "$file reads '$attribute' through petsync_block_text(), but block.json declares no such attribute." );
				} elseif ( array_key_exists( 'default', (array) $attributes[ $attribute ] ) ) {
					$add( 'error', 'block-text', "$file reads '$attribute' through petsync_block_text(), but block.json gives it a default, which WordPress uses instead of the translated one. Remove the default." );
				}
			}
		}
	}
}

// ── Check 22: everything the config names has translated words in PHP ───────
// `wp i18n make-pot` extracts only literal strings, so words written in the
// JSON never reached translators: the Pets menu, the category screens and the
// pet editor's field labels were English on every translated site (#193).
// The config holds structure. Petsync\Core\Labels holds the words, one match
// arm per declared name, which is what this reads.
$labels_php = $read( 'includes/core/class-labels.php' );
$label_arms = static function ( string $method ) use ( $labels_php ): array {
	if ( ! preg_match( '/function ' . $method . '\(.*?\n\t}\n/s', $labels_php, $body ) ) {
		return [];
	}
	preg_match_all( "/^\t\t\t'([^']+)'\s*=>/m", $body[0], $m );
	return $m[1];
};
$post_types_json = (array) ( $load_json( 'config/post-types.json' )['post_types'] ?? [] );
$taxonomies_json = (array) ( $load_json( 'config/taxonomies.json' )['taxonomies'] ?? [] );
$abilities_json  = (array) ( $load_json( 'config/abilities.json' )['abilities'] ?? [] );

$named = [
	'post_type' => array_keys( $post_types_json ),
	'taxonomy'  => array_keys( $taxonomies_json ),
	'field'     => array_keys( $editable_fields ),
	'group'     => array_values( array_filter( $editable_groups, 'is_string' ) ),
	'ability'   => array_keys( $abilities_json ),
];
foreach ( $named as $method => $names ) {
	$arms = $label_arms( $method );
	foreach ( array_diff( $names, $arms ) as $name ) {
		$add( 'error', 'labels', "The config declares '$name', but Labels::$method() has no words for it, so it would show untranslated: its raw name, or WordPress's own Post or Tag labels." );
	}
	foreach ( array_diff( $arms, $names ) as $name ) {
		$add( 'warning', 'labels', "Labels::$method() has words for '$name', which the config no longer declares." );
	}
}

// The config carries no words of its own, so none can creep back in English.
foreach ( [ 'post-types.json' => $post_types_json, 'taxonomies.json' => $taxonomies_json ] as $file => $items ) {
	foreach ( $items as $name => $cfg ) {
		if ( isset( $cfg['labels'] ) ) {
			$add( 'error', 'labels', "config/$file gives '$name' labels. Put them in Labels::" . ( 'post-types.json' === $file ? 'post_type' : 'taxonomy' ) . '() as translation calls instead.' );
		}
	}
}
foreach ( $editable_fields as $field => $cfg ) {
	if ( isset( $cfg['label'] ) ) {
		$add( 'error', 'labels', "entities.json gives editable field '$field' a label. Put it in Labels::field() as a translation call instead." );
	}
}
if ( ! array_is_list( $editable_groups ) || array_filter( $editable_groups, static fn( $g ) => ! is_string( $g ) ) ) {
	$add( 'error', 'labels', 'entities.json editable_field_groups must be a list of group slugs, in panel order. Their headings go in Labels::group().' );
}
foreach ( $abilities_json as $name => $cfg ) {
	foreach ( [ 'label', 'description' ] as $key ) {
		if ( isset( $cfg[ $key ] ) ) {
			$add( 'error', 'labels', "abilities.json gives '$name' a $key. Put it in Labels::ability() as a translation call instead." );
		}
	}
}

// ── Check 23: the shipped templates print no text of their own ──────────────
// The templates and template parts were .html files, read as they were, so a
// translated site showed their headings, the fee note and the kennel card's
// "Adopt me!" in English, and translators never saw them (#180). They are PHP
// now, and print visible text only through a translation call. A heading
// written straight into the markup, or an .html file put back beside them,
// would bring the problem back. Block comments are skipped: an attribute is
// not text a visitor reads.
$blank = static fn( array $m ): string => (string) preg_replace( '/[^\n]/', ' ', $m[0] );
foreach ( [ 'templates', 'parts' ] as $dir ) {
	foreach ( glob( $root . "/$dir/*.html" ) ?: [] as $file ) {
		$add( 'error', 'template-text', "$dir/" . basename( $file ) . ' is read as it is, so its text cannot be translated, and nothing loads it: templates are PHP files. Write it as a .php file that prints its text with esc_html_e().' );
	}
	foreach ( glob( $root . "/$dir/*.php" ) ?: [] as $file ) {
		$visible = (string) preg_replace_callback( '/<\?php.*?(?:\?>|$)/s', $blank, (string) file_get_contents( $file ) );
		$visible = (string) preg_replace_callback( '/<!--.*?-->/s', $blank, $visible );
		$visible = (string) preg_replace_callback( '/<[^>]*>/s', $blank, $visible );
		if ( preg_match( '/\S[^<\n]*/', $visible, $tm, PREG_OFFSET_CAPTURE ) ) {
			$line = substr_count( substr( $visible, 0, $tm[0][1] ), "\n" ) + 1;
			$add( 'error', 'template-text', "$dir/" . basename( $file ) . ":$line prints \"" . trim( $tm[0][0] ) . '" as it is, so it stays in English on a translated site. Print it with esc_html_e() instead.' );
		}
	}
}

// ── Report ───────────────────────────────────────────────────────────────────
$errors   = array_filter( $issues, static fn( $i ) => $i['level'] === 'error' );
$warnings = array_filter( $issues, static fn( $i ) => $i['level'] === 'warning' );

if ( $format === 'json' ) {
	echo json_encode( [
		'ok'       => count( $errors ) === 0,
		'errors'   => count( $errors ),
		'warnings' => count( $warnings ),
		'issues'   => array_values( $issues ),
	], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
} else {
	$colors = [ 'error' => "\033[31m", 'warning' => "\033[33m" ];
	$reset  = "\033[0m";
	$tty    = function_exists( 'posix_isatty' ) ? @posix_isatty( STDOUT ) : false;
	if ( empty( $issues ) ) {
		echo ( $tty ? "\033[32m" : '' ) . "✓ config validation passed — no issues." . ( $tty ? $reset : '' ) . "\n";
	} else {
		foreach ( $issues as $i ) {
			$tag = strtoupper( $i['level'] );
			$c   = $tty ? ( $colors[ $i['level'] ] ?? '' ) : '';
			$r   = $tty ? $reset : '';
			echo "{$c}[{$tag}]{$r} ({$i['check']}) {$i['message']}\n";
		}
		echo "\n" . count( $errors ) . " error(s), " . count( $warnings ) . " warning(s).\n";
	}
}

exit( count( $errors ) > 0 ? 1 : 0 );
