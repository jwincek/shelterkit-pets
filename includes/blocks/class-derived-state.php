<?php
/**
 * Server-side copies of the slider's and compare bar's state getters (#261).
 *
 * The slider and the compare bar print a pet's photo, name and links, and
 * bind each to a getter in their script so it changes as the visitor moves
 * or edits their comparison. WordPress processes those bindings on the
 * server before the page is sent. A getter that exists only in the script
 * resolves to null there, and WordPress then removes the bound attribute or
 * empties the bound text, overwriting what render.php printed. So the hero
 * arrived with no photo, name or links, and "Meet Me" buttons that went
 * nowhere, until the script ran; visitors without JavaScript never saw them.
 *
 * Each closure here works out what the matching getter in the script does,
 * from the same context. WordPress evaluates closures in state during its
 * server-side processing, and since 6.9 tells the browser which values were
 * worked out this way, so the script's own getters take over once it runs.
 * A getter added to the script for a binding in the markup needs a closure
 * here too: DerivedStateTest checks every binding in both blocks resolves.
 *
 * The visitor's lists are read once per block, by render.php, and passed in.
 * A closure runs once per bound element, and reading the lists checks each
 * pet is still published.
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
	 * The global store's getters the compare bar binds, from assets/js/store.js.
	 *
	 * @param int[] $comparison The pet IDs the visitor is comparing.
	 * @return array<string, \Closure> For the `petsync` namespace.
	 */
	public static function comparison_count( array $comparison ): array {
		$count = count( $comparison );
		return array(
			'comparisonCount' => static fn(): int => $count,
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
