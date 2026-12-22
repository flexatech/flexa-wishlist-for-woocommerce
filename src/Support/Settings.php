<?php

declare(strict_types=1);

namespace Flexa\Wishlist\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for the `flexa_wishlist_settings` option: the typed
 * schema, defaults, type-coerced reads, and the sanitizer used on every write.
 * The REST controllers, renderers, storefront config, jobs, and CLI all go
 * through here so the schema can never drift between callers (§11.4, §23.2).
 *
 * The option is a nested map of groups. Reads return the full shape merged over
 * defaults and coerced; writes accept a partial payload (any subset of groups /
 * keys) and merge over what is stored so a one-toggle save never wipes the rest.
 */
final class Settings {
	public const OPTION_KEY = 'flexa_wishlist_settings';

	public const PRESETS          = [ 'flexa', 'minimal', 'classic', 'custom' ];
	public const ICONS            = [ 'heart', 'star', 'bookmark' ];
	public const RADII            = [ 'none', 'sm', 'md', 'lg', 'full' ];
	public const PAGE_LAYOUTS     = [ 'grid', 'list' ];
	public const LOOP_POSITIONS   = [ 'on_image', 'after_add_to_cart', 'none' ];
	public const SINGLE_POSITIONS = [ 'after_add_to_cart', 'before_add_to_cart', 'after_summary', 'none' ];
	public const VISIBILITIES     = [ 'private', 'shared', 'public' ];
	public const SHARE_CHANNELS   = [ 'email', 'whatsapp', 'x', 'facebook', 'pinterest' ];

	/**
	 * The full default settings payload, grouped. Everything ships tuned so the
	 * plugin looks and works right with zero configuration (§2, §28).
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return apply_filters(
			'flexa_wishlist/default_settings',
			[
				'general'    => [
					'enabled'           => true,
					'guest_wishlists'   => true,
					'retention_days'    => 30,
					// Stored in English; all() shows it translated (default_texts()).
					'default_list_name' => 'Favorites',
					'page_id'           => 0,
				],
				'appearance' => [
					'preset'       => 'flexa',
					// Empty accent = inherit the theme / WooCommerce primary color
					// (best-effort detection with a safe neutral fallback). §11.5.
					'accent_color' => '',
					'icon'         => 'heart',
					'radius'       => 'md',
				],
				'button'     => [
					'position_loop'   => 'on_image',
					'position_single' => 'after_add_to_cart',
					'label_add'       => 'Add to Wishlist',
					'label_added'     => 'In Wishlist',
				],
				'page'       => [
					'layout'      => 'grid',
					'per_page'    => 24,
					'show_price'  => true,
					'show_stock'  => true,
					'add_to_cart' => true,
				],
				'sharing'    => [
					'enabled'         => true,
					'channels'        => self::SHARE_CHANNELS,
					'show_owner_name' => true,
					'allow_indexing'  => false,
				],
				'counter'    => [
					'auto_inject' => false,
				],
				'advanced'   => [
					'remove_after_add_to_cart' => false,
					'show_quantity'            => false,
					'load_scripts_all_pages'   => false,
					'delete_data_on_uninstall' => false,
				],
			]
		);
	}

	/**
	 * Stored settings merged over defaults, every value coerced back to its
	 * declared type so a hand-edited or corrupt option can never hand a consumer
	 * the wrong type.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION_KEY, [] );
		if ( ! is_array( $stored ) ) {
			$stored = [];
		}

		return self::localized( self::coerce( $stored ) );
	}

	/**
	 * A stored value as saved, with a default text still in English rather
	 * than translated. For what gets written elsewhere, such as the name a new
	 * default list is saved under.
	 */
	public static function stored( string $group, string $key ): mixed {
		$all = self::for_storage( self::all() );

		return is_array( $all[ $group ] ?? null ) ? ( $all[ $group ][ $key ] ?? null ) : null;
	}

	/**
	 * The full settings as they are saved: a text equal to its translated
	 * default goes back to the English default, so a text the merchant never
	 * changed keeps following the site language.
	 *
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	public static function for_storage( array $settings ): array {
		foreach ( self::default_texts() as $group => $texts ) {
			foreach ( $texts as $key => [ $english, $translated ] ) {
				if ( isset( $settings[ $group ][ $key ] ) && $settings[ $group ][ $key ] === $translated ) {
					$settings[ $group ][ $key ] = $english;
				}
			}
		}

		return $settings;
	}

	/**
	 * A text still at its English default shows in the site language.
	 *
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function localized( array $settings ): array {
		foreach ( self::default_texts() as $group => $texts ) {
			foreach ( $texts as $key => [ $english, $translated ] ) {
				if ( isset( $settings[ $group ][ $key ] ) && $settings[ $group ][ $key ] === $english ) {
					$settings[ $group ][ $key ] = $translated;
				}
			}
		}

		return $settings;
	}

	/**
	 * The texts that follow the site language while left at their default:
	 * group => key => [ English default, its translation ]. Keep the English
	 * identical to defaults().
	 *
	 * @return array<string, array<string, array{0:string,1:string}>>
	 */
	private static function default_texts(): array {
		// Before init, gettext would load the text domain too early.
		if ( ! did_action( 'init' ) ) {
			return [];
		}

		return [
			'general' => [
				'default_list_name' => [ 'Favorites', __( 'Favorites', 'flexa-wishlist-for-woocommerce' ) ],
			],
			'button'  => [
				'label_add'   => [ 'Add to Wishlist', __( 'Add to Wishlist', 'flexa-wishlist-for-woocommerce' ) ],
				'label_added' => [ 'In Wishlist', __( 'In Wishlist', 'flexa-wishlist-for-woocommerce' ) ],
			],
		];
	}

	/**
	 * Read a single group with its default fallback.
	 *
	 * @return array<string, mixed>
	 */
	public static function group( string $group ): array {
		$all = self::all();
		$val = $all[ $group ] ?? [];

		return is_array( $val ) ? $val : [];
	}

	/**
	 * Read a single "group.key" value with its default fallback.
	 */
	public static function get( string $group, string $key ): mixed {
		$g = self::group( $group );

		return $g[ $key ] ?? null;
	}

	/**
	 * Sanitize an incoming (possibly partial) payload against the schema and
	 * merge it over the stored settings. Unknown groups/keys are dropped so
	 * arbitrary client input is never persisted.
	 *
	 * @param array<string, mixed> $incoming
	 * @return array<string, mixed> The full settings to persist.
	 */
	public static function sanitize_merge( array $incoming ): array {
		$current = self::all();

		foreach ( $incoming as $group => $values ) {
			if ( ! is_array( $values ) || ! isset( $current[ $group ] ) || ! is_array( $current[ $group ] ) ) {
				continue;
			}
			$current[ $group ] = self::sanitize_group( (string) $group, $values, $current[ $group ] );
		}

		return self::for_storage( $current );
	}

	/**
	 * @param array<string, mixed> $stored
	 * @return array<string, mixed>
	 */
	private static function coerce( array $stored ): array {
		$out = self::defaults();

		foreach ( $out as $group => $defaults ) {
			if ( isset( $stored[ $group ] ) && is_array( $stored[ $group ] ) ) {
				$out[ $group ] = self::sanitize_group( (string) $group, $stored[ $group ], $defaults );
			}
		}

		return $out;
	}

	/**
	 * Coerce/sanitize one group's incoming values over its current values.
	 *
	 * @param array<string, mixed> $incoming
	 * @param array<string, mixed> $current
	 * @return array<string, mixed>
	 */
	private static function sanitize_group( string $group, array $incoming, array $current ): array {
		$out = $current;

		switch ( $group ) {
			case 'general':
				self::set_bool( $out, $incoming, 'enabled' );
				self::set_bool( $out, $incoming, 'guest_wishlists' );
				self::set_int( $out, $incoming, 'retention_days', 1, 3650 );
				self::set_text( $out, $incoming, 'default_list_name' );
				self::set_int( $out, $incoming, 'page_id', 0, PHP_INT_MAX );
				break;

			case 'appearance':
				self::set_enum( $out, $incoming, 'preset', self::PRESETS );
				self::set_color( $out, $incoming, 'accent_color' );
				self::set_enum( $out, $incoming, 'icon', self::ICONS );
				self::set_enum( $out, $incoming, 'radius', self::RADII );
				break;

			case 'button':
				self::set_enum( $out, $incoming, 'position_loop', self::LOOP_POSITIONS );
				self::set_enum( $out, $incoming, 'position_single', self::SINGLE_POSITIONS );
				self::set_text( $out, $incoming, 'label_add' );
				self::set_text( $out, $incoming, 'label_added' );
				break;

			case 'page':
				self::set_enum( $out, $incoming, 'layout', self::PAGE_LAYOUTS );
				self::set_int( $out, $incoming, 'per_page', 1, 96 );
				self::set_bool( $out, $incoming, 'show_price' );
				self::set_bool( $out, $incoming, 'show_stock' );
				self::set_bool( $out, $incoming, 'add_to_cart' );
				break;

			case 'sharing':
				self::set_bool( $out, $incoming, 'enabled' );
				if ( array_key_exists( 'channels', $incoming ) && is_array( $incoming['channels'] ) ) {
					$out['channels'] = array_values(
						array_intersect( self::SHARE_CHANNELS, array_map( 'strval', $incoming['channels'] ) )
					);
				}
				self::set_bool( $out, $incoming, 'show_owner_name' );
				self::set_bool( $out, $incoming, 'allow_indexing' );
				break;

			case 'counter':
				self::set_bool( $out, $incoming, 'auto_inject' );
				break;

			case 'advanced':
				self::set_bool( $out, $incoming, 'remove_after_add_to_cart' );
				self::set_bool( $out, $incoming, 'show_quantity' );
				self::set_bool( $out, $incoming, 'load_scripts_all_pages' );
				self::set_bool( $out, $incoming, 'delete_data_on_uninstall' );
				break;
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $out
	 * @param array<string, mixed> $in
	 */
	private static function set_bool( array &$out, array $in, string $key ): void {
		if ( array_key_exists( $key, $in ) ) {
			$out[ $key ] = self::to_bool( $in[ $key ] );
		}
	}

	/**
	 * @param array<string, mixed> $out
	 * @param array<string, mixed> $in
	 */
	private static function set_int( array &$out, array $in, string $key, int $min, int $max ): void {
		if ( array_key_exists( $key, $in ) && is_numeric( $in[ $key ] ) ) {
			$out[ $key ] = max( $min, min( $max, (int) $in[ $key ] ) );
		}
	}

	/**
	 * @param array<string, mixed> $out
	 * @param array<string, mixed> $in
	 */
	private static function set_text( array &$out, array $in, string $key ): void {
		if ( array_key_exists( $key, $in ) ) {
			$out[ $key ] = sanitize_text_field( (string) $in[ $key ] );
		}
	}

	/**
	 * @param array<string, mixed> $out
	 * @param array<string, mixed> $in
	 * @param list<string|int>     $allowed
	 */
	private static function set_enum( array &$out, array $in, string $key, array $allowed ): void {
		if ( array_key_exists( $key, $in ) ) {
			$val = is_int( $allowed[0] ?? null ) ? (int) $in[ $key ] : (string) $in[ $key ];
			if ( in_array( $val, $allowed, true ) ) {
				$out[ $key ] = $val;
			}
		}
	}

	/**
	 * @param array<string, mixed> $out
	 * @param array<string, mixed> $in
	 */
	private static function set_color( array &$out, array $in, string $key ): void {
		if ( ! array_key_exists( $key, $in ) ) {
			return;
		}
		$raw = trim( (string) $in[ $key ] );
		if ( '' === $raw ) {
			$out[ $key ] = '';
			return;
		}
		$hex = sanitize_hex_color( $raw );
		if ( is_string( $hex ) && '' !== $hex ) {
			$out[ $key ] = $hex;
		}
	}

	/**
	 * Deterministic boolean coercion mirroring rest_sanitize_boolean() semantics.
	 * Kept local so the schema never depends on a templated WP stub that static
	 * analysis cannot resolve from a mixed value.
	 */
	private static function to_bool( mixed $value ): bool {
		if ( is_string( $value ) ) {
			$value = strtolower( trim( $value ) );
			if ( in_array( $value, [ 'false', '0', '', 'off', 'no' ], true ) ) {
				return false;
			}
		}

		return (bool) $value;
	}
}
