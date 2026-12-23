<?php
/**
 * Server-side copies of the blocks' state getters (#261, #264).
 *
 * Pets' blocks print a pet's photo, name, links and button states, and bind
 * each to a getter in their script so it changes as the visitor moves or
 * edits their lists. WordPress processes those bindings on the server before
 * the page is sent. A getter that exists only in the script resolves to null
 * there, and WordPress then removes the bound attribute or empties the bound
 * text, overwriting what render.php printed. So the slider's hero arrived
 * with no photo, name or links (#261), and Pet Actions' buttons with no text
 * (#264), until the scripts ran; visitors without JavaScript never saw them.
 *
 * Each closure here works out what the matching getter in the script does,
 * from the same context. WordPress evaluates closures in state during its
 * server-side processing, and since 6.9 tells the browser which values were
 * worked out this way, so the script's own getters take over once it runs.
 * A getter added to a script for a binding in the markup needs a closure here
 * too: DerivedStateTest renders every block and checks each binding resolves.
 *
 * The visitor's lists are read once, by register_stores() or the block's
 * render.php, and passed in. A closure runs once per bound element, and
 * reading the lists checks each pet is still published.
 *
 * @package ShelterKit_Pets
 * @since 3.5.1
 */

declare( strict_types = 1 );

namespace Petsync\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Derived state for wp_interactivity_state().
 */
final class Derived_State {

	/**
	 * The slider's getters, from assets/js/interactivity/slider.js.
	 *
	 * @param int[] $favorites      The visitor's favorite pet IDs.
	 * @param int[] $comparison     The pet IDs the visitor is comparing.
	 * @param int   $comparison_max How many pets a comparison holds.
	 * @return array<string, \Closure> For the `petsync/slider` namespace.
	 */
	public static function slider( array $favorites, array $comparison, int $comparison_max = 4 ): array {
		$favorites  = array_map( 'intval', $favorites );
		$comparison = array_map( 'intval', $comparison );

		$pet_id = static function (): int {
			return (int) ( self::context()['petId'] ?? 0 );
		};

		return array(
			'currentPetName'           => static fn(): string => (string) ( self::current_pet()['name'] ?? '' ),
			'currentPetUrl'            => static fn(): string => (string) ( self::current_pet()['url'] ?? '' ),
			'currentPetImage'          => static fn(): string => (string) ( self::current_pet()['image'] ?? '' ),
			'currentPetHasNoImage'     => static fn(): bool => '' === (string) ( self::current_pet()['image'] ?? '' ),
			'currentPetMeta'           => static function (): string {
				$pet = self::current_pet();
				return implode( ' · ', array_filter( array( $pet['breed'] ?? '', $pet['age'] ?? '', $pet['sex'] ?? '' ) ) );
			},
			'currentNumber'            => static fn(): int => self::current_index() + 1,
			'isDotActive'              => static fn(): bool => ( self::context()['dotIndex'] ?? null ) === self::current_index(),
			'isActiveSlide'            => static fn(): bool => ( self::context()['petIndex'] ?? null ) === self::current_index(),
			'isCurrentPetFavorited'    => static fn(): bool => in_array( (int) ( self::current_pet()['id'] ?? 0 ), $favorites, true ),
			'isCurrentPetInComparison' => static fn(): bool => in_array( (int) ( self::current_pet()['id'] ?? 0 ), $comparison, true ),
			'isFavorited'              => static fn(): bool => in_array( $pet_id(), $favorites, true ),
			'isInComparison'           => static fn(): bool => in_array( $pet_id(), $comparison, true ),
			'isCompareDisabled'        => static function () use ( $pet_id, $comparison, $comparison_max ): bool {
				$id = $pet_id();
				return $id && ! in_array( $id, $comparison, true ) && count( $comparison ) >= $comparison_max;
			},
		);
	}

	/**
	 * The compare bar's getters, from assets/js/interactivity/compare-bar.js.
	 *
	 * @param int[]                            $comparison The pet IDs the visitor is comparing, in order.
	 * @param array<int, array<string, mixed>> $pets       Those pets, by ID, as the bar's render.php builds them.
	 * @return array<string, \Closure> For the `petsync/compare-bar` namespace.
	 */
	public static function compare_bar( array $comparison, array $pets ): array {
		$comparison = array_values( array_map( 'intval', $comparison ) );

		$slot_has_pet = static function () use ( $comparison ): bool {
			$index = self::context()['slotIndex'] ?? null;
			return is_int( $index ) && $index < count( $comparison );
		};
		$slot_pet     = static function () use ( $comparison, $pets ): array {
			$index = self::context()['slotIndex'] ?? null;
			$id    = is_int( $index ) ? ( $comparison[ $index ] ?? 0 ) : 0;
			$pet   = $id ? ( $pets[ $id ] ?? null ) : null;
			return is_array( $pet ) ? $pet : array();
		};
		$slot_image   = static function () use ( $slot_pet ): string {
			$pet = $slot_pet();
			return (string) ( ( $pet['image'] ?? '' ) ?: ( $pet['thumb'] ?? '' ) );
		};

		return array(
			'slotHasPet'           => $slot_has_pet,
			'slotImage'            => $slot_image,
			'slotName'             => static fn(): string => (string) ( $slot_pet()['name'] ?? '' ),
			'slotShowsImage'       => static fn(): bool => $slot_has_pet() && '' !== $slot_image(),
			'slotShowsPlaceholder' => static fn(): bool => $slot_has_pet() && '' === $slot_image(),
			'slotStatus'           => static function () use ( $slot_pet ): string {
				$status = (string) ( $slot_pet()['status'] ?? '' );
				return '' !== $status && in_array( $status, \Petsync\Core\Pet_Visibility::adopted_status_names(), true ) ? $status : '';
			},
			'slotRemoveLabel'      => static function () use ( $slot_pet ): string {
				$name = (string) ( $slot_pet()['name'] ?? '' );
				return '' !== $name
					/* translators: %s: pet name */
					? sprintf( __( 'Remove %s from comparison', 'shelterkit-pets' ), $name )
					: __( 'Remove from comparison', 'shelterkit-pets' );
			},
			'canCompare'           => static fn(): bool => count( $comparison ) >= 2,
		);
	}

	/**
	 * The global store's getters, from assets/js/store.js.
	 *
	 * register_stores() registers these with the store's state, so every
	 * block's favorite and compare buttons, counts and share menu resolve.
	 *
	 * @param int[] $favorites      The visitor's favorite pet IDs.
	 * @param int[] $comparison     The pet IDs the visitor is comparing.
	 * @param int   $comparison_max How many pets a comparison holds.
	 * @return array<string, \Closure> For the `petsync` namespace.
	 */
	public static function store( array $favorites, array $comparison, int $comparison_max = 4 ): array {
		$favorites  = array_map( 'intval', $favorites );
		$comparison = array_map( 'intval', $comparison );

		// The script builds its text from the same table, through text().
		$strings = null;
		$text    = static function ( string $key, string ...$args ) use ( &$strings ): string {
			if ( null === $strings ) {
				require_once __DIR__ . '/register-stores.php';
				$strings = get_i18n_strings();
			}
			$format = (string) ( $strings[ $key ] ?? $key );
			return $args ? sprintf( $format, ...$args ) : $format;
		};

		// The pet the element is about, as getPetIdFromContext() finds it.
		$pet_id   = static fn(): int => (int) ( self::context()['petId'] ?? 0 );
		$pet_name = static function ( int $id ): string {
			$name = (string) ( self::context()['petName'] ?? '' );
			if ( '' === $name && $id ) {
				$pets = wp_interactivity_state( 'petsync' )['pets'] ?? array();
				$name = (string) ( $pets[ $id ]['name'] ?? '' );
			}
			return $name;
		};

		$is_favorited = static function () use ( $pet_id, $favorites ): bool {
			$id = $pet_id();
			return $id && in_array( $id, $favorites, true );
		};
		$is_compared  = static function () use ( $pet_id, $comparison ): bool {
			$id = $pet_id();
			return $id && in_array( $id, $comparison, true );
		};
		$link_copied  = static fn(): bool => (bool) ( self::context()['_linkCopied'] ?? false );

		return array(
			'favoritesCount'     => static fn(): int => count( $favorites ),
			'comparisonCount'    => static fn(): int => count( $comparison ),
			'isFavorited'        => $is_favorited,
			'isInComparison'     => $is_compared,
			'isCompareDisabled'  => static function () use ( $pet_id, $comparison, $comparison_max ): bool {
				$id = $pet_id();
				return ! $id || ( ! in_array( $id, $comparison, true ) && count( $comparison ) >= $comparison_max );
			},
			'favoriteLabel'      => static function () use ( $pet_id, $pet_name, $favorites, $text ): string {
				$id   = $pet_id();
				$name = $pet_name( $id );
				if ( in_array( $id, $favorites, true ) ) {
					return '' !== $name ? $text( 'unfavoritePet', $name ) : $text( 'unfavorite' );
				}
				return '' !== $name ? $text( 'favoritePet', $name ) : $text( 'favorite' );
			},
			'compareLabel'       => static function () use ( $pet_id, $pet_name, $comparison, $text ): string {
				$id   = $pet_id();
				$name = $pet_name( $id );
				if ( in_array( $id, $comparison, true ) ) {
					return '' !== $name ? $text( 'removePetFromComparison', $name ) : $text( 'removeFromComparison' );
				}
				return '' !== $name ? $text( 'addPetToComparison', $name ) : $text( 'addToComparison' );
			},
			'favoriteButtonText' => static fn(): string => $is_favorited() ? $text( 'unfavorite' ) : $text( 'favorite' ),
			'compareButtonText'  => static fn(): string => $is_compared() ? $text( 'comparing' ) : $text( 'compare' ),
			'isShareMenuOpen'    => static fn(): bool => (bool) ( self::context()['_shareMenuOpen'] ?? false ),
			// Only the browser knows whether it can share natively, so the
			// server leaves that button hidden and the script decides.
			'hasNativeShare'     => static fn(): bool => false,
			'isLinkCopied'       => $link_copied,
			'copyButtonText'     => static fn(): string => $link_copied() ? $text( 'copied' ) : $text( 'copyLink' ),
		);
	}

	/**
	 * Pet Comparison's getters, from assets/js/interactivity/comparison.js.
	 *
	 * @param int[] $favorites The visitor's favorite pet IDs.
	 * @return array<string, \Closure> For the `petsync/comparison` namespace.
	 */
	public static function comparison( array $favorites ): array {
		$favorites = array_map( 'intval', $favorites );
		return array(
			'isFavorited' => static function () use ( $favorites ): bool {
				$id = (int) ( self::context()['petId'] ?? 0 );
				return $id && in_array( $id, $favorites, true );
			},
		);
	}

	/**
	 * Pet Gallery's lightbox getters, from assets/js/interactivity/gallery.js.
	 *
	 * @return array<string, \Closure> For the `petsync/gallery` namespace.
	 */
	public static function gallery(): array {
		$image = static function ( string $key ): string {
			$context = self::context();
			$images  = $context['images'] ?? array();
			$current = is_array( $images ) ? ( $images[ (int) ( $context['currentIndex'] ?? 0 ) ] ?? null ) : null;
			return is_array( $current ) ? (string) ( $current[ $key ] ?? '' ) : '';
		};
		return array(
			'currentImageUrl' => static fn(): string => $image( 'url' ),
			'currentImageAlt' => static fn(): string => $image( 'alt' ),
			'currentNumber'   => static fn(): int => (int) ( self::context()['currentIndex'] ?? 0 ) + 1,
			'totalImages'     => static function (): int {
				$images = self::context()['images'] ?? array();
				return is_array( $images ) ? count( $images ) : 0;
			},
		);
	}

	/**
	 * The innermost context of the element being processed, in the store's
	 * namespace.
	 *
	 * @return array<string, mixed>
	 */
	private static function context(): array {
		$context = wp_interactivity_get_context();
		return is_array( $context ) ? $context : array();
	}

	/**
	 * The index of the slider's current pet.
	 */
	private static function current_index(): int {
		return (int) ( self::context()['currentIndex'] ?? 0 );
	}

	/**
	 * The slider's current pet, from its context.
	 *
	 * @return array<string, mixed>
	 */
	private static function current_pet(): array {
		$pets = self::context()['pets'] ?? array();
		$pet  = is_array( $pets ) ? ( $pets[ self::current_index() ] ?? null ) : null;
		return is_array( $pet ) ? $pet : array();
	}
}
