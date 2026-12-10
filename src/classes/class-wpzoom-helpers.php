<?php
/**
 * Class Helpers functions
 *
 * @since   1.1.0
 * @package WPZOOM_Recipe_Card_Blocks
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class for helper functions for structured data render.
 */
class WPZOOM_Helpers {
	public function generateId( $prefix = '' ) {
		return $prefix !== '' ? uniqid( $prefix . '-' ) : uniqid();
	}

	/**
	 * Check whether the current visitor may see an embedded recipe.
	 *
	 * Recipes embedded by ID don't go through the main query's visibility rules,
	 * so every renderer has to enforce them. Users who can edit the recipe still
	 * see it, so an unpublished recipe can be previewed in place.
	 *
	 * WPZOOM_Print::can_print_post() can't be reused here: wpzoom_rcb is not a
	 * publicly viewable post type, so it would hide every embed from guests.
	 *
	 * @since 3.6.5
	 *
	 * @param WP_Post|null $post The recipe post.
	 * @return bool
	 */
	public static function can_view_recipe( $post ) {
		if ( ! $post instanceof WP_Post || 'wpzoom_rcb' !== $post->post_type ) {
			return false;
		}

		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return true;
		}

		return 'publish' === $post->post_status && ! post_password_required( $post );
	}

	/**
	 * Fix tasty links conflict when convert '<' & '>' to unicode.
	 *
	 * This runs after the post was filtered on save, so each decoded tag goes
	 * through wp_kses_post(), and only in text between tags. Inside a tag, or
	 * without a partner, "u003c" and "u003e" become entities (4.0.6).
	 *
	 * @since 2.7.5
	 *
	 * @param string $content The content which should parse.
	 * @return string
	 */
	public static function fix_content_tasty_links_conflict( $content ) {
		if ( ! is_string( $content ) || ( false === strpos( $content, 'u003c' ) && false === strpos( $content, 'u003e' ) ) ) {
			return $content;
		}

		$parts = wp_html_split( $content );

		foreach ( $parts as $i => $part ) {
			if ( false === strpos( $part, 'u003c' ) && false === strpos( $part, 'u003e' ) ) {
				continue;
			}

			// Text between tags: decode whole tags, filtered one by one.
			if ( '<' !== $part[0] ) {
				$part = preg_replace_callback(
					'#(?<!\\\\)u003c((?:(?!u003[ce]).)*?)(?<!\\\\)u003e#s',
					function( $matches ) {
						return wp_kses_post( '<' . $matches[1] . '>' );
					},
					$part
				);
			}

			$parts[ $i ] = preg_replace_callback(
				'#(?<!\\\\)(u003c|u003e)#',
				function( $matches ) {
					return 'u003c' === $matches[1] ? '&lt;' : '&gt;';
				},
				$part
			);
		}

		return implode( '', $parts );
	}

	public function render_attributes( $attributes ) {
		if ( empty( $attributes ) ) {
			return '';
		}

		$render = '';

		if ( is_array( $attributes ) ) {
			foreach ( $attributes as $property => $value ) {
				$render .= sprintf( '%s="%s" ', $property, esc_attr( $value ) );
			}
		} elseif ( is_string( $attributes ) ) {
			$render = $attributes;
		}
		return trim( $render );
	}

	public function render_styles_attributes( $styles ) {
		if ( empty( $styles ) ) {
			return '';
		}

		$render = '';

		if ( is_array( $styles ) ) {
			foreach ( $styles as $property => $value ) {
				$render .= sprintf( '%s: %s; ', $property, $value );
			}
		} elseif ( is_string( $styles ) ) {
			$render = $styles;
		}
		return trim( $render );
	}

	/**
	 * Recipe Card styles, in the order the pickers show them.
	 *
	 * Keep in sync with RECIPE_CARD_STYLES in
	 * src/wpzoom-blocks/recipe-card/components/style-picker.js.
	 *
	 * @since 4.0.0
	 * @return array Style slug => label.
	 */
	public static function get_recipe_card_styles() {
		return array(
			'base'      => __( 'Base', 'recipe-card-blocks-by-wpzoom' ),
			'onyx'      => __( 'Onyx', 'recipe-card-blocks-by-wpzoom' ),
			'simple'    => __( 'Clean', 'recipe-card-blocks-by-wpzoom' ),
			'default'   => __( 'Modern', 'recipe-card-blocks-by-wpzoom' ),
			'newdesign' => __( 'Amber', 'recipe-card-blocks-by-wpzoom' ),
		);
	}

	/**
	 * The Accent Color setting, or '' when it is not set.
	 *
	 * Until 4.0.0 the field was locked and stored #F2A123 on every site; that value is ignored
	 * until the settings page has cleared it (WPZOOM_Settings::set_defaults()).
	 *
	 * @since 4.0.0
	 * @return string A hex color or ''.
	 */
	public static function get_accent_color() {
		$color = (string) WPZOOM_Settings::get( 'wpzoom_rcb_settings_primary_color' );

		if ( '#F2A123' === strtoupper( $color ) && '1' !== (string) WPZOOM_Settings::get( 'wpzoom_rcb_accent_color_unlocked' ) ) {
			return '';
		}

		$color = sanitize_hex_color( $color );

		return $color ? $color : '';
	}

	/**
	 * The "?" button next to the Cook Mode toggle, with the explanation it opens.
	 *
	 * Replaces the line of text printed under the toggle until 4.0.0. Same markup as PRO, so a
	 * card looks the same after upgrading. dist/assets/js/script.js opens, places and closes
	 * it; recipe-card/style.scss styles it.
	 *
	 * @since 4.0.0
	 * @return string HTML, or '' when no description is set in the plugin settings.
	 */
	public static function get_cook_mode_help() {
		$description = WPZOOM_Settings::get( 'wpzoom_rcb_settings_recipe_prevent_sleep_description' );

		if ( empty( $description ) ) {
			return '';
		}

		$tip_id = wp_unique_id( 'wpzoom-nosleep-help-' );

		return sprintf(
			'<span class="wpzoom-nosleep-help no-print"><button type="button" class="wpzoom-nosleep-help-toggle" aria-expanded="false" aria-controls="%1$s" aria-label="%2$s">?</button><span id="%1$s" class="wpzoom-nosleep-help-tip" role="note" hidden>%3$s</span></span>',
			esc_attr( $tip_id ),
			esc_attr__( 'What is Cook Mode?', 'recipe-card-blocks-by-wpzoom' ),
			esc_html( $description )
		);
	}

	/**
	 * A color picked on the card itself (the Colors panel in the block's Styles tab), or ''.
	 *
	 * The keys are PRO's, so the colors carry over after an upgrade. Until 4.0.0 Free had no
	 * per-card colors but wrote #222222 (Modern, Clean) or #E99E3C (Amber) into every new card's
	 * primary_color; those exact (uppercase) values mean "not set". A color equal to $default is
	 * not set either.
	 *
	 * @since 4.0.0
	 * @param array  $settings The card's settings (settings[0]).
	 * @param string $key      Settings key, e.g. 'primary_color' or 'onyx_ink_color'.
	 * @param string $default  The style's own color for that key.
	 * @return string A lowercase hex color or ''.
	 */
	public static function get_card_color( $settings, $key, $default = '' ) {
		$color = isset( $settings[ $key ] ) ? sanitize_hex_color( (string) $settings[ $key ] ) : '';

		// Exact match: old Free wrote these in uppercase, the color picker writes lowercase.
		if ( ! $color || ( 'primary_color' === $key && in_array( $color, array( '#222222', '#E99E3C', '#FFA921' ), true ) ) ) {
			return '';
		}

		$color = strtolower( $color );

		return strtolower( $default ) === $color ? '' : $color;
	}

	/**
	 * A Global Colors setting, or '' when it is unset or equal to its default.
	 *
	 * @since 4.0.0
	 * @param string $option  Option id.
	 * @param string $default The field's default, which means "the template's own color".
	 * @return string A hex color or ''.
	 */
	public static function get_global_color( $option, $default ) {
		$color = sanitize_hex_color( (string) WPZOOM_Settings::get( $option ) );

		return ( $color && strtolower( $color ) !== strtolower( $default ) ) ? $color : '';
	}

	/**
	 * URL of a style's preview image.
	 *
	 * @since 4.0.0
	 * @param string $style Style slug.
	 * @return string
	 */
	public static function get_recipe_card_style_preview( $style ) {
		return untrailingslashit( WPZOOM_RCB_PLUGIN_URL ) . '/dist/assets/images/examples/rcb-example-' . sanitize_key( $style ) . '.jpg';
	}

	/**
	 * Markup for a detail icon (servings, prep time...).
	 *
	 * Inline SVG when the registry has the icon, so no icon font is needed. Icons without an
	 * SVG (Genericons, for example) keep their font class, and the icon fonts are then loaded
	 * for this page only.
	 *
	 * @since 4.0.0
	 * @param string $icon_set Icon set: oldicon, foodicons, dashicons, fa or genericons.
	 * @param string $icon     Icon name inside the set.
	 * @param string $prefix   Font Awesome style (fas, far); other sets ignore it.
	 * @param string $style    Optional inline style for the icon (a color).
	 * @return string
	 */
	public static function get_detail_icon_html( $icon_set, $icon, $prefix = '', $style = '' ) {
		$style_attr = '' !== trim( (string) $style ) ? ' style="' . esc_attr( $style ) . '"' : '';
		$svg        = class_exists( 'WPZOOM_Recipe_Block_Icon_SVG' ) ? WPZOOM_Recipe_Block_Icon_SVG::get_svg( $icon_set, $icon, $prefix ) : null;

		if ( ! empty( $svg ) ) {
			return '<span class="detail-item-icon" aria-hidden="true"' . $style_attr . '>' . $svg . '</span>';
		}

		// Printed after wp_head: WordPress adds late styles in the footer.
		if ( 'dashicons' === $icon_set ) {
			wp_enqueue_style( 'dashicons' );
		} else {
			wp_enqueue_style( WPZOOM_Assets_Manager::$_slug . '-icon-fonts-css' );
		}

		$classes = implode( ' ', array( 'detail-item-icon', $prefix ? $prefix : $icon_set, $icon_set . '-' . $icon ) );

		return sprintf( '<span class="%s"%s></span>', esc_attr( $classes ), $style_attr );
	}

	public function get_block_style( $className ) {
		$style = WPZOOM_Settings::get( 'wpzoom_rcb_settings_template' );
		if ( strpos( $className, 'is-style' ) !== false ) {
			preg_match( '/is-style-(\S*)/', $className, $matches );
			$style = $matches ? $matches[1] : $style;
		}

		return $style;
	}

	public function parse_block_settings( $attrs ) {
		$settings   = isset( $attrs['settings'][0] ) ? $attrs['settings'][0] : array();
		$blockStyle = isset( $attrs['className'] ) ? $this->get_block_style( $attrs['className'] ) : WPZOOM_Settings::get( 'wpzoom_rcb_settings_template' );

		if ( ! isset( $settings['headerAlign'] ) ) {
			$settings['headerAlign'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_heading_content_align' );
		}

		if ( ! isset( $settings['custom_author_name'] ) ) {
			$settings['custom_author_name'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_author_custom_name' );
		}
		if ( ! isset( $settings['displayAuthor'] ) ) {
			$settings['displayAuthor'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_author' );
		}
		if ( ! isset( $settings['displayCourse'] ) ) {
			$settings['displayCourse'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_course' );
		}
		if ( ! isset( $settings['displayCuisine'] ) ) {
			$settings['displayCuisine'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_cuisine' );
		}
		if ( ! isset( $settings['displayDifficulty'] ) ) {
			$settings['displayDifficulty'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_difficulty' );
		}
		if ( ! isset( $settings['displayServings'] ) ) {
			$settings['displayServings'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_servings' );
		}
		if ( ! isset( $settings['displayPrepTime'] ) ) {
			$settings['displayPrepTime'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_preptime' );
		}
		if ( ! isset( $settings['displayCookingTime'] ) ) {
			$settings['displayCookingTime'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_cookingtime' );
		}
		if ( ! isset( $settings['displayTotalTime'] ) ) {
			$settings['displayTotalTime'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_totaltime' );
		}
		if ( ! isset( $settings['displayCalories'] ) ) {
			$settings['displayCalories'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_calories' );
		}
		if ( ! isset( $settings['ingredientsLayout'] ) ) {
			$settings['ingredientsLayout'] = '1-column';
		}

		// The card's own color, else the Accent Color setting, else each template's own color (4.0.0).
		$accent_color = self::get_accent_color();
		$card_color   = self::get_card_color( $settings, 'primary_color' );

		if ( 'default' === $blockStyle || 'simple' === $blockStyle ) {
			$settings['primary_color'] = $card_color ? $card_color : $accent_color;
		} elseif ( 'newdesign' === $blockStyle ) {
			$settings['primary_color'] = $card_color ? $card_color : ( $accent_color ? $accent_color : '#E99E3C' );
		} elseif ( 'base' === $blockStyle ) {
			// Base's accent is set per card only; its stylesheet color otherwise.
			$settings['primary_color'] = self::get_card_color( $settings, 'primary_color', '#041728' );
		} elseif ( 'onyx' === $blockStyle ) {
			// Onyx has its own three colors (onyx_ink_color, onyx_panel_color, onyx_line_color).
			$settings['primary_color'] = '';
		}

		if ( ! isset( $settings['print_btn'] ) ) {
			$settings['print_btn'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_print' );
		}
		if ( ! isset( $settings['pin_btn'] ) ) {
			$settings['pin_btn'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_pin' );
		}
		if ( ! isset( $settings['yamidoo_btn'] ) ) {
			$settings['yamidoo_btn'] = filter_var( WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_yamidoo_ask' ), FILTER_VALIDATE_BOOLEAN );
		}
		if ( ! isset( $settings['pin_has_custom_image'] ) ) {
			$settings['pin_has_custom_image'] = false;
		}
		if ( ! isset( $settings['pin_custom_image'] ) ) {
			$settings['pin_custom_image'] = array();
		}
		if ( ! isset( $settings['hide_header_image'] ) ) {
			$settings['hide_header_image'] = false;
		}
		if ( ! isset( $settings['foodLabels'] ) ) {
			$settings['foodLabels'] = array();
		}
		if ( ! isset( $settings['displayFoodLabels'] ) ) {
			$settings['displayFoodLabels'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_food_labels' );
		}
		if ( ! isset( $settings['locationToShowFoodLabels'] ) ) {
			$settings['locationToShowFoodLabels'] = WPZOOM_Settings::get( 'wpzoom_rcb_settings_location_to_show_food_labels' );
		}
		if ( ! isset( $settings['pinterest_bg_color'] ) ) {
			$settings['pinterest_bg_color'] = '#C62122';
		}
		if ( ! isset( $settings['pinterest_text_color'] ) ) {
			$settings['pinterest_text_color'] = '#FFFFFF';
		}
		if ( ! isset( $settings['print_bg_color'] ) ) {
			$settings['print_bg_color'] = '#222222';
		}
		if ( ! isset( $settings['print_text_color'] ) ) {
			$settings['print_text_color'] = '#FFFFFF';
		}
		if ( ! isset( $settings['icon_details_color'] ) ) {
			$settings['icon_details_color'] = '#6d767f';
		}

		return $settings;
	}

	public function omit( array $array, array $paths ) {
		foreach ( $array as $key => $value ) {
			if ( in_array( $key, $paths ) ) {
				unset( $array[ $key ] );
			}
		}

		return $array;
	}

	public function getNumberFromString( $string ) {
		if ( ! is_string( $string ) ) {
			return false;
		}
		preg_match( '/\d+/', $string, $matches );
		return $matches ? $matches[0] : 0;
	}

	public function convertMinutesToHours( $minutes, $returnArray = false ) {
		$output = '';
		$time   = $this->getNumberFromString( $minutes );

		if ( ! $time ) {
			return $minutes;
		}

		$hours = floor( $time / 60 );
		$mins  = ( $time % 60 );

		if ( $returnArray ) {
			if ( $hours ) {
				$array['hours']['value'] = $hours;
				$array['hours']['unit']  = _n( 'hour', 'hours', (int) $hours, 'recipe-card-blocks-by-wpzoom' );
			}
			if ( $mins ) {
				$array['minutes']['value'] = $mins;
				$array['minutes']['unit']  = _n( 'minute', 'minutes', (int) $mins, 'recipe-card-blocks-by-wpzoom' );
			}

			return $array;
		}

		if ( $hours ) {
			$output = $hours . ' ' . _n( 'hour', 'hours', (int) $hours, 'recipe-card-blocks-by-wpzoom' );
		}

		if ( $mins ) {
			$output .= ' ' . $mins . ' ' . _n( 'minute', 'minutes', (int) $mins, 'recipe-card-blocks-by-wpzoom' );
		}

		return $output;
	}

	public function convert_youtube_url_to_embed( $url ) {
		$embed_url = preg_replace( '/\s*[a-zA-Z\/\/:\.]*youtube.com\/watch\?v=([a-zA-Z0-9\-_]+)([a-zA-Z0-9\/\*\-\_\?\&\;\%\=\.]*)/i', 'https://www.youtube.com/embed/$1?feature=oembed', $url );
		return $embed_url;
	}

	public function convert_vimeo_url_to_embed( $url ) {
		$embed_url = preg_replace( '/\s*[a-zA-Z\/\/:\.]*vimeo.com\/([a-zA-Z0-9\-_]+)([a-zA-Z0-9\/\*\-\_\?\&\;\%\=\.]*)/i', 'https://player.vimeo.com/video/$1', $url );
		return $embed_url;
	}

	public static function deserialize_block_attributes( $encoded_attributes ) {

		if( ! $encoded_attributes ) {
			return $encoded_attributes;
		}
		
		$encoded_attributes = preg_replace( '/u002d/', '-', $encoded_attributes );
		$encoded_attributes = preg_replace( '/u003c/', '<', $encoded_attributes );
		$encoded_attributes = preg_replace( '/u003e/', '>', $encoded_attributes );
		$encoded_attributes = preg_replace( '/u0026/', '&', $encoded_attributes );
		// Regex: /\\"/
		$encoded_attributes = preg_replace( '/u0022/', '"', $encoded_attributes );
		$encoded_attributes = preg_replace( '/u00a0/', ' ', $encoded_attributes );
	 
		return $encoded_attributes;
	}

	/**
	 * Get the amount and unit stored in an ingredient's own fields.
	 *
	 * Recipes made with the Pro version (or imported) keep the amount and unit
	 * separate from the name. Returns nothing when the name already starts with
	 * them, as in recipes imported by older versions, so they aren't shown twice.
	 *
	 * @since 3.6.3
	 *
	 * @param array $ingredient Ingredient attributes.
	 * @return array { amount: string, unit: string }, empty strings when none.
	 */
	public static function get_ingredient_amount( $ingredient ) {
		$none = array( 'amount' => '', 'unit' => '' );

		if ( ! is_array( $ingredient ) || ! empty( $ingredient['isGroup'] ) || empty( $ingredient['parse'] ) || ! is_array( $ingredient['parse'] ) ) {
			return $none;
		}

		$amount = isset( $ingredient['parse']['amount'] ) ? trim( (string) $ingredient['parse']['amount'] ) : '';
		$unit   = isset( $ingredient['parse']['unit'] ) ? trim( (string) $ingredient['parse']['unit'] ) : '';

		if ( '' === $amount && '' === $unit ) {
			return $none;
		}

		$text = ! empty( $ingredient['jsonName'] ) && is_string( $ingredient['jsonName'] ) ? $ingredient['jsonName'] : '';
		$text = preg_replace( '/[\s\x{00A0}]+/u', ' ', trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );

		$prefix = str_replace( ' ', '\s*', preg_quote( trim( $amount . ' ' . $unit ), '/' ) );
		if ( '' !== $text && preg_match( '/^' . $prefix . '(\s|$)/iu', $text ) ) {
			return $none;
		}

		return array( 'amount' => $amount, 'unit' => $unit );
	}

	public static function deserialize_block_attributes_array( $encoded_attributes ) {

		$converted_attributes = array(); 

		if( is_string( $encoded_attributes ) ) {

			$encoded_attributes = self::deserialize_block_attributes( $encoded_attributes );
			return $encoded_attributes;
		
		}

		$encoded_attributes = call_user_func_array( 'self::deserialize_block_attributes', $encoded_attributes );

		return $encoded_attributes;
	}

	/**
	 * Parent post of a recipe post.
	 *
	 * The _wpzoom_rcb_parent_post_id meta links a wpzoom_rcb post to the post
	 * whose recipe card it was created from. Importers and post-duplication
	 * plugins copy that meta onto regular posts as well, where it points at an
	 * unrelated recipe; reading it there sends the card's title, ratings, print
	 * and edit links to that recipe. Only a recipe post can have a parent.
	 *
	 * @since 3.7.0
	 * @param int $post_id Post ID.
	 * @return int Parent post ID, or 0 when the post is not a recipe post, has no parent or is its own parent.
	 */
	public static function get_recipe_parent_id( $post_id ) {

		$post_id = (int) $post_id;

		if ( ! $post_id || 'wpzoom_rcb' !== get_post_type( $post_id ) ) {
			return 0;
		}

		$parent_id = (int) get_post_meta( $post_id, '_wpzoom_rcb_parent_post_id', true );

		if ( ! $parent_id || $parent_id === $post_id ) {
			return 0;
		}

		return $parent_id;

	}

	/**
	 * Meta key on a recipe post holding the key of the Recipe Card it mirrors.
	 *
	 * @since 3.7.0
	 */
	const CARD_KEY_META = '_wpzoom_rcb_card_key';

	/**
	 * Request caches, keyed by parent post ID (placement: by recipe post ID).
	 *
	 * @var array
	 */
	private static $twins_cache     = array();
	private static $cards_cache     = array();
	private static $map_cache       = array();
	private static $primary_cache   = array();
	private static $placement_cache = array();

	/**
	 * Recipe posts created from the Recipe Card blocks of a post.
	 *
	 * Order (matching and the choice of the post's primary recipe follow it):
	 * 1. Recipe posts without a card key, newest first. Before 7.5.0 the newest
	 *    was the one kept in sync and opened by "Edit Recipe", and many sites
	 *    have older duplicates from repeated imports.
	 * 2. Recipe posts with a card key (3.7.0+), oldest first.
	 * Within each group published recipe posts come before drafts, pending and
	 * private ones, as before 3.7.0 (PRO 7.5.0) only published ones were used.
	 *
	 * @since 3.7.0
	 * @param int  $parent_id Post holding the Recipe Card blocks.
	 * @param bool $fresh     Skip the request cache (after creating a recipe post).
	 * @return int[] Recipe post IDs.
	 */
	public static function get_recipe_twins( $parent_id, $fresh = false ) {

		$parent_id = (int) $parent_id;

		if ( ! $parent_id ) {
			return array();
		}

		if ( ! $fresh && isset( self::$twins_cache[ $parent_id ] ) ) {
			return self::$twins_cache[ $parent_id ];
		}

		$ids = get_posts(
			array(
				'post_type'    => 'wpzoom_rcb',
				'post_status'  => 'any',
				'numberposts'  => -1,
				'fields'       => 'ids',
				'orderby'      => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'post__not_in' => array( $parent_id ),
				'meta_key'     => '_wpzoom_rcb_parent_post_id',
				'meta_value'   => $parent_id,
			)
		);

		self::$twins_cache[ $parent_id ] = self::order_recipe_twins( $ids );

		return self::$twins_cache[ $parent_id ];

	}

	/**
	 * Order recipe posts as get_recipe_twins() describes.
	 *
	 * @param int[] $ids Recipe post IDs, newest first.
	 * @return int[]
	 */
	private static function order_recipe_twins( $ids ) {

		$groups = array(
			'keyless_publish' => array(),
			'keyless_other'   => array(),
			'keyed_publish'   => array(),
			'keyed_other'     => array(),
		);

		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$group  = '' === (string) get_post_meta( $id, self::CARD_KEY_META, true ) ? 'keyless' : 'keyed';
			$group .= 'publish' === get_post_status( $id ) ? '_publish' : '_other';

			$groups[ $group ][] = $id;
		}

		sort( $groups['keyed_publish'] );
		sort( $groups['keyed_other'] );

		return array_merge( $groups['keyless_publish'], $groups['keyless_other'], $groups['keyed_publish'], $groups['keyed_other'] );

	}

	/**
	 * Forget cached recipe-post data of a post (after it or its recipe posts
	 * were saved).
	 *
	 * @since 3.7.0
	 * @param int $parent_id Post ID; 0 forgets all.
	 */
	public static function flush_recipe_twins_cache( $parent_id = 0 ) {

		if ( $parent_id ) {
			$parent_id = (int) $parent_id;
			unset( self::$twins_cache[ $parent_id ], self::$cards_cache[ $parent_id ], self::$map_cache[ $parent_id ], self::$primary_cache[ $parent_id ] );
		} else {
			self::$twins_cache   = array();
			self::$cards_cache   = array();
			self::$map_cache     = array();
			self::$primary_cache = array();
		}

		self::$placement_cache = array();

	}

	/**
	 * Recipe Card blocks of a post's saved content, cached for the request.
	 *
	 * @since 3.7.0
	 * @param int $post_id Post ID.
	 * @return array[] See WPZOOM_Recipe_Post_Saver::get_recipe_cards().
	 */
	public static function get_post_recipe_cards( $post_id ) {

		$post_id = (int) $post_id;

		if ( ! $post_id || ! class_exists( 'WPZOOM_Recipe_Post_Saver' ) ) {
			return array();
		}

		if ( ! isset( self::$cards_cache[ $post_id ] ) ) {
			self::$cards_cache[ $post_id ] = WPZOOM_Recipe_Post_Saver::get_recipe_cards( (string) get_post_field( 'post_content', $post_id ) );
		}

		return self::$cards_cache[ $post_id ];

	}

	/**
	 * Recipe post of each Recipe Card of a post, cached for the request.
	 *
	 * @since 3.7.0
	 * @param int $post_id Post ID.
	 * @return int[] Recipe post ID per card index, 0 for cards without one.
	 */
	public static function get_post_card_twins( $post_id ) {

		$post_id = (int) $post_id;

		if ( ! isset( self::$map_cache[ $post_id ] ) ) {
			$cards = self::get_post_recipe_cards( $post_id );

			self::$map_cache[ $post_id ] = empty( $cards ) ? array() : WPZOOM_Recipe_Post_Saver::match_cards_to_twins( $post_id, $cards, false );
		}

		return self::$map_cache[ $post_id ];

	}

	/**
	 * Index (in get_post_recipe_cards()) of the post's primary card: the one its
	 * ratings, JSON-LD, plain element ID and "Edit Recipe" link belong to.
	 *
	 * It is the card whose recipe post comes first in get_recipe_twins() order
	 * among the recipe posts that still match a card, so leftover recipe posts
	 * (older duplicates, recipe posts of removed cards) never take that place.
	 * When that card has no key, the post's first keyless card is primary, as
	 * all keyless cards counted as primary before 3.7.0 (PRO 7.5.0). With no recipe post
	 * matched (creating them is off), the first card is primary.
	 *
	 * @since 3.7.0
	 * @param int $post_id Post ID.
	 * @return int Card index, or -1 when the post holds no Recipe Card.
	 */
	public static function get_primary_card_index( $post_id ) {

		$post_id = (int) $post_id;

		if ( isset( self::$primary_cache[ $post_id ] ) ) {
			return self::$primary_cache[ $post_id ];
		}

		$cards = self::get_post_recipe_cards( $post_id );
		$index = empty( $cards ) ? -1 : 0;

		if ( ! empty( $cards ) ) {
			$map = self::get_post_card_twins( $post_id );

			foreach ( self::get_recipe_twins( $post_id ) as $twin_id ) {
				$found = array_search( $twin_id, $map, true );
				if ( false !== $found ) {
					$index = (int) $found;
					break;
				}
			}

			if ( '' === $cards[ $index ]['key'] ) {
				foreach ( $cards as $i => $card ) {
					if ( '' === $card['key'] ) {
						$index = $i;
						break;
					}
				}
			}
		}

		self::$primary_cache[ $post_id ] = $index;

		return $index;

	}

	/**
	 * Index of a card in get_post_recipe_cards() from its attributes: the
	 * first card with its key, or the first keyless card for a card without
	 * one.
	 *
	 * @since 3.7.0
	 * @param int   $post_id    Post ID.
	 * @param array $attributes Card attributes.
	 * @return int|null Index, or null when the post's saved content holds no such card.
	 */
	public static function find_card_index( $post_id, $attributes ) {

		$card_key = isset( $attributes['recipeKey'] ) && is_scalar( $attributes['recipeKey'] ) ? (string) $attributes['recipeKey'] : '';

		foreach ( self::get_post_recipe_cards( $post_id ) as $i => $card ) {
			if ( $card['key'] === $card_key ) {
				return $i;
			}
		}

		return null;

	}

	/**
	 * Where a recipe post's Recipe Card is in its parent post.
	 *
	 * @since 3.7.0
	 * @param int $recipe_id Recipe post ID.
	 * @return array {
	 *     @type int       $parent    Parent post ID, 0 for a standalone recipe.
	 *     @type bool|null $in_parent Whether the parent still holds this recipe's card;
	 *                                null when the parent holds no Recipe Card at all.
	 *     @type bool      $primary   Whether it is the parent's primary recipe.
	 *     @type string    $anchor    Element ID of its card when it is not the primary one.
	 * }
	 */
	public static function get_recipe_placement( $recipe_id ) {

		$recipe_id = (int) $recipe_id;

		if ( isset( self::$placement_cache[ $recipe_id ] ) ) {
			return self::$placement_cache[ $recipe_id ];
		}

		$placement = array(
			'parent'    => 0,
			'in_parent' => null,
			'primary'   => true,
			'anchor'    => '',
		);

		$parent_id = self::get_recipe_parent_id( $recipe_id );

		if ( $parent_id ) {
			$placement['parent'] = $parent_id;

			$cards = self::get_post_recipe_cards( $parent_id );

			if ( ! empty( $cards ) ) {
				$index = array_search( $recipe_id, self::get_post_card_twins( $parent_id ), true );

				$placement['in_parent'] = false !== $index;

				if ( false !== $index && $index !== self::get_primary_card_index( $parent_id ) ) {
					$placement['primary'] = false;
					if ( class_exists( 'WPZOOM_Recipe_Card_Block' ) ) {
						$placement['anchor'] = WPZOOM_Recipe_Card_Block::get_card_dom_id( $parent_id, $cards[ $index ]['attrs'], $index );
					}
				}
			}
		}

		self::$placement_cache[ $recipe_id ] = $placement;

		return $placement;

	}

	/**
	 * Post ID an embedded recipe (Insert Existing Recipe block, shortcode,
	 * Elementor widget) rates under: its parent post when that is another post
	 * still holding a Recipe Card and the recipe is the parent's primary one,
	 * otherwise the recipe post itself. The first two conditions are the
	 * pre-3.7.0 rule.
	 *
	 * @since 3.7.0
	 * @param int $recipe_id Embedded recipe post ID.
	 * @param int $host_id   Post showing the embed.
	 * @return int
	 */
	public static function get_embed_rating_id( $recipe_id, $host_id ) {

		$recipe_id = (int) $recipe_id;
		$parent_id = self::get_recipe_parent_id( $recipe_id );

		if ( $parent_id && $parent_id !== (int) $host_id && has_block( 'wpzoom-recipe-card/block-recipe-card', $parent_id ) && self::get_recipe_placement( $recipe_id )['primary'] ) {
			return $parent_id;
		}

		return $recipe_id;

	}

	/**
	 * Recipe post mirroring a Recipe Card of a post.
	 *
	 * With a card key: the recipe post created for that card. Without one: the
	 * recipe post of the post's primary card, else its first recipe post.
	 *
	 * @since 3.7.0
	 * @param int    $parent_id Post holding the Recipe Card.
	 * @param string $card_key  The card's `recipeKey` attribute, if any.
	 * @return int Recipe post ID, or 0 when there is none.
	 */
	public static function get_recipe_twin_id( $parent_id, $card_key = '' ) {

		$twins = self::get_recipe_twins( $parent_id );

		if ( empty( $twins ) ) {
			return 0;
		}

		if ( '' === (string) $card_key ) {
			$index = self::get_primary_card_index( $parent_id );
			$map   = self::get_post_card_twins( $parent_id );

			return $index >= 0 && ! empty( $map[ $index ] ) ? (int) $map[ $index ] : $twins[0];
		}

		foreach ( $twins as $twin_id ) {
			if ( (string) get_post_meta( $twin_id, self::CARD_KEY_META, true ) === (string) $card_key ) {
				return $twin_id;
			}
		}

		return 0;

	}

}


/*
 Exclude specific images from being used in Jetpack's Lazy Load
=========================================== */
add_filter( 'jetpack_lazy_images_blacklisted_classes', 'wpzoom_rcb_exclude_custom_classes_from_lazy_load', 999, 1 );

if ( ! function_exists( 'wpzoom_rcb_exclude_custom_classes_from_lazy_load' ) ) {
	function wpzoom_rcb_exclude_custom_classes_from_lazy_load( $classes ) {
		$classes[] = 'wpzoom-recipe-card-image';
		$classes[] = 'direction-step-image';
		return $classes;
	}
}

