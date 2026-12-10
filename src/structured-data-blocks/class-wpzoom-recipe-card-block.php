<?php
/**
 * Recipe Card Block
 *
 * @since   1.1.0
 * @package WPZOOM_Recipe_Card_Blocks
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main WPZOOM_Recipe_Card_Block Class.
 */
class WPZOOM_Recipe_Card_Block {
	/**
	 * The post Object.
	 *
	 * @since 1.1.0
	 */
	private static $recipe;

	/**
	 * Class instance Structured Data Helpers.
	 *
	 * @var WPZOOM_Structured_Data_Helpers
	 * @since 1.1.0
	 */
	public static $structured_data_helpers;

	/**
	 * Class instance Helpers.
	 *
	 * @var WPZOOM_Helpers
	 * @since 1.1.0
	 */
	public static $helpers;

	/**
	 * Recipe Block ID.
	 *
	 * @since 1.2.0
	 */
	public static $recipeBlockID;

	/**
	 * Block attributes.
	 *
	 * @since 1.1.0
	 */
	public static $attributes;

	/**
	 * Block settings.
	 *
	 * @since 1.1.0
	 */
	public static $settings;

	/**
	 * Block active style.
	 *
	 * @since 1.1.0
	 */
	public static $style;

	/**
	 * The post ID that ratings for this recipe card are keyed to.
	 *
	 * Deliberately separate from $recipe_ID, which gets reassigned to the
	 * parent post and drives titles, thumbnails and taxonomies.
	 *
	 * @since 3.5.0
	 */
	public static $recipe_ID_rating = 0;

	/*
	 * Several Recipe Cards per post (3.7.0), matching Recipe Card Blocks PRO
	 * 7.5.0 so content and ratings stay valid when moving between the two.
	 */

	/**
	 * Recipes being rendered by embeds (Insert Existing Recipe, shortcode,
	 * Elementor widget), innermost last. Each entry: `rating_id`.
	 *
	 * @since 3.7.0
	 * @var array[]
	 */
	private static $render_context = array();

	/**
	 * Per post being rendered: cards rendered so far in the current pass over
	 * its content (any Recipe Card, embedded ones included) and native cards
	 * rendered so far (to know which card of the post's content is being
	 * rendered). Both restart whenever the post's content is rendered again.
	 *
	 * @since 3.7.0
	 * @var array<int, int>
	 */
	private static $element_counts   = array();
	private static $native_positions = array();

	/**
	 * Index in WPZOOM_Helpers::get_post_recipe_cards() of the native card being
	 * rendered; null for embedded cards and cards not in the post's saved
	 * content (previews, synced patterns).
	 *
	 * @since 3.7.0
	 * @var int|null
	 */
	private static $current_card_index = null;

	/**
	 * Per post being viewed: the card the rating stars and Jump/Print buttons
	 * added around the post content belong to. The post's primary card, or
	 * the first card rendered when it holds only embeds.
	 *
	 * @since 3.7.0
	 * @var array<int, array>
	 */
	private static $content_card = array();

	/**
	 * Restart the per-post counters when a post's content is rendered again
	 * (themes and SEO plugins may render it more than once per request).
	 * Runs on `the_content` before blocks are rendered.
	 *
	 * @since 3.7.0
	 * @param string $content Post content.
	 * @return string Unchanged.
	 */
	public static function start_content_pass( $content ) {
		$host_id = (int) get_the_ID();

		unset( self::$element_counts[ $host_id ], self::$native_positions[ $host_id ] );

		return $content;
	}

	/**
	 * Suffix for element IDs inside the card being rendered (unit switcher,
	 * Cook Mode, scoped colours). On the post being viewed: none for its first
	 * card, so existing IDs stay, then "-2", "-3"... Elsewhere (archives showing
	 * several posts, editor previews): "-p{post}-{n}", unique on the page.
	 *
	 * @since 3.7.0
	 * @return string
	 */
	public static function get_element_suffix() {
		$host_id = (int) get_the_ID();
		$count   = isset( self::$element_counts[ $host_id ] ) ? self::$element_counts[ $host_id ] : 1;

		if ( is_singular() && $host_id === (int) get_queried_object_id() ) {
			return $count > 1 ? '-' . $count : '';
		}

		return '-p' . $host_id . '-' . $count;
	}

	/**
	 * Called by an embed before it renders a recipe post's blocks, so the
	 * card rates under the recipe the embed shows instead of guessing it from
	 * the host post's content.
	 *
	 * @since 3.7.0
	 * @param int $rating_id Post ID the embedded recipe's ratings are stored under.
	 */
	public static function push_render_context( $rating_id ) {
		self::$render_context[] = array( 'rating_id' => (int) $rating_id );
	}

	/**
	 * Called by an embed after it rendered a recipe post's blocks.
	 *
	 * @since 3.7.0
	 */
	public static function pop_render_context() {
		array_pop( self::$render_context );
	}

	/**
	 * Whether a Recipe Card is its post's primary recipe: the one that rates
	 * under the post itself, outputs the post's JSON-LD and keeps the card's
	 * plain element ID (Jump to Recipe, Print snippet). See
	 * WPZOOM_Helpers::get_primary_card_index(). Cards that are not in the
	 * post's saved content (previews, synced patterns) count as primary, as
	 * every card did before 3.7.0.
	 *
	 * @since 3.7.0
	 * @param int      $host_id    Post the card is in.
	 * @param array    $attributes Card attributes.
	 * @param int|null $index      Card index in the post's content, when known.
	 * @return bool
	 */
	public static function is_primary_card( $host_id, $attributes, $index = null ) {

		$host_id = (int) $host_id;

		if ( ! $host_id || 'wpzoom_rcb' === get_post_type( $host_id ) ) {
			return true;
		}

		if ( null === $index ) {
			$index = WPZOOM_Helpers::find_card_index( $host_id, $attributes );
		}

		if ( null === $index ) {
			return true;
		}

		return (int) $index === WPZOOM_Helpers::get_primary_card_index( $host_id );

	}

	/**
	 * Element ID of a Recipe Card. The primary card keeps the plain ID that
	 * Jump to Recipe and the Print snippet link to; every other card adds its
	 * key (or its position, for a card without one), so IDs are unique and
	 * stay the same however often the content is rendered. Print looks cards
	 * up by this ID.
	 *
	 * @since 3.7.0
	 * @param int      $host_id    Post the card is in.
	 * @param array    $attributes Card attributes.
	 * @param int|null $index      Card index in the post's content, when known.
	 * @return string
	 */
	public static function get_card_dom_id( $host_id, $attributes, $index = null ) {

		$base = isset( $attributes['id'] ) && is_string( $attributes['id'] ) && '' !== $attributes['id'] ? $attributes['id'] : 'wpzoom-recipe-card';

		if ( null === $index ) {
			$index = WPZOOM_Helpers::find_card_index( $host_id, $attributes );
		}

		if ( self::is_primary_card( $host_id, $attributes, $index ) ) {
			return $base;
		}

		$card_key = isset( $attributes['recipeKey'] ) && is_scalar( $attributes['recipeKey'] ) ? (string) $attributes['recipeKey'] : '';

		return $base . '-' . sanitize_html_class( '' !== $card_key ? $card_key : 'card-' . ( (int) $index + 1 ) );

	}

	/**
	 * Whether the card being rendered is a second or later Recipe Card of the
	 * post being viewed (not an embedded recipe, not the primary card).
	 *
	 * @since 3.7.0
	 * @return bool
	 */
	private static function is_secondary_native_card() {
		return empty( self::$render_context ) && ! self::is_primary_card( get_the_ID(), (array) self::$attributes, self::$current_card_index );
	}

	/**
	 * Rating ID of a Recipe Card that is not its post's primary recipe: its
	 * own recipe post. 0 for the primary card, which keeps rating under the
	 * post itself as it always has, and for a card whose recipe post does
	 * not exist (yet).
	 *
	 * @since 3.7.0
	 * @param array $attributes Card attributes.
	 * @return int
	 */
	private static function get_secondary_card_rating_id( $attributes ) {

		$host_id = (int) get_the_ID();
		$index   = null !== self::$current_card_index ? self::$current_card_index : WPZOOM_Helpers::find_card_index( $host_id, $attributes );

		if ( null === $index || self::is_primary_card( $host_id, $attributes, $index ) ) {
			return 0;
		}

		$twins = WPZOOM_Helpers::get_post_card_twins( $host_id );

		return ! empty( $twins[ $index ] ) ? (int) $twins[ $index ] : 0;

	}


	/**
	 * The Constructor.
	 */
	public function __construct() {
		self::$structured_data_helpers = new WPZOOM_Structured_Data_Helpers();
		self::$helpers                 = new WPZOOM_Helpers();

		add_action( 'wp', array( $this, 'maybe_filter_shortcode_content' ) );

		// Per-post card counters restart with each render of a post's content (3.7.0).
		add_filter( 'the_content', array( __CLASS__, 'start_content_pass' ), 1 );
	}

	/**
	 * Hook the_content on posts that only embed a recipe via [wpzoom_rcb_post].
	 *
	 * render() normally registers that filter, but it is the block render
	 * callback - on a shortcode-only post it never runs, so the automatic
	 * rating stars never got a chance to appear.
	 *
	 * @since 3.5.0
	 * @return void
	 */
	public function maybe_filter_shortcode_content() {
		if ( ! is_singular() ) {
			return;
		}

		if ( WPZOOM_Assets_Manager::has_cpt_rcb_shortcode() ) {
			add_filter( 'the_content', array( $this, 'filter_the_content' ) );
		}
	}

	public function filter_the_content( $content ) {
		$content = WPZOOM_Helpers::fix_content_tasty_links_conflict( $content );

		if ( self::is_built_with_elementor() ) {
			return $content;
		}

		$has_recipe_card_block = strpos( $content, 'wp-block-wpzoom-recipe-card-block-recipe-card' );

		if ( false !== $has_recipe_card_block ) {
			// Follow the post's primary card, not the card rendered last.
			$host_id = (int) get_the_ID();
			$saved   = array( self::$recipe_ID_rating, self::$recipeBlockID );
			if ( isset( self::$content_card[ $host_id ] ) ) {
				self::$recipe_ID_rating = self::$content_card[ $host_id ]['rating_id'];
				self::$recipeBlockID    = self::$content_card[ $host_id ]['element_id'];
			}

			$content = self::prepend_content_recipe_buttons( $content );
			$content = self::add_rating_stars_to_content( $content );

			self::$recipe_ID_rating = $saved[0];
			self::$recipeBlockID    = $saved[1];
		} elseif ( WPZOOM_Assets_Manager::has_cpt_rcb_shortcode() ) {
			// Shortcode embeds: the card markup is added later (do_shortcode runs
			// at priority 11), so only the surrounding rating stars apply here.
			$content = self::add_rating_stars_to_content( $content );
		}

		return $content;
	}

	/**
	 * Resolve the post ID that ratings for this recipe card are keyed to.
	 *
	 * Mirrors WPZOOM_Premium_Recipe_Card_Block's resolution so that ratings
	 * collected here stay valid after upgrading to PRO, and vice versa. The
	 * quirks are intentional - do not "fix" them here alone or the two
	 * plugins will disagree about which post a rating belongs to.
	 *
	 * @since 3.5.0
	 * @return int
	 */
	public static function resolve_recipe_id_for_rating() {
		global $post;

		// 3.7.0, as PRO 7.5.0: an embed passes the recipe it shows, and a second
		// or later card rates under its own recipe post. A post's primary card
		// keeps the lookup below.
		if ( ! empty( self::$render_context ) ) {
			$context = end( self::$render_context );
			return (int) $context['rating_id'];
		}

		if ( ! empty( self::$attributes ) ) {
			$secondary_rating_id = self::get_secondary_card_rating_id( self::$attributes );
			if ( $secondary_rating_id ) {
				return $secondary_rating_id;
			}
		}

		$recipe_ID_rating = (int) get_the_ID();

		// Insert Existing Recipe block.
		if ( $post instanceof WP_Post && has_block( 'wpzoom-recipe-card/recipe-block-from-posts' ) ) {
			$atts    = array();
			$pattern = '/<!--\s+wp:(wpzoom\-recipe\-card\/recipe\-block\-from\-posts)(\s+(\{.*?\}))?\s+(\/)?-->/';

			preg_match_all( $pattern, $post->post_content, $matches );

			if ( isset( $matches[3] ) ) {
				foreach ( $matches[3] as $block_attributes_json ) {
					if ( ! empty( $block_attributes_json ) ) {
						$atts = json_decode( $block_attributes_json, true );
					}
				}
			}

			if ( isset( $atts['postId'] ) ) {
				$recipe_ID_rating = self::resolve_rating_parent( intval( $atts['postId'] ) );
			}
		}

		// [wpzoom_rcb_post] shortcode.
		if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'wpzoom_rcb_post' ) ) {
			preg_match_all( '/\[wpzoom_rcb_post(.*?)\]/', $post->post_content, $matches );

			if ( isset( $matches[1][0] ) ) {
				$shortcode_id     = (int) filter_var( $matches[1][0], FILTER_SANITIZE_NUMBER_INT );
				$recipe_ID_rating = self::resolve_rating_parent( $shortcode_id );
			}
		}

		// Elementor recipe-card-CPT widget.
		if ( self::is_built_with_elementor() ) {
			$elementor_data = get_post_meta( get_the_ID(), '_elementor_data' );

			if ( isset( $elementor_data[0] ) && is_string( $elementor_data[0] ) ) {
				$widgets = array();
				$ids     = array();

				preg_match_all( '/"widgetType":"([^"]*)/i', $elementor_data[0], $widgets, PREG_SET_ORDER );
				preg_match_all( '/"rcb_post_id":"([^"]*)/i', $elementor_data[0], $ids, PREG_SET_ORDER );

				foreach ( $widgets as $found ) {
					if ( in_array( 'wpzoom-elementor-recipe-card-widget-cpt', $found, true ) && isset( $ids[0][1] ) ) {
						$recipe_ID_rating = self::resolve_rating_parent( intval( $ids[0][1] ) );
					}
				}
			}
		}

		return $recipe_ID_rating;
	}

	/**
	 * Prefer an embedded recipe's parent post when that parent is a different
	 * post that itself contains a recipe card; otherwise use the recipe itself.
	 *
	 * @since 3.5.0
	 * @param int $embedded_recipe_id The embedded recipe post ID.
	 * @return int
	 */
	public static function resolve_rating_parent( $embedded_recipe_id ) {
		// Same rule as PRO 7.5.0: the parent only when it still holds a card and
		// the recipe is its primary one.
		return WPZOOM_Helpers::get_embed_rating_id( $embedded_recipe_id, get_the_ID() );
	}

	/**
	 * Build the Cook Mode toggle.
	 *
	 * Cook Mode keeps the device screen awake while the reader is cooking. The
	 * actual wake-lock is handled by NoSleep.js on the front end.
	 *
	 * @since 3.5.0
	 * @return string Markup, or an empty string when the feature is off.
	 */
	public static function get_cook_mode_toggle() {
		if ( '1' !== WPZOOM_Settings::get( 'wpzoom_rcb_settings_recipe_enable_prevent_sleep_toggle' ) ) {
			return '';
		}

		$label = WPZOOM_Settings::get( 'wpzoom_rcb_settings_recipe_prevent_sleep_label' );

		$output = '<div class="wpzoom-nosleep-toggle-container no-print">'
			. '<label class="switch">'
			. '<input type="checkbox" id="toggle_button' . esc_attr( self::get_element_suffix() ) . '" class="wpzoom-rcb-cook-mode-toggle">'
			. '<div class="slider round"></div>'
			. '</label>';

		if ( ! empty( $label ) ) {
			$output .= '<span class="wpzoom-nosleep-label">' . esc_html( $label ) . '</span>';
		}

		// The description opens from a "?" button since 4.0.0, as in PRO.
		$output .= WPZOOM_Helpers::get_cook_mode_help();

		return $output . '</div>';
	}

	/**
	 * Optionally add the rating stars above and/or below the post content.
	 *
	 * Driven by the Rating Display settings.
	 *
	 * @since 3.5.0
	 * @param string $content The post content.
	 * @return string
	 */
	public static function add_rating_stars_to_content( $content ) {
		if ( '1' !== WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_rating_stars' ) ) {
			return $content;
		}

		if ( ! function_exists( 'wpzoom_rcb_rating_stars' ) ) {
			return $content;
		}

		// render() sets this for block content. On a shortcode-only post render()
		// never ran, so resolve it here - using get_the_ID() would key the stars
		// to the host post rather than the embedded recipe.
		$recipe_ID_rating = self::$recipe_ID_rating ? self::$recipe_ID_rating : self::resolve_recipe_id_for_rating();

		$output = wpzoom_rcb_rating_stars( $recipe_ID_rating );

		if ( empty( $output ) ) {
			return $content;
		}

		return self::place_rating_stars( $content, $output );
	}

	/**
	 * Place already-rendered rating stars around the post content.
	 *
	 * Split out from add_rating_stars_to_content() so the Elementor path can
	 * reuse it - both builders must honour the same Rating Display settings.
	 *
	 * @since 3.5.0
	 * @param string $content The post content.
	 * @param string $output  The rendered rating stars markup.
	 * @return string
	 */
	public static function place_rating_stars( $content, $output ) {
		if ( '1' === WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_rating_stars_meta' ) ) {
			$output = '<span class="wpzoom-rating-stars-outputter" data-js-move="true" data-js-selector=".entry-meta">' . $output . '</span>';
		}

		switch ( WPZOOM_Settings::get( 'wpzoom_rcb_settings_rating_star_position' ) ) {
			case 'bottom-content':
				return $content . $output;

			case 'both-content':
				return $output . $content . $output;

			case 'top-content':
			default:
				return $output . $content;
		}
	}

	public static function is_built_with_elementor( $post_id = false ) {
		$post_id = ! $post_id ? get_the_ID() : $post_id;
		$document = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance->documents->get( $post_id ) : false;
		if ( $document && $document->is_built_with_elementor() ) {
			return true;
		}
		return false;
	}

	/**
	 * Registers the recipe-card block as a server-side rendered block.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// The styles this plugin can render, on the filter PRO uses for the same list.
		add_filter(
			'wpzoom_rcb_templates',
			function ( $templates ) {
				return array_merge( (array) $templates, WPZOOM_Helpers::get_recipe_card_styles() );
			}
		);

		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		if ( wpzoom_rcb_block_is_registered( 'wpzoom-recipe-card/block-recipe-card' ) ) {
			return;
		}

		$attributes = array(
			'id'                   => array(
				'type'    => 'string',
				'default' => 'wpzoom-recipe-card',
			),
			'style'                => array(
				'type'    => 'string',
				'default' => WPZOOM_Settings::get( 'wpzoom_rcb_settings_template' ),
			),
			'image'                => array(
				'type' => 'object',
			),
			'hasImage'             => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'video'                => array(
				'type' => 'object',
			),
			'hasVideo'             => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'videoTitle'           => array(
				'type'     => 'string',
				'selector' => '.video-title',
				'default'  => WPZOOM_Settings::get( 'wpzoom_rcb_settings_video_title' ),
			),
			'hasInstance'          => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'initDetails' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			// Links the card to its recipe post (set by the editor on new cards).
			'recipeKey'            => array(
				'type'    => 'string',
				'default' => '',
			),
			'recipeTitle'          => array(
				'type'     => 'string',
				'selector' => '.recipe-card-title',
			),
			'summary'              => array(
				'type'     => 'string',
				'selector' => '.recipe-card-summary',
				'default'  => '',
			),
			'jsonSummary'          => array(
				'type' => 'string',
			),
			'course'               => array(
				'type'  => 'array',
				'items' => array(
					'type' => 'string',
				),
			),
			'cuisine'              => array(
				'type'  => 'array',
				'items' => array(
					'type' => 'string',
				),
			),
			'difficulty'           => array(
				'type'  => 'array',
				'items' => array(
					'type' => 'string',
				),
			),
			'keywords'             => array(
				'type'  => 'array',
				'items' => array(
					'type' => 'string',
				),
			),
			'settings'             => array(
				'type'    => 'array',
				'default' => array(
					array(
						'icon_details_color' => '#6d767f',
						'hide_header_image'  => false,
						'print_btn'          => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_print' ) === '1',
						'pin_btn'            => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_pin' ) === '1',
						'custom_author_name' => WPZOOM_Settings::get( 'wpzoom_rcb_settings_author_custom_name' ),
						'displayCourse'      => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_course' ) === '1',
						'displayCuisine'     => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_cuisine' ) === '1',
						'displayDifficulty'  => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_difficulty' ) === '1',
						'displayAuthor'      => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_author' ) === '1',
						'displayServings'    => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_servings' ) === '1',
						'displayPrepTime'    => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_preptime' ) === '1',
						'displayCookingTime' => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_cookingtime' ) === '1',
						'displayTotalTime'   => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_totaltime' ) === '1',
						'displayCalories'    => WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_calories' ) === '1',
						'headerAlign'        => WPZOOM_Settings::get( 'wpzoom_rcb_settings_heading_content_align' ),
						'ingredientsLayout'  => '1-column',
						'blockInit'          => false
					),
				),
				'items'   => array(
					'type' => 'object',
				),
			),
			'details'              => array(
				'type'    => 'array',
				'default' => self::get_details_default(),
				'items'   => array(
					'type' => 'object',
				),
			),
			'toInsert'             => array(
				'type' => 'integer',
			),
			'showModal'            => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'icons'                => array(
				'type' => 'object',
			),
			'activeIconSet'        => array(
				'type'    => 'string',
				'default' => 'foodicons',
			),
			'searchIcon'           => array(
				'type'    => 'string',
				'default' => '',
			),
			'ingredientsTitle'     => array(
				'type'     => 'string',
				'selector' => '.ingredients-title',
				'default'  => WPZOOM_Settings::get( 'wpzoom_rcb_settings_ingredients_title' ),
			),
			'jsonIngredientsTitle' => array(
				'type' => 'string',
			),
			'ingredients'          => array(
				'type'    => 'array',
				'default' => self::get_ingredients_default(),
				'items'   => array(
					'type' => 'object',
				),
			),
			'directionsTitle'      => array(
				'type'     => 'string',
				'selector' => '.directions-title',
				'default'  => WPZOOM_Settings::get( 'wpzoom_rcb_settings_steps_title' ),
			),
			'jsonDirectionsTitle'  => array(
				'type' => 'string',
			),
			'steps'                => array(
				'type'    => 'array',
				'default' => self::get_steps_default(),
				'items'   => array(
					'type' => 'object',
				),
			),
			'notesTitle'           => array(
				'type'     => 'string',
				'selector' => '.notes-title',
				'default'  => WPZOOM_Settings::get( 'wpzoom_rcb_settings_notes_title' ),
			),
			'notes'                => array(
				'type'     => 'string',
				'selector' => '.recipe-card-notes-list',
				'default'  => '',
			),
			'blockAlignment'       => array(
				'type'    => 'string',
				'default' => is_rtl() ? 'right' : 'left',
			),
			'messageToAI' => array(
				'type'    => 'object',
			),
		);

		// Hook server side rendering into render callback
		register_block_type(
			'wpzoom-recipe-card/block-recipe-card',
			array(
				'attributes'      => $attributes,
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Renders the block.
	 *
	 * @param array  $attributes The attributes of the block.
	 * @param string $content    The HTML content of the block.
	 *
	 * @return string The block preceded by its JSON-LD script.
	 */
	public function render( $attributes, $content ) {
		if ( ! is_array( $attributes ) ) {
			return $content;
		}

		if ( is_singular() ) {
			add_filter( 'the_content', array( $this, 'filter_the_content' ) );
		}

		$attributes = self::$helpers->omit( $attributes, array( 'toInsert', 'activeIconSet', 'showModal', 'searchIcon', 'icons' ) );
		// Import variables into the current symbol table from an array
		extract( $attributes );

		$class = 'wp-block-wpzoom-recipe-card-block-recipe-card';

		// Per-post counters: element IDs, and which card of the post's content this is.
		$host_id = (int) get_the_ID();
		self::$element_counts[ $host_id ] = ( isset( self::$element_counts[ $host_id ] ) ? self::$element_counts[ $host_id ] : 0 ) + 1;
		self::$current_card_index          = null;
		if ( empty( self::$render_context ) ) {
			$position = isset( self::$native_positions[ $host_id ] ) ? self::$native_positions[ $host_id ] : 0;
			self::$native_positions[ $host_id ] = $position + 1;

			$post_cards = WPZOOM_Helpers::get_post_recipe_cards( $host_id );
			$card_key   = isset( $attributes['recipeKey'] ) && is_scalar( $attributes['recipeKey'] ) ? (string) $attributes['recipeKey'] : '';
			if ( isset( $post_cards[ $position ] ) && $post_cards[ $position ]['key'] === $card_key ) {
				self::$current_card_index = $position;
			}
		}

		// Recipe post variables
		self::$recipe              = get_post();
		$recipe_ID                 = get_the_ID( self::$recipe );

		$atts = array();
		if( has_block( 'wpzoom-recipe-card/recipe-block-from-posts' ) ) {
			global $post;
			$gutenberg_matches = array();
			$gutenberg_patern = '/<!--\s+wp:(wpzoom\-recipe\-card\/recipe\-block\-from\-posts)(\s+(\{.*?\}))?\s+(\/)?-->/';
			preg_match_all( $gutenberg_patern, $post->post_content, $matches );
			if ( isset( $matches[3] ) ) {
				foreach ( $matches[3] as $block_attributes_json ) {
					if ( ! empty( $block_attributes_json ) ) {
						$atts = json_decode( $block_attributes_json, true );
					}
				}
			}
			if( isset( $atts['postId'] ) ) {
				$parentRecipe_ID = get_post_meta( $atts['postId'], '_wpzoom_rcb_parent_post_id', true );
				if( !empty( $parentRecipe_ID ) ) {
					$recipe_ID = $parentRecipe_ID;
				}
				else {
					$recipe_ID = $atts['postId'];
				}
			}
		}

		if( ! has_block( 'wpzoom-recipe-card/recipe-block-from-posts' ) ) {
			if( is_object( self::$recipe ) && isset( self::$recipe->ID ) ) {
				self::$recipe->ID = $recipe_ID;
			}
			else {
				self::$recipe = (object) array( 'ID' => $recipe_ID ); 
			}
		}
		if( is_object( self::$recipe ) && isset( self::$recipe->post_author ) ) {
			$recipe_post_author = get_the_author_meta( 'display_name', self::$recipe->post_author );
		}
		else {
			$recipe_post_author = get_the_author_meta( 'display_name', 1 );
		}

		$recipe_title              = get_the_title( self::$recipe );
		$recipe_thumbnail_url      = get_the_post_thumbnail_url( self::$recipe );
		$recipe_thumbnail_id       = get_post_thumbnail_id( self::$recipe );
		$recipe_permalink          = get_the_permalink( self::$recipe );
		$recipe_author_name        = $recipe_post_author;
		$attachment_id             = isset( $image['id'] ) ? $image['id'] : $recipe_thumbnail_id;
		$tasty_pins_pinterest_text = get_post_meta( $attachment_id, 'tp_pinterest_text', true );

		// Variables from attributes
		// add default value if not exists
		$recipeTitle = isset( $recipeTitle ) ? wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $recipeTitle ) ) : '';
		$summary     = isset( $summary ) ? wp_kses_post( $summary ) : '';
		$className   = isset( $className ) ? esc_attr( $className ) : '';
		$hasImage    = isset( $hasImage ) ? $hasImage : false;
		$course      = isset( $course ) ? $course : array();
		$cuisine     = isset( $cuisine ) ? $cuisine : array();
		$difficulty  = isset( $difficulty ) ? $difficulty : array();
		$keywords    = isset( $keywords ) ? $keywords : array();
		$details     = isset( $details ) ? $details : array();
		$ingredients = isset( $ingredients ) ? $ingredients : array();
		$steps       = isset( $steps ) ? $steps : array();

		// Store variables
		// Unique per card (3.7.0); an embedded recipe keeps its stored ID.
		self::$recipeBlockID = esc_attr( empty( self::$render_context ) ? self::get_card_dom_id( get_the_ID(), $attributes, self::$current_card_index ) : $id );
		self::$attributes    = $attributes;
		self::$style         = self::$helpers->get_block_style( $className );
		self::$settings      = self::$helpers->parse_block_settings( $attributes );

		self::$attributes['ingredientsTitle'] = isset( $ingredientsTitle ) ? wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $ingredientsTitle ) ) : WPZOOM_Settings::get( 'wpzoom_rcb_settings_ingredients_title' );
		self::$attributes['directionsTitle']  = isset( $directionsTitle ) ? wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $directionsTitle ) ) : WPZOOM_Settings::get( 'wpzoom_rcb_settings_steps_title' );
		self::$attributes['videoTitle']       = isset( $videoTitle ) ? wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $videoTitle ) ) : WPZOOM_Settings::get( 'wpzoom_rcb_settings_video_title' );

		$class .= strpos( $className, 'is-style' ) === false ? ' is-style-' . esc_attr( self::$style ) : '';
		$class .= ' header-content-align-' . esc_attr( self::$settings['headerAlign'] );
		$class .= ' block-alignment-' . esc_attr( self::$attributes['blockAlignment'] );
		$class .= $hasImage && isset( $image['url'] ) ? '' : ' recipe-card-noimage';
		$class .= self::$settings['hide_header_image'] ? ' recipe-card-noimage' : '';
		$class .= '0' == WPZOOM_Settings::get( 'wpzoom_rcb_settings_print_show_image' ) ? ' recipe-card-noimage-print' : '';

		$pin_description = esc_html( $recipeTitle );
		if ( 'recipe_summary' === WPZOOM_Settings::get( 'wpzoom_rcb_settings_pin_description' ) ) {
			$pin_description = esc_html( $summary );
		}

		// compatibility with Tasty Pins plugin
		if ( ! empty( $tasty_pins_pinterest_text ) ) {
			$pin_description = esc_html( $tasty_pins_pinterest_text );
		}

		$custom_author_name = $recipe_author_name;
		if ( ! empty( self::$settings['custom_author_name'] ) ) {
			$custom_author_name = esc_html( self::$settings['custom_author_name'] );
		}

		$RecipeCardClassName = implode( ' ', array( $class, $className ) );

		$styles = '';

		if ( '' != self::$settings['primary_color'] ) {
			// The Accent Color fills Clean's Print button; Modern keeps its own (as in PRO).
			if ( 'simple' === self::$style ) {
				$styles = array(
					'background-color' => sanitize_hex_color( self::$settings['primary_color'] ),
				);
			}
		}
		$printStyles = self::$helpers->render_styles_attributes( $styles );

		$recipe_card_image = '';
		// The bare image tag and what the Pin button shares, for the Base and Onyx header.
		$header_image_tag = '';
		$pin_media        = array();

		if ( $hasImage && isset( $image['url'] ) ) {
			$img_id     = isset( $image['id'] ) ? esc_attr( $image['id'] ) : '';
			$src        = esc_url( WPZOOM_Helpers::deserialize_block_attributes( $image['url'] ) );
			$alt        = ( $recipeTitle ? esc_html( wp_strip_all_tags( $recipeTitle ) ) : esc_html( wp_strip_all_tags( $recipe_title ) ) );
			$sizes      = isset( $image['sizes'] ) ? $image['sizes'] : array();
			$size       = self::get_recipe_image_size( $sizes, $src );
			$img_class  = '0' == WPZOOM_Settings::get( 'wpzoom_rcb_settings_print_show_image' ) ? 'no-print' : '';
			$img_class .= ' wpzoom-recipe-card-image';

			// Check if attachment image is from imported content
			// in this case we don't have attachment in our upload directory
			$upl_dir = wp_upload_dir();
			$findpos = strpos( $src, $upl_dir['baseurl'] );

			if ( $findpos === false ) {
				$attachment = sprintf(
					'<img src="%s" alt="%s" class="%s"/>',
					$src,
					$alt,
					esc_attr( trim( $img_class ) )
				);
			} else {
				$attachment = wp_get_attachment_image(
					$img_id,
					$size,
					false,
					array(
						'alt'   => $alt,
						'id'    => $img_id,
						'class' => trim( $img_class ),
					)
				);
			}

			$header_image_tag = $attachment;
			$pin_media        = $image;

			$recipe_card_image = '<div class="recipe-card-image">
				<figure>
					' . $attachment . '
					<figcaption>
						' .
							( self::$settings['pin_btn'] ? self::get_pinterest_button( $image, $recipe_permalink, $pin_description ) : '' ) .
							( self::$settings['print_btn'] ? self::get_print_button(
								$id,
								array(
									'title' => esc_html__( 'Print directions...', 'recipe-card-blocks-by-wpzoom' ),
									'style' => $printStyles,
								)
							) : '' )
						. '
		            </figcaption>
				</figure>
			</div>';
		} elseif ( ! $hasImage && ! empty( $recipe_thumbnail_url ) ) {
			$img_id     = $recipe_thumbnail_id;
			$src        = $recipe_thumbnail_url;
			$alt        = ( $recipeTitle ? esc_html( wp_strip_all_tags( $recipeTitle ) ) : esc_html( wp_strip_all_tags( $recipe_title ) ) );
			$sizes      = isset( $image['sizes'] ) ? $image['sizes'] : array();
			$size       = self::get_recipe_image_size( $sizes, $src );
			$img_class  = '0' == WPZOOM_Settings::get( 'wpzoom_rcb_settings_print_show_image' ) ? 'no-print' : '';
			$img_class .= ' wpzoom-recipe-card-image';

			// Check if attachment image is from imported content
			// in this case we don't have attachment in our upload directory
			$upl_dir = wp_upload_dir();
			$findpos = strpos( $src, $upl_dir['baseurl'] );

			if ( $findpos === false ) {
				$attachment = sprintf(
					'<img src="%s" alt="%s" class="%s"/>',
					$src,
					$alt,
					esc_attr( trim( $img_class ) )
				);
			} else {
				$attachment = wp_get_attachment_image(
					$img_id,
					$size,
					false,
					array(
						'alt'   => $alt,
						'id'    => $img_id,
						'class' => trim( $img_class ),
					)
				);
			}

			$header_image_tag = sprintf( '<img id="%s" src="%s" alt="%s" class="%s"/>', $img_id, $src, $alt, esc_attr( trim( $img_class ) ) );
			$pin_media        = array( 'url' => $recipe_thumbnail_url );

			$recipe_card_image = '<div class="recipe-card-image">
				<figure>
					' . $header_image_tag . '
					<figcaption>
						' .
							( self::$settings['pin_btn'] ? self::get_pinterest_button( array( 'url' => $recipe_thumbnail_url ), $recipe_permalink, $pin_description ) : '' ) .
							( self::$settings['print_btn'] ? self::get_print_button(
								$id,
								array(
									'title' => esc_html__( 'Print directions...', 'recipe-card-blocks-by-wpzoom' ),
									'style' => $printStyles,
								)
							) : '' )
						. '
		            </figcaption>
				</figure>
			</div>';
		}
	
		$heading_print_button = '';

		if( ( ! $hasImage && self::$settings['print_btn'] ) || ( self::$settings['hide_header_image'] && self::$settings['print_btn'] ) ) {
			$heading_print_button = self::get_print_button( $id,
				array(
					'title' => esc_html__( 'Print Recipe', 'recipe-card-blocks-by-wpzoom' ),
				)
			);
		}

		// Get the recipe title tag
		$recipe_title_tag = WPZOOM_Settings::get( 'wpzoom_rcb_settings_recipe_title_tag' );
		$recipe_title_tag = ! empty( $recipe_title_tag ) ? $recipe_title_tag : 'h2';

		self::$recipe_ID_rating = self::resolve_recipe_id_for_rating();

		// Remember which card the stars and buttons around the post content follow.
		$host_id           = (int) get_the_ID();
		$is_primary_native = empty( self::$render_context ) && self::is_primary_card( $host_id, $attributes, self::$current_card_index );
		if ( ! isset( self::$content_card[ $host_id ] ) || ( $is_primary_native && ! self::$content_card[ $host_id ]['primary'] ) ) {
			self::$content_card[ $host_id ] = array(
				'primary'    => $is_primary_native,
				'rating_id'  => self::$recipe_ID_rating,
				'element_id' => self::$recipeBlockID,
			);
		}

		$recipe_card_rating = '';

		if ( function_exists( 'wpzoom_rcb_rating_stars' ) ) {
			$rating_stars = wpzoom_rcb_rating_stars( self::$recipe_ID_rating );

			if ( ! empty( $rating_stars ) ) {
				$recipe_card_rating = '<div class="recipe-card-rating-wrap">' . $rating_stars . '</div>';
			}
		}

		$summary_text = '';
		if ( ! empty( $summary ) ) {
			$summary_class  = 'recipe-card-summary';
			$summary_class .= '0' == WPZOOM_Settings::get( 'wpzoom_rcb_settings_print_show_summary_text' ) ? ' no-print' : '';
			$summary_text   = sprintf(
				'<p class="%s">%s</p>',
				esc_attr( $summary_class ),
				wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $summary ) )
			);
		}

		$title_html = sprintf(
			'<%1$s class="recipe-card-title">%2$s</%1$s>',
			$recipe_title_tag,
			( $recipeTitle ? $recipeTitle : esc_html( $recipe_title ) )
		);

		$author_html = self::$settings['displayAuthor'] ? '<span class="recipe-card-author">' . esc_html__( 'Recipe by', 'recipe-card-blocks-by-wpzoom' ) . ' ' . esc_html( $custom_author_name ) . '</span>' : '';

		// Author and rating share one row under the title (4.0.0).
		$sub_title = $author_html . $recipe_card_rating;
		if ( '' !== $sub_title ) {
			$sub_title = '<div class="recipe-sub-title">' . $sub_title . '</div>';
		}

		$terms_html =
			( self::$settings['displayCourse'] ? self::get_recipe_terms( 'wpzoom_rcb_courses' ) : '' ) .
			( self::$settings['displayCuisine'] ? self::get_recipe_terms( 'wpzoom_rcb_cuisines' ) : '' ) .
			( self::$settings['displayDifficulty'] ? self::get_recipe_terms( 'wpzoom_rcb_difficulties' ) : '' );
		if ( '' !== $terms_html ) {
			$terms_html = '<div class="recipe-card-details-top">' . $terms_html . '</div>';
		}

		// Modern shows the summary right under the title; the other styles place it further down.
		$heading_summary = '';
		if ( 'default' === self::$style ) {
			$heading_summary = $summary_text;
			$summary_text    = '';
		}

		$recipe_card_heading = '<div class="recipe-card-heading">'
			. $heading_print_button
			. $title_html
			. $sub_title
			. $heading_summary
			. $terms_html
			. '</div>';

		$details_content     = self::get_details_content( $details );
		$ingredients_content = self::get_ingredients_content( $ingredients );
		$steps_content       = self::get_steps_content( $steps );
		$recipe_card_video   = self::get_video_content();

		$esc_html_notes = isset( $notes ) ? esc_html( $notes ) : '';
		$notes          = wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $notes ) );
		$notes          = str_replace( '<li></li>', '', $notes ); // remove empty list item
		$notes_content  = ! empty( $esc_html_notes ) ?
			sprintf(
				'<div class="recipe-card-notes">
					<h3 class="notes-title">%s</h3>
					<ul class="recipe-card-notes-list">%s</ul>
				</div>',
				wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( @$notesTitle ) ),
				wp_kses_post( @$notes )
			) : '';

		$footer_copyright = '';

		if ( '1' !== WPZOOM_Settings::get( 'wpzoom_rcb_settings_footer_copyright' ) ) {
			$footer_copyright = '<div class="footer-copyright">
		        	<p><a href="https://recipecard.io/" target="_blank" rel="nofollow noopener noreferrer">WordPress Recipe Plugin</a>
                        ' . esc_html__( 'by WPZOOM', 'recipe-card-blocks-by-wpzoom' ) . '
		        	</p>
		        </div>';
		}

		$cook_mode = self::get_cook_mode_toggle();

		if ( 'simple' === self::$style ) {
			// Clean: the photo (with Pin and Print under it) beside the heading and the summary,
			// then the details across the whole header.
			$header_image = '';

			if ( '' !== $header_image_tag ) {
				$header_buttons =
					( self::$settings['pin_btn'] ? self::get_pinterest_button( $pin_media, $recipe_permalink, $pin_description ) : '' ) .
					( self::$settings['print_btn'] ? self::get_print_button(
						$id,
						array(
							'title' => esc_html__( 'Print directions...', 'recipe-card-blocks-by-wpzoom' ),
							'style' => $printStyles,
						)
					) : '' );

				$header_image = '<div class="recipe-card-image"><figure>' . $header_image_tag . '</figure>'
					. ( '' !== $header_buttons ? '<div class="recipe-card-buttons">' . $header_buttons . '</div>' : '' )
					. '</div>';
			}

			$recipe_card_image   = '<div class="recipe-card-header-wrap">' . $header_image;
			$recipe_card_heading = '<div class="recipe-card-along-image">' . $recipe_card_heading . $summary_text . '</div>';
			$details_content     = $details_content . '</div><!-- /.recipe-card-header-wrap -->';
			$summary_text        = '';
		}

		// One Recipe object per post: second and later cards output none.
		$json_ld              = self::is_secondary_native_card() ? array() : self::get_json_ld( $attributes );
		$structured_data_json = '';

		if ( ! empty( $json_ld ) ) {
			$structured_data_json = '<script type="application/ld+json">' . wp_json_encode( $json_ld, JSON_UNESCAPED_UNICODE ) . '</script>';
		}

		if ( self::is_base_family_style() ) {
			// Base and Onyx have their own header; the rest of the card is shared.
			$image_is_shown = $hasImage && isset( $image['url'] ) && ! self::$settings['hide_header_image'];

			$recipe_card_image   = '';
			$recipe_card_heading = self::get_base_header(
				array(
					'image_tag' => $header_image_tag,
					'title'     => $title_html,
					'author'    => $author_html,
					'rating'    => $recipe_card_rating,
					'summary'   => $summary_text,
					'buttons'   =>
						( self::$settings['pin_btn'] ? self::get_pinterest_button( $pin_media, $recipe_permalink, $pin_description ) : '' ) .
						( self::$settings['print_btn'] ? self::get_print_button( $id, array( 'title' => esc_html__( 'Print directions...', 'recipe-card-blocks-by-wpzoom' ) ) ) : '' ),
					'details'   => $details_content,
					// Under the photo when there is one, otherwise below the details.
					'cook_mode' => $image_is_shown ? $cook_mode : '',
				)
			);
			$details_content     = '';
			$summary_text        = '';
			$cook_mode           = $image_is_shown ? '' : $cook_mode;
		}

		$block_content = sprintf(
			'<div class="%1$s" id="%2$s">%3$s%4$s</div>',
			esc_attr( trim( $RecipeCardClassName ) ),
			self::$recipeBlockID,
			self::get_card_color_css( self::$recipeBlockID ),
			$recipe_card_image .
			$recipe_card_heading .
			$details_content .
			$summary_text .
			$cook_mode .
			( ! empty( self::$settings['yamidoo_btn'] ) ? self::get_yamidoo_ask_button() : '' ) .
			$ingredients_content .
			$steps_content .
			$recipe_card_video .
			$notes_content .
			$footer_copyright .
			$structured_data_json
		);

		return $block_content;
	}

	/**
	 * The card's own colors, the Accent Color and the Global Colors settings as CSS for one card
	 * (4.0.0).
	 *
	 * Inline style attributes already cover Modern's and Clean's icons, Clean's Print button and
	 * the checkbox borders; this covers the rest: the ticked checkbox, the notes icon, the
	 * per-card panel, border and Onyx colors, links and the title and text colors.
	 *
	 * @since 4.0.0
	 * @param string $card_id The card element's id.
	 * @return string A <style> element, or ''.
	 */
	protected static function get_card_color_css( $card_id ) {
		$card     = '#' . sanitize_html_class( $card_id );
		$rules    = array();
		$settings = self::$settings;

		// Resolved in parse_block_settings(): the card's color, the Accent Color setting or ''.
		// Amber's own orange comes back from there too and needs no rule.
		$accent = (string) $settings['primary_color'];
		if ( 'newdesign' === self::$style && '#e99e3c' === strtolower( $accent ) ) {
			$accent = '';
		}

		if ( $accent && in_array( self::$style, array( 'default', 'newdesign', 'simple', 'base' ), true ) ) {
			$rules[] = "{$card} .ingredients-list { --rcb-ticked-color: {$accent}; }";

			if ( 'newdesign' !== self::$style ) {
				$rules[] = "{$card} .recipe-card-notes .recipe-card-notes-list > li::before { border-color: {$accent}; color: {$accent}; }";
			}
		}

		// Per-card colors from the Colors panel (same keys as PRO).
		if ( 'default' === self::$style ) {
			$highlight = WPZOOM_Helpers::get_card_color( $settings, 'default_highlight_color', '#fbf9e7' );
			if ( $highlight ) {
				$rules[] = "{$card} .recipe-card-ingredients, {$card} .recipe-card-notes .recipe-card-notes-list > li { background-color: {$highlight}; }";
			}
		} elseif ( 'simple' === self::$style ) {
			$background = WPZOOM_Helpers::get_card_color( $settings, 'simple_background_color', '#fff3e0' );
			if ( $background ) {
				$rules[] = "{$card} .recipe-card-header-wrap, {$card} .recipe-card-notes .recipe-card-notes-list > li { background-color: {$background}; }";
			}
		} elseif ( 'base' === self::$style ) {
			if ( $accent ) {
				$rules[] = "{$card} .recipe-card-buttons .btn-pinit-link, {$card} .recipe-card-buttons .btn-print-link { border-color: {$accent}; color: {$accent}; }";
				$rules[] = "{$card} .recipe-card-buttons .btn-pinit-link:hover, {$card} .recipe-card-buttons .btn-print-link:hover { background-color: {$accent}; border-color: {$accent}; color: #fff; }";
				$rules[] = "{$card} .recipe-card-details .detail-item-icon { color: {$accent}; }";
			}

			$background = WPZOOM_Helpers::get_card_color( $settings, 'base_background_color', '#f5f7fa' );
			if ( $background ) {
				$rules[] = "{$card} .recipe-card-details-wrap, {$card} .recipe-card-notes .recipe-card-notes-list > li { background-color: {$background}; }";
			}

			$border = WPZOOM_Helpers::get_card_color( $settings, 'base_border_color', '#d9e1eb' );
			if ( $border ) {
				$rules[] = "{$card}, {$card} .recipe-card-heading .recipe-sub-title, {$card} .recipe-card-details-top, {$card} .recipe-card-notes { border-color: {$border}; }";
			}
		} elseif ( 'onyx' === self::$style ) {
			$vars = array();
			foreach ( array( 'ink' => '#111111', 'panel' => '#f2f2f2', 'line' => '#e2e2e2' ) as $key => $default ) {
				$color = WPZOOM_Helpers::get_card_color( $settings, "onyx_{$key}_color", $default );
				if ( $color ) {
					$vars[] = "--rcb-onyx-{$key}: {$color};";
				}
			}
			if ( $vars ) {
				$rules[] = "{$card} { " . implode( ' ', $vars ) . ' }';
			}
		}

		$title = WPZOOM_Helpers::get_global_color( 'wpzoom_rcb_settings_global_recipe_title_color', '#041728' );
		if ( $title && 'onyx' !== self::$style ) {
			$rules[] = "{$card} .recipe-card-title { color: {$title} !important; }";
		}

		$text = WPZOOM_Helpers::get_global_color( 'wpzoom_rcb_settings_global_recipe_card_text_color', '#041728' );
		if ( $text ) {
			// Onyx's summary sits on its dark header and keeps its own light color.
			$summary = 'onyx' === self::$style ? '' : ", {$card} .recipe-card-summary";
			$rules[] = "{$card}{$summary}, {$card} .ingredients-list > li, {$card} .directions-list > li, {$card} .recipe-card-notes-list > li { color: {$text}; }";
		}

		$links = WPZOOM_Helpers::get_global_color( 'wpzoom_rcb_settings_global_links_color', '#0073aa' );
		if ( $links ) {
			$rules[] = "{$card} .recipe-card-summary a, {$card} .recipe-card-ingredients a, {$card} .recipe-card-directions a, {$card} .recipe-card-notes a { color: {$links}; }";
		}

		if ( empty( $rules ) ) {
			return '';
		}

		return '<style>' . implode( ' ', $rules ) . '</style>';
	}

	/**
	 * Whether the card being rendered uses the Base header (Base and Onyx share it).
	 *
	 * @since 4.0.0
	 * @return bool
	 */
	public static function is_base_family_style() {
		return in_array( self::$style, array( 'base', 'onyx' ), true );
	}

	/**
	 * Header of the Base and Onyx styles.
	 *
	 * The photo (with Cook Mode under it) sits beside the title, author, rating, summary and
	 * the Pin and Print buttons. Below them one panel holds the course, cuisine and difficulty
	 * and the recipe details.
	 *
	 * @since 4.0.0
	 * @param array $parts Ready HTML for each part: image_tag, title, author, rating, summary,
	 *                     buttons, details, cook_mode.
	 * @return string
	 */
	protected static function get_base_header( $parts ) {
		$image_column = '';

		if ( ! empty( $parts['image_tag'] ) ) {
			$image_column = '<div class="recipe-card-image-column">'
				. '<div class="recipe-card-image"><figure>' . $parts['image_tag'] . '</figure></div>'
				. $parts['cook_mode']
				. '</div>';
		}

		$sub_title = $parts['author'] . $parts['rating'];
		if ( '' !== $sub_title ) {
			$sub_title = '<div class="recipe-sub-title">' . $sub_title . '</div>';
		}

		$buttons = trim( $parts['buttons'] );
		if ( '' !== $buttons ) {
			$buttons = '<div class="recipe-card-buttons no-print">' . $buttons . '</div>';
		}

		$terms =
			( self::$settings['displayCourse'] ? self::get_recipe_term_box( 'course', __( 'Course', 'recipe-card-blocks-by-wpzoom' ) ) : '' ) .
			( self::$settings['displayCuisine'] ? self::get_recipe_term_box( 'cuisine', __( 'Cuisine', 'recipe-card-blocks-by-wpzoom' ) ) : '' ) .
			( self::$settings['displayDifficulty'] ? self::get_recipe_term_box( 'difficulty', __( 'Difficulty', 'recipe-card-blocks-by-wpzoom' ) ) : '' );

		if ( '' !== $terms ) {
			$terms = '<div class="recipe-card-details-top">' . $terms . '</div>';
		}

		$details_wrap = '';
		if ( '' !== $terms . $parts['details'] ) {
			$details_wrap = '<div class="recipe-card-details-wrap">' . $terms . $parts['details'] . '</div>';
		}

		return '<div class="recipe-card-header-wrap">'
			. $image_column
			. '<div class="recipe-card-along-image">'
			. '<div class="recipe-card-heading">' . $parts['title'] . $sub_title . '</div>'
			. $parts['summary']
			. $buttons
			. '</div>'
			. '</div><!-- /.recipe-card-header-wrap -->'
			. $details_wrap;
	}

	/**
	 * One of course, cuisine or difficulty as a label over its value (Base and Onyx).
	 *
	 * @since 4.0.0
	 * @param string $attribute 'course', 'cuisine' or 'difficulty'.
	 * @param string $label     Translated label.
	 * @return string Empty when the recipe has no such terms.
	 */
	protected static function get_recipe_term_box( $attribute, $label ) {
		$terms = isset( self::$attributes[ $attribute ] ) && is_array( self::$attributes[ $attribute ] ) ? array_filter( array_filter( self::$attributes[ $attribute ], 'is_scalar' ) ) : array();

		if ( empty( $terms ) ) {
			return '';
		}

		return sprintf(
			'<span class="recipe-card-%1$s recipe-card-term"><span class="recipe-card-term-label">%2$s</span><span class="recipe-card-term-value">%3$s</span></span>',
			esc_attr( $attribute ),
			esc_html( $label ),
			esc_html( implode( ', ', $terms ) )
		);
	}

	/**
	 * Returns the JSON-LD for a recipe-card block.
	 *
	 * @return array The JSON-LD representation of the recipe-card block.
	 */
	protected static function get_json_ld() {
		$attributes = self::$attributes;
		$tag_list   = wp_get_post_terms( self::$recipe->ID, 'post_tag', array( 'fields' => 'names' ) );
		$cat_list   = wp_get_post_terms( self::$recipe->ID, 'category', array( 'fields' => 'names' ) );

		$rating_average = 0;
		$rating_count   = 0;
		$review_count   = 0;
		$reviews        = array();

		if ( class_exists( 'WPZOOM_Rating_Stars' ) && WPZOOM_Settings::get_rating_star_acces() ) {
			$recipe_ID_rating = self::$recipe_ID_rating ? self::$recipe_ID_rating : get_the_ID();

			$rating_average = WPZOOM_Rating_Stars::get_rating_average( $recipe_ID_rating );
			$rating_count   = WPZOOM_Rating_Stars::get_total_votes( $recipe_ID_rating );
			$review_count   = WPZOOM_Rating_Stars::get_review_count( $recipe_ID_rating );

			$reviews_ID = get_the_ID();

			if ( empty( $reviews_ID ) ) {
				$reviews_ID = $recipe_ID_rating;
			}

			$reviews = get_comments(
				array(
					'post_id' => $reviews_ID,
					'status'  => 'approve',
					'type'    => 'comment',
				)
			);
		}

		$json_ld = array(
			'@context'           => 'https://schema.org',
			'@type'              => 'Recipe',
			'name'               => isset( $attributes['recipeTitle'] ) ? strip_tags( $attributes['recipeTitle'] ) : strip_tags( self::$recipe->post_title ),
			'image'              => '',
			'description'        => isset( $attributes['summary'] ) ? $attributes['summary'] : self::$recipe->post_excerpt,
			'keywords'           => $tag_list,
			'author'             => array(
				'@type' => 'Person',
				'name'  => get_the_author(),
			),
			'datePublished'      => get_the_time( 'c' ),
			'prepTime'           => '',
			'cookTime'           => '',
			'totalTime'          => '',
			'recipeCategory'     => $cat_list,
			'recipeCuisine'      => array(),
			'recipeYield'        => '',
			'nutrition'          => array(
				'@type' => 'NutritionInformation',
			),
			'recipeIngredient'   => array(),
			'recipeInstructions' => array(),
			'aggregateRating'    => array(
				'@type'       => 'AggregateRating',
				'ratingValue' => $rating_average,
				'ratingCount' => $rating_count,
				'reviewCount' => $review_count,
			),
			'video'              => array(
				'@type'        => 'VideoObject',
				'name'         => isset( $attributes['recipeTitle'] ) ? strip_tags( $attributes['recipeTitle'] ) : strip_tags( self::$recipe->post_title ),
				'description'  => isset( $attributes['summary'] ) ? $attributes['summary'] : self::$recipe->post_excerpt,
				'thumbnailUrl' => '',
				'contentUrl'   => '',
				'embedUrl'     => '',
				'uploadDate'   => get_the_time( 'c' ), // by default is post plublish date
				'duration'     => '',
			),
		);

		if ( ! empty( $attributes['recipeTitle'] ) ) {
			$json_ld['name'] = strip_tags( $attributes['recipeTitle'] );
		}

		if ( ! empty( $attributes['summary'] ) ) {
			$json_ld['description'] = esc_html( $attributes['summary'] );
		}

		if ( ! empty( $attributes['image'] ) && isset( $attributes['hasImage'] ) && $attributes['hasImage'] ) {
			$image_id         = isset( $attributes['image']['id'] ) ? $attributes['image']['id'] : 0;
			$image_sizes      = isset( $attributes['image']['sizes'] ) ? $attributes['image']['sizes'] : array();
			$image_sizes_url  = array(
				self::get_image_size_url( $image_id, 'full', $image_sizes ),
				self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-1_1', $image_sizes ),
				self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-4_3', $image_sizes ),
				self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-16_9', $image_sizes ),
			);
			$json_ld['image'] = array_values( array_unique( $image_sizes_url ) );
		}

		if ( isset( $attributes['video'] ) && ! empty( $attributes['video'] ) && isset( $attributes['hasVideo'] ) && $attributes['hasVideo'] ) {
			$video      = $attributes['video'];
			$video_id   = isset( $video['id'] ) ? $video['id'] : 0;
			$video_type = isset( $video['type'] ) ? $video['type'] : '';

			if ( 'self-hosted' === $video_type ) {
				$video_attachment = get_post( $video_id );

				if ( $video_attachment ) {
					$video_data = wp_get_attachment_metadata( $video_id );
					$video_url  = wp_get_attachment_url( $video_id );

					$image_id      = get_post_thumbnail_id( $video_id );
					$thumb         = wp_get_attachment_image_src( $image_id, 'full' );
					$thumbnail_url = $thumb && isset( $thumb[0] ) ? esc_url( $thumb[0] ) : '';

					if( isset( $video_attachment->post_content ) && !empty( $video_attachment->post_content ) ) {
						$video_description = $video_attachment->post_content;
					}
					elseif( isset( $video_attachment->post_excerpt ) && !empty( $video_attachment->post_excerpt ) ) {
						$video_description = $video_attachment->post_excerpt;
					}
					else {
						$video_description = self::$recipe->post_title;
					}

					$json_ld['video'] = array_merge(
						$json_ld['video'],
						array(
							'name'         => $video_attachment->post_title,
							'description'  => $video_description,
							'thumbnailUrl' => $thumbnail_url,
							'contentUrl'   => $video_url,
							'uploadDate'   => date( 'c', strtotime( $video_attachment->post_date ) ),
						)
					);

					if ( $video_data !== false ) {
						$json_ld['video']['duration'] = 'PT' . $video_data['length'] . 'S';
					}
				}
			}

			if ( isset( $video['title'] ) && ! empty( $video['title'] ) ) {
				$json_ld['video']['name'] = esc_html( $video['title'] );
			}
			if( empty( $json_ld['video']['description'] ) ) {
				$json_ld['video']['description'] = self::$recipe->post_title;
			}
			if ( isset( $video['caption'] ) && ! empty( $video['caption'] ) ) {
				$json_ld['video']['description'] = esc_html( $video['caption'] );
			}
			if ( isset( $video['description'] ) && ! empty( $video['description'] ) ) {
				if ( is_string( $video['description'] ) ) {
					$json_ld['video']['description'] = esc_html( $video['description'] );
				}
			}
			if ( isset( $video['poster']['url'] ) ) {
				$json_ld['video']['thumbnailUrl'] = esc_url( $video['poster']['url'] );

				if ( isset( $video['poster']['id'] ) ) {
					$poster_id                        = $video['poster']['id'];
					$poster_sizes_url                 = array(
						self::get_image_size_url( $poster_id, 'full' ),
						self::get_image_size_url( $poster_id, 'wpzoom-rcb-structured-data-1_1' ),
						self::get_image_size_url( $poster_id, 'wpzoom-rcb-structured-data-4_3' ),
						self::get_image_size_url( $poster_id, 'wpzoom-rcb-structured-data-16_9' ),
					);
					$json_ld['video']['thumbnailUrl'] = array_values( array_unique( $poster_sizes_url ) );
				}
			}
			else {
				if ( ! empty( $attributes['image'] ) && isset( $attributes['hasImage'] ) && $attributes['hasImage'] ) {
					$image_id                         = isset( $attributes['image']['id'] ) ? $attributes['image']['id'] : 0;
					$image_sizes                      = isset( $attributes['image']['sizes'] ) ? $attributes['image']['sizes'] : array();
					$image_sizes_url                  = array(
						self::get_image_size_url( $image_id, 'full', $image_sizes ),
						self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-1_1', $image_sizes ),
						self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-4_3', $image_sizes ),
						self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-16_9', $image_sizes ),
					);
					$json_ld['video']['thumbnailUrl'] = array_values( array_unique( $image_sizes_url ) );
				}
			}
			if ( isset( $video['url'] ) ) {
				$json_ld['video']['contentUrl'] = esc_url( $video['url'] );

				if ( 'embed' === $video_type ) {
					$video_embed_url = $video['url'];

					$json_ld['video']['@type'] = 'VideoObject';

					if ( ! empty( $attributes['image'] ) && isset( $attributes['hasImage'] ) && $attributes['hasImage'] ) {
						$image_id                         = isset( $attributes['image']['id'] ) ? $attributes['image']['id'] : 0;
						$image_sizes                      = isset( $attributes['image']['sizes'] ) ? $attributes['image']['sizes'] : array();
						$image_sizes_url                  = array(
							self::get_image_size_url( $image_id, 'full', $image_sizes ),
							self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-1_1', $image_sizes ),
							self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-4_3', $image_sizes ),
							self::get_image_size_url( $image_id, 'wpzoom-rcb-structured-data-16_9', $image_sizes ),
						);
						$json_ld['video']['thumbnailUrl'] = array_values( array_unique( $image_sizes_url ) );
					}

					if ( strpos( $video['url'], 'youtu' ) ) {
						$video_embed_url = self::$helpers->convert_youtube_url_to_embed( $video['url'] );
					} elseif ( strpos( $video['url'], 'vimeo' ) ) {
						$video_embed_url = self::$helpers->convert_vimeo_url_to_embed( $video['url'] );
                    }

					$json_ld['video']['embedUrl'] = esc_url( $video_embed_url );
				}
			}
			if ( isset( $video['date'] ) && 'embed' === $video_type ) {
				$json_ld['video']['uploadDate'] = $video['date'];
			}
		} else {

			// we have no video added
			// removed video attribute from json_ld array
			unset( $json_ld['video'] );
		}

		if ( ! empty( $attributes['course'] ) && self::$settings['displayCourse'] ) {
			$json_ld['recipeCategory'] = $attributes['course'];
		}

		if ( ! empty( $attributes['cuisine'] ) && self::$settings['displayCuisine'] ) {
			$json_ld['recipeCuisine'] = $attributes['cuisine'];
		}

		if ( ! empty( $attributes['keywords'] ) ) {
            $json_ld['keywords'] = array_merge( $tag_list, $attributes['keywords'] );
		}
        $json_ld['keywords'] = implode( ', ', $json_ld['keywords'] );

		if ( ! empty( $attributes['details'] ) && is_array( $attributes['details'] ) ) {
			$details = array_filter( $attributes['details'], 'is_array' );

			foreach ( $details as $key => $detail ) {
				if ( $key === 0 ) {
					if ( ! empty( $detail['value'] ) && self::$settings['displayServings'] ) {
						if ( ! is_array( $detail['value'] ) ) {
							$yield = array(
								esc_html( $detail['value'] ),
							);

							if ( isset( $detail['unit'] ) && ! empty( $detail['unit'] ) ) {
								$yield[] = esc_html( $detail['value'] ) . ' ' . esc_html( $detail['unit'] );
							}
						} elseif ( isset( $detail['jsonValue'] ) ) {
							$yield = array(
								$detail['jsonValue'],
							);

							if ( isset( $detail['unit'] ) && ! empty( $detail['unit'] ) ) {
								$yield[] = esc_html( $detail['value'] ) . ' ' . esc_html( $detail['unit'] );
							}
						}

						if ( isset( $yield ) ) {
							$json_ld['recipeYield'] = $yield;
						}
					}
				} elseif ( $key === 3 ) {
					if ( ! empty( $detail['value'] ) && self::$settings['displayCalories'] ) {
						if ( ! is_array( $detail['value'] ) ) {
							$json_ld['nutrition']['calories'] = $detail['value'] . ' cal';
						} elseif ( isset( $detail['jsonValue'] ) ) {
							$json_ld['nutrition']['calories'] = $detail['jsonValue'] . ' cal';
						}
					}
				} elseif ( $key === 1 ) {
					if ( ! empty( $detail['value'] ) && self::$settings['displayPrepTime'] ) {
						if ( ! is_array( $detail['value'] ) ) {
							$prepTime            = self::$structured_data_helpers->get_number_from_string( $detail['value'] );
							$json_ld['prepTime'] = self::$structured_data_helpers->get_period_time( $detail['value'] );
						} elseif ( isset( $detail['jsonValue'] ) ) {
							$prepTime            = self::$structured_data_helpers->get_number_from_string( $detail['jsonValue'] );
							$json_ld['prepTime'] = self::$structured_data_helpers->get_period_time( $detail['jsonValue'] );
						}
					}
				} elseif ( $key === 2 ) {
					if ( ! empty( $detail['value'] ) && self::$settings['displayCookingTime'] ) {
						if ( ! is_array( $detail['value'] ) ) {
							$cookTime            = self::$structured_data_helpers->get_number_from_string( $detail['value'] );
							$json_ld['cookTime'] = self::$structured_data_helpers->get_period_time( $detail['value'] );
						} elseif ( isset( $detail['jsonValue'] ) ) {
							$cookTime            = self::$structured_data_helpers->get_number_from_string( $detail['jsonValue'] );
							$json_ld['cookTime'] = self::$structured_data_helpers->get_period_time( $detail['jsonValue'] );
						}
					}
				} elseif ( $key === 8 ) {
					if ( ! empty( $detail['value'] ) && self::$settings['displayTotalTime'] ) {
						if ( ! is_array( $detail['value'] ) ) {
							$json_ld['totalTime'] = self::$structured_data_helpers->get_period_time( $detail['value'] );
						} elseif ( isset( $detail['jsonValue'] ) ) {
							$json_ld['totalTime'] = self::$structured_data_helpers->get_period_time( $detail['jsonValue'] );
						}
					}
				}
			}

			if ( empty( $json_ld['totalTime'] ) ) {
				if ( isset( $prepTime, $cookTime ) && ( $prepTime + $cookTime ) > 0 ) {
					$json_ld['totalTime'] = self::$structured_data_helpers->get_period_time( $prepTime + $cookTime );
				}
			}
		}

		if ( ! empty( $attributes['ingredients'] ) && is_array( $attributes['ingredients'] ) ) {
			$ingredients = array_filter( $attributes['ingredients'], 'is_array' );
			foreach ( $ingredients as $ingredient ) {
				$isGroup = isset( $ingredient['isGroup'] ) ? $ingredient['isGroup'] : false;

				if ( ! $isGroup ) {
					$json_ld['recipeIngredient'][] = self::$structured_data_helpers->get_ingredient_json_ld( $ingredient );
				}
			}
		}

		if ( ! empty( $attributes['steps'] ) && is_array( $attributes['steps'] ) ) {
			$steps          = array_filter( $attributes['steps'], 'is_array' );
			$groups_section = array();
			$instructions   = array();

			foreach ( $steps as $key => $step ) {
				$isGroup          = isset( $step['isGroup'] ) ? $step['isGroup'] : false;
				$parent_permalink = get_the_permalink( self::$recipe );

				if ( $isGroup ) {
					$groups_section[ $key ] = array(
						'@type'           => 'HowToSection',
						'name'            => '',
						'itemListElement' => array(),
					);
					if ( ! empty( $step['jsonText'] ) ) {
						$groups_section[ $key ]['name'] = $step['jsonText'];
					} else {
						$groups_section[ $key ]['name'] = self::$structured_data_helpers->step_text_to_JSON( $step['text'] );
					}
				}

				if ( count( $groups_section ) > 0 ) {
					end( $groups_section );
					$last_key = key( $groups_section );

					if ( ! $isGroup && $key > $last_key ) {
						$groups_section[ $last_key ]['itemListElement'][] = self::$structured_data_helpers->get_step_json_ld( $step, $parent_permalink );
					}
				} else {
					$instructions[] = self::$structured_data_helpers->get_step_json_ld( $step, $parent_permalink );
				}
			}

			$groups_section                = array_merge( $instructions, $groups_section );
			$json_ld['recipeInstructions'] = $groups_section;
		}

		// Google rejects an aggregateRating with no votes, so drop it entirely
		// rather than emitting zeros.
		if ( $rating_count <= 0 ) {
			unset( $json_ld['aggregateRating'] );
		}

		if ( $review_count <= 0 && isset( $json_ld['aggregateRating'] ) ) {
			unset( $json_ld['aggregateRating']['reviewCount'] );
		}

		// Individual reviews, from approved comments carrying a rating.
		if ( ! empty( $reviews ) && is_array( $reviews )
			&& class_exists( 'WPZOOM_Comment_Rating' )
			&& WPZOOM_Settings::get_comment_rating_star_acces() ) {

			$reviews_schema = array();

			foreach ( $reviews as $review ) {
				$review_rating = WPZOOM_Comment_Rating::get_rating_by_comment_id( $review->comment_ID );

				if ( $review_rating <= 0 ) {
					continue;
				}

				$reviews_schema[] = array(
					'@type'         => 'Review',
					'reviewRating'  => array(
						'@type'       => 'Rating',
						'ratingValue' => $review_rating,
					),
					'author'        => array(
						'@type' => 'Person',
						'name'  => get_comment_author( $review->comment_ID ),
					),
					'datePublished' => get_comment_date( 'c', $review->comment_ID ),
					'reviewBody'    => $review->comment_content,
				);
			}

			if ( ! empty( $reviews_schema ) ) {
				$json_ld['review'] = $reviews_schema;
			}
		}

		// Filter name matches PRO so integrations keep working across an upgrade.
		return apply_filters( 'wpzoom_rcb_block_json_ld', $json_ld, self::$recipe->ID, $attributes );
	}

	public static function get_details_default() {
		return array(
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'oldicon',
				'icon'    => 'food',
				'label'   => esc_html__( 'Servings', 'recipe-card-blocks-by-wpzoom' ),
				'unit'    => esc_html__( 'servings', 'recipe-card-blocks-by-wpzoom' ),
				'value'   => '4',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'oldicon',
				'icon'    => 'clock',
				'label'   => esc_html__( 'Prep time', 'recipe-card-blocks-by-wpzoom' ),
				'unit'    => esc_html__( 'minutes', 'recipe-card-blocks-by-wpzoom' ),
				'value'   => '30',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'foodicons',
				'icon'    => 'cooking-food-in-a-hot-casserole',
				'label'   => esc_html__( 'Cooking time', 'recipe-card-blocks-by-wpzoom' ),
				'unit'    => esc_html__( 'minutes', 'recipe-card-blocks-by-wpzoom' ),
				'value'   => '40',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'foodicons',
				'icon'    => 'fire-flames',
				'label'   => esc_html__( 'Calories', 'recipe-card-blocks-by-wpzoom' ),
				'unit'    => esc_html__( 'kcal', 'recipe-card-blocks-by-wpzoom' ),
				'value'   => '300',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'fa',
				'_prefix' => 'far',
				'icon'    => 'clock',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'oldicon',
				'icon'    => 'chef-cooking',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'oldicon',
				'icon'    => 'food-1',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'fa',
				'_prefix' => 'fas',
				'icon'    => 'sort-amount-down',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'fa',
				'_prefix' => 'far',
				'icon'    => 'clock',
				'label'   => esc_html__( 'Total time', 'recipe-card-blocks-by-wpzoom' ),
				'unit'    => esc_html__( 'minutes', 'recipe-card-blocks-by-wpzoom' ),
				'value'   => '70',
			),
			array(
				'id'      => self::$helpers->generateId( 'detail-item' ),
				'iconSet' => 'fa',
				'_prefix' => 'fas',
				'icon'    => 'sort-amount-down',
				'value'   => '0',
			),
		);
	}

	public static function get_ingredients_default() {
		return array(
			array(
				'id'   => self::$helpers->generateId( 'ingredient-item' ),
				'name' => array(),
			),
			array(
				'id'   => self::$helpers->generateId( 'ingredient-item' ),
				'name' => array(),
			),
			array(
				'id'   => self::$helpers->generateId( 'ingredient-item' ),
				'name' => array(),
			),
			array(
				'id'   => self::$helpers->generateId( 'ingredient-item' ),
				'name' => array(),
			),
		);
	}

	public static function get_steps_default() {
		return array(
			array(
				'id'   => self::$helpers->generateId( 'direction-step' ),
				'text' => array(),
			),
			array(
				'id'   => self::$helpers->generateId( 'direction-step' ),
				'text' => array(),
			),
			array(
				'id'   => self::$helpers->generateId( 'direction-step' ),
				'text' => array(),
			),
			array(
				'id'   => self::$helpers->generateId( 'direction-step' ),
				'text' => array(),
			),
		);
	}

	public static function get_details_content( array $details ) {
		$detail_items   = self::get_detail_items( $details );
		$details_class  = 'recipe-card-details';
		$details_class .= '0' == WPZOOM_Settings::get( 'wpzoom_rcb_settings_print_show_details' ) ? ' no-print' : '';

		if ( ! empty( $detail_items ) ) {
			return sprintf(
				'<div class="%s"><div class="details-items">%s</div></div>',
				esc_attr( $details_class ),
				$detail_items
			);
		} else {
			return '';
		}
	}

	public static function get_detail_items( array $details ) {
		$output = '';

		foreach ( $details as $index => $detail ) {
			// Details are a list; any other key or entry is not editor data.
			if ( ! is_int( $index ) || ! is_array( $detail ) ) {
				continue;
			}

			$icon               = $label = $value = $unit = '';
			$isRestingTimeField = 4 === $index && isset( $detail['isRestingTimeField'] ) ? $detail['isRestingTimeField'] : false;

			if ( 0 === $index && self::$settings['displayServings'] != '1' ) {
				continue;
			} elseif ( 1 === $index && self::$settings['displayPrepTime'] != '1' ) {
				continue;
			} elseif ( 2 === $index && self::$settings['displayCookingTime'] != '1' ) {
				continue;
			} elseif ( 8 === $index && self::$settings['displayTotalTime'] != '1' ) {
				continue;
			} elseif ( 3 === $index && self::$settings['displayCalories'] != '1' ) {
				continue;
			} elseif ( ( 4 === $index || 5 === $index || 6 === $index || 7 === $index || 9 === $index ) && empty( $detail['label'] ) ) {
				continue;
			}

			if ( ! empty( $detail['icon'] ) ) {
				$icon            = esc_attr( $detail['icon'] );
				$iconSet         = isset( $detail['iconSet'] ) ? esc_attr( $detail['iconSet'] ) : 'oldicon';
				$styles          = array();

				// The accent when one is set (the card's color or the Accent Color setting). Otherwise
				// Modern's and Amber's icons take the card's ink from their stylesheets and Clean's
				// keep their grey. Amber's own orange stays on the ingredient circles (4.0.0).
				$icon_accent = (string) self::$settings['primary_color'];
				if ( 'newdesign' === self::$style && '#E99E3C' === strtoupper( $icon_accent ) ) {
					$icon_accent = '';
				}

				if ( in_array( self::$style, array( 'default', 'newdesign', 'simple' ), true ) && '' !== $icon_accent ) {
					$styles = array(
						'color' => sanitize_hex_color( $icon_accent ),
					);
				} elseif ( 'simple' === self::$style && '' != self::$settings['icon_details_color'] ) {
					$styles = array(
						'color' => sanitize_hex_color( self::$settings['icon_details_color'] ),
					);
				}

				$iconStyles = self::$helpers->render_styles_attributes( $styles );

				// Inline SVG, or the icon font for icons that have no SVG (4.0.0).
				$icon = WPZOOM_Helpers::get_detail_icon_html( $iconSet, $icon, isset( $detail['_prefix'] ) ? esc_attr( $detail['_prefix'] ) : '', $iconStyles );
			}

			if ( ! empty( $detail['label'] ) ) {
				$label = sprintf(
					'<span class="detail-item-label">%s</span>',
					esc_html( $detail['label'] )
				);
			}

			if ( ! empty( $detail['value'] ) ) {
				if ( ! is_array( $detail['value'] ) ) {
					$value = sprintf(
						'<p class="detail-item-value">%s</p>',
						esc_html( $detail['value'] )
					);
				} elseif ( isset( $detail['jsonValue'] ) ) {
					$value = sprintf(
						'<p class="detail-item-value">%s</p>',
						esc_html( $detail['jsonValue'] )
					);
				}
			}
			if ( ! empty( $detail['unit'] ) ) {
				$unit = sprintf(
					'<span class="detail-item-unit">%s</span>',
					esc_html( $detail['unit'] )
				);
			}

			// convert minutes to hours for 'prep time', 'cook time' and 'total time'
			if ( 1 === $index || 2 === $index || $isRestingTimeField || 8 === $index ) {
				if ( ! empty( $detail['value'] ) ) {
					$converts = self::$helpers->convertMinutesToHours( $detail['value'], true );
					if ( ! empty( $converts ) ) {
						$value = $unit = '';
						if ( isset( $converts['hours'] ) ) {
							$value .= sprintf(
								'<p class="detail-item-value">%s</p>',
								esc_html( $converts['hours']['value'] )
							);
							$value .= sprintf(
								'<span class="detail-item-unit">%s&nbsp;</span>',
								esc_html( $converts['hours']['unit'] )
							);
						}
						if ( isset( $converts['minutes'] ) ) {
							$unit .= sprintf(
								'<p class="detail-item-value">%s</p>',
								esc_html( $converts['minutes']['value'] )
							);
							$unit .= sprintf(
								'<span class="detail-item-unit">%s</span>',
								esc_html( $converts['minutes']['unit'] )
							);
						}
					}
				}
			}

			$output .= sprintf(
				'<div class="%1$s %1$s-%2$s">%3$s</div>',
				'detail-item',
				esc_attr( $index ),
				$icon . $label . $value . $unit
			);
		}

		return force_balance_tags( $output );
	}

	public static function get_ingredients_content( array $ingredients ) {
		$ingredient_items = self::get_ingredient_items( $ingredients );

		$listClassNames = implode( ' ', array( 'ingredients-list', 'layout-' . esc_attr( self::$settings['ingredientsLayout'] ) ) );

		return sprintf(
			'<div class="recipe-card-ingredients"><h3 class="ingredients-title">%s</h3><ul class="%s">%s</ul></div>',
			self::$attributes['ingredientsTitle'],
			esc_attr( $listClassNames ),
			$ingredient_items
		);
	}

	/**
	 * Markup for an ingredient's own amount and unit fields, if any.
	 *
	 * @since 3.6.3
	 *
	 * @param array $ingredient Ingredient attributes.
	 * @return string HTML (with a trailing space) or an empty string.
	 */
	public static function get_ingredient_amount_html( $ingredient ) {
		$amount = WPZOOM_Helpers::get_ingredient_amount( $ingredient );
		$html   = '';

		if ( '' !== $amount['amount'] ) {
			$html .= sprintf( '<span class="wpzoom-rcb-ingredient wpzoom-rcb-ingredient-amount">%s</span> ', esc_html( $amount['amount'] ) );
		}

		if ( '' !== $amount['unit'] ) {
			$html .= sprintf( '<span class="wpzoom-rcb-ingredient wpzoom-rcb-ingredient-unit">%s</span> ', esc_html( $amount['unit'] ) );
		}

		return $html;
	}

	public static function get_ingredient_items( array $ingredients ) {
		$output        = '';
		$strikethrough = WPZOOM_Settings::get( 'wpzoom_rcb_settings_ingredients_strikethrough' ) === '1' ? ' is-strikethrough-active' : '';

		foreach ( $ingredients as $index => $ingredient ) {
			$tick          = $name = '';
			$styles        = array();
			$isGroup       = isset( $ingredient['isGroup'] ) ? $ingredient['isGroup'] : false;
			$ingredient_id = isset( $ingredient['id'] ) ? 'wpzoom-rcb-' . esc_attr( $ingredient['id'] ) : '';

			if ( ! $isGroup ) {
				if ( in_array( self::$style, array( 'default', 'newdesign', 'simple' ), true ) ) {
					if ( '' != self::$settings['primary_color'] ) {
						$styles = array(
							'border' => '2px solid ' . sanitize_hex_color( self::$settings['primary_color'] ),
						);
					}

					$tickStyles = self::$helpers->render_styles_attributes( $styles );

					$tick = sprintf(
						'<span class="tick-circle" style="%s"></span>',
						$tickStyles
					);
				} else {
					$tick = '<span class="tick-circle"></span>';
				}

				if ( ! empty( $ingredient['name'] ) ) {
					$name = self::get_ingredient_amount_html( $ingredient ) . sprintf( '<span class="wpzoom-rcb-ingredient-name">%s</span>', self::wrap_ingredient_name( $ingredient['name'] ) );

					$name    = sprintf(
						'<p class="ingredient-item-name%s">%s</p>',
						$strikethrough,
						$name
					);
					$output .= sprintf(
						'<li id="%s" class="ingredient-item">%s</li>',
						$ingredient_id,
						$tick . wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $name ) )
					);
				}
			} else {
				if ( ! empty( $ingredient['name'] ) ) {
					$name    = sprintf(
						'<strong class="ingredient-item-group-title">%s</strong>',
						self::wrap_ingredient_name( $ingredient['name'] )
					);
					$output .= sprintf(
						'<li id="%s" class="ingredient-item ingredient-item-group">%s</li>',
						$ingredient_id,
						$tick . wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $name ) )
					);
				}
			}
		}

		return force_balance_tags( $output );
	}

	public static function get_steps_content( array $steps ) {
		$direction_items = self::get_direction_items( $steps );

		$listClassNames = implode( ' ', array( 'directions-list' ) );

		return sprintf(
			'<div class="recipe-card-directions"><h3 class="directions-title">%s</h3><ul class="%s">%s</ul></div>',
			self::$attributes['directionsTitle'],
			esc_attr( $listClassNames ),
			$direction_items
		);
	}

	public static function get_direction_items( array $steps ) {
		$output = '';

		foreach ( $steps as $index => $step ) {
			$text    = '';
			$isGroup = isset( $step['isGroup'] ) ? $step['isGroup'] : false;
			$step_id = isset( $step['id'] ) ? 'wpzoom-rcb-' . esc_attr( $step['id'] ) : '';

			if ( ! $isGroup ) {
				if ( ! empty( $step['text'] ) ) {
					$text    = self::wrap_direction_text( $step['text'] );
					$output .= sprintf(
						'<li id="%s" class="direction-step">%s</li>',
						$step_id,
						wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $text ) )
					);
				}
			} else {
				if ( ! empty( $step['text'] ) ) {
					$text    = sprintf(
						'<strong class="direction-step-group-title">%s</strong>',
						self::wrap_direction_text( $step['text'] )
					);
					$output .= sprintf(
						'<li id="%s" class="direction-step direction-step-group">%s</li>',
						$step_id,
						wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $text ) )
					);
				}
			}
		}

		return force_balance_tags( $output );
	}

	public static function get_recipe_terms( $taxonomy ) {
		$attributes = self::$attributes;
		$render     = true;

		$className = $label = $terms_output = '';

		extract( $attributes );

		$course     = isset( $course ) ? $course : array();
		$cuisine    = isset( $cuisine ) ? $cuisine : array();
		$difficulty = isset( $difficulty ) ? $difficulty : array();

		if ( 'wpzoom_rcb_courses' === $taxonomy ) {
			if ( empty( $course ) ) {
				$render = false;
			}
			$terms     = $course;
			$className = 'recipe-card-course';
			$label     = esc_html__( 'Course:', 'recipe-card-blocks-by-wpzoom' );
		} elseif ( 'wpzoom_rcb_cuisines' === $taxonomy ) {
			if ( empty( $cuisine ) ) {
				$render = false;
			}
			$terms     = $cuisine;
			$className = 'recipe-card-cuisine';
			$label     = esc_html__( 'Cuisine:', 'recipe-card-blocks-by-wpzoom' );
		} elseif ( 'wpzoom_rcb_difficulties' === $taxonomy ) {
			if ( empty( $difficulty ) ) {
				$render = false;
			}
			$terms     = $difficulty;
			$className = 'recipe-card-difficulty';
			$label     = esc_html__( 'Difficulty:', 'recipe-card-blocks-by-wpzoom' );
		}

		if ( $render ) {
			// Terms come from block attributes: escape them (they are plain text).
			$terms_output = sprintf( '<span class="%s">%s <mark>%s</mark></span>', esc_attr( $className ), $label, esc_html( implode( ', ', array_filter( (array) $terms, 'is_scalar' ) ) ) );
		}

		return $terms_output;
	}

	public static function wrap_direction_text( $nodes, $type = '' ) {
		$attributes = self::$attributes;

		if ( ! is_array( $nodes ) ) {
			// A plain string bypasses the node walk below, so it must be sanitized here.
			return is_string( $nodes ) ? wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $nodes ) ) : $nodes;
		}

		$output = '';
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				$output .= $node;
			} else {
				$type     = isset( $node['type'] ) ? esc_attr( $node['type'] ) : null;
				$children = isset( $node['props']['children'] ) ? $node['props']['children'] : null;

				$start_tag = $type ? "<$type>" : '';
				$end_tag   = $type ? "</$type>" : '';

				if ( 'img' === $type ) {
					$src = isset( $node['props']['src'] ) ? esc_url( $node['props']['src'] ) : false;
					if ( $src ) {
						$attachment_id = isset( $node['key'] ) ? esc_attr( $node['key'] ) : 0;
						$alt           = isset( $node['props']['alt'] ) ? esc_attr( $node['props']['alt'] ) : '';
						$title         = isset( $node['props']['title'] ) ? esc_attr( $node['props']['title'] ) : '';
						$class         = '0' == WPZOOM_Settings::get( 'wpzoom_rcb_settings_print_show_steps_image' ) ? 'no-print' : '';
						$class        .= ' direction-step-image';
						$img_style     = isset( $node['props']['style'] ) ? $node['props']['style'] : '';

						if ( empty( $title ) ) {
							if ( isset( $attributes['recipeTitle'] ) ) {
								$title = esc_html( wp_strip_all_tags( WPZOOM_Helpers::deserialize_block_attributes( $attributes['recipeTitle'] ) ) );
							} elseif ( ! is_null( self::$recipe ) ) {
								$title = esc_html( wp_strip_all_tags( WPZOOM_Helpers::deserialize_block_attributes( self::$recipe->post_title ) ) );
							} else {
								$title = '';
							}
						}

						// Try to get attachment ID by image url if attribute `key` is not found in $node array
						if ( ! $attachment_id ) {
							$new_src = $src;

							$re = '/-\d+[Xx]\d+\./m';
							preg_match_all( $re, $src, $matches );

							// Remove image size from url to be able to get attachment id
							// e.g. .../wp-content/uploads/sites/30/2019/10/image-example-1-500x375.jpg
							// => .../wp-content/uploads/sites/30/2019/10/image-example-1.jpg
							if ( isset( $matches[0][0] ) ) {
								$new_src = str_replace( $matches[0][0], '.', $new_src );
							}

							// The found post ID, or 0 on failure.
							$attachment_id = attachment_url_to_postid( $new_src );

							if ( $attachment_id ) {
								$attachment = wp_get_attachment_image(
									$attachment_id,
									'wpzoom_rcb_block_step_image',
									false,
									array(
										'title' => $title,
										'alt'   => $alt,
										'class' => esc_attr( trim( $class ) ),
										'style' => self::parseTagStyle( $img_style ),
									)
								);
							}
						} else {
							$attachment = wp_get_attachment_image(
								$attachment_id,
								'wpzoom_rcb_block_step_image',
								false,
								array(
									'title' => $title,
									'alt'   => $alt,
									'class' => esc_attr( trim( $class ) ),
									'style' => self::parseTagStyle( $img_style ),
								)
							);
						}

						if ( isset( $attachment ) && $attachment ) {
							$start_tag = $attachment;
						} else {
							$start_tag = sprintf(
								'<%s src="%s" title="%s" alt="%s" class="%s" style="%s"/>',
								$type,
								$src,
								$title,
								$alt,
								esc_attr( trim( $class ) ),
								self::parseTagStyle( $img_style )
							);
						}
					} else {
						$start_tag = '';
					}
					$end_tag = '';
				} elseif ( 'a' === $type ) {
					$rel        = isset( $node['props']['rel'] ) ? esc_attr( $node['props']['rel'] ) : '';
					$aria_label = isset( $node['props']['aria-label'] ) ? esc_attr( $node['props']['aria-label'] ) : '';
					$href       = isset( $node['props']['href'] ) ? esc_url( $node['props']['href'] ) : '#';
					$target     = isset( $node['props']['target'] ) ? esc_attr( $node['props']['target'] ) : '_blank';

					$start_tag = sprintf( '<%s rel="%s" aria-label="%s" href="%s" target="%s">', $type, $rel, $aria_label, $href, $target );
				} elseif ( 'br' === $type ) {
					$end_tag = '';
				} elseif ( 'li' === $type ) {
					/**
					 * Remove '<li>' tag added from Bulk Add
					 *
					 * @since 2.8.7
					 */
					$start_tag = '';
					$end_tag   = '';
				}

				$output .= $start_tag . self::wrap_direction_text( $children, $type ) . $end_tag;
			}
		}

		return wp_kses_post( $output );
	}

	public static function wrap_ingredient_name( $nodes, $type = '' ) {
		$attributes = self::$attributes;

		if ( ! is_array( $nodes ) ) {
			// A plain string bypasses the node walk below, so it must be sanitized here.
			return is_string( $nodes ) ? wp_kses_post( WPZOOM_Helpers::deserialize_block_attributes( $nodes ) ) : $nodes;
		}

		$output = '';
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				$output .= $node;
			} else {
				$type     = isset( $node['type'] ) ? esc_attr( $node['type'] ) : null;
				$children = isset( $node['props']['children'] ) ? $node['props']['children'] : null;

				$start_tag = $type ? "<$type>" : '';
				$end_tag   = $type ? "</$type>" : '';

				if ( 'img' === $type ) {
					$src = isset( $node['props']['src'] ) ? esc_url( $node['props']['src'] ) : false;
					if ( $src ) {
						$alt       = isset( $node['props']['alt'] ) ? esc_attr( $node['props']['alt'] ) : '';
						$title     = isset( $node['props']['title'] ) ? esc_attr( $node['props']['title'] ) : '';
						$class     = '0' == WPZOOM_Settings::get( 'wpzoom_rcb_settings_print_show_steps_image' ) ? 'no-print' : '';
						$class    .= ' direction-step-image';
						$img_style = isset( $node['props']['style'] ) ? $node['props']['style'] : '';

						if ( empty( $title ) ) {
							if ( isset( $attributes['recipeTitle'] ) ) {
								$title = esc_html( wp_strip_all_tags( $attributes['recipeTitle'] ) );
							} elseif ( ! is_null( self::$recipe ) ) {
								$title = esc_html( wp_strip_all_tags( self::$recipe->post_title ) );
							} else {
								$title = '';
							}
						}

						$start_tag = sprintf( '<%s src="%s" title="%s" alt="%s" class="%s" style="%s"/>', $type, $src, $title, $alt, esc_attr( trim( $class ) ), self::parseTagStyle( $img_style ) );
					} else {
						$start_tag = '';
					}
					$end_tag = '';
				} elseif ( 'a' === $type ) {
					$rel        = isset( $node['props']['rel'] ) ? esc_attr( $node['props']['rel'] ) : '';
					$aria_label = isset( $node['props']['aria-label'] ) ? esc_attr( $node['props']['aria-label'] ) : '';
					$href       = isset( $node['props']['href'] ) ? esc_url( $node['props']['href'] ) : '#';
					$target     = isset( $node['props']['target'] ) ? esc_attr( $node['props']['target'] ) : '_blank';

					$start_tag = sprintf( '<%s rel="%s" aria-label="%s" href="%s" target="%s">', $type, $rel, $aria_label, $href, $target );
				} elseif ( 'br' === $type ) {
					$end_tag = '';
				} elseif ( 'li' === $type ) {
					/**
					 * Remove '<li>' tag added from Bulk Add
					 *
					 * @since 2.8.7
					 */
					$start_tag = '';
					$end_tag   = '';
				}

				$output .= $start_tag . self::wrap_ingredient_name( $children, $type ) . $end_tag;
			}
		}

		return wp_kses_post( $output );
	}

	/**
	 * Get HTML content for recipe video
	 *
	 * @since 2.1.1
	 * @return void
	 */
	public static function get_video_content() {
		$attributes = self::$attributes;
		$hasVideo   = isset( $attributes['hasVideo'] ) && $attributes['hasVideo'];
		$output     = '';

		if ( ! $hasVideo ) {
			return '';
		}

		$video          = isset( $attributes['video'] ) && ! empty( $attributes['video'] ) ? $attributes['video'] : array();
		$video_type     = isset( $video['type'] ) ? $video['type'] : '';
		$video_id       = isset( $video['id'] ) ? $video['id'] : 0;
		$video_url      = isset( $video['url'] ) ? esc_url( $video['url'] ) : '';
		$video_poster   = isset( $video['poster']['url'] ) ? esc_url( $video['poster']['url'] ) : '';
		$video_settings = isset( $video['settings'] ) ? $video['settings'] : array();

		if ( 'embed' === $video_type ) {
			$output = wp_oembed_get( $video_url );
		} elseif ( 'self-hosted' === $video_type ) {
			$attrs = array();
			foreach ( $video_settings as $attribute => $value ) {
				if ( $value ) {
					$attrs[] = $attribute;
				}
			}
			$attrs = implode( ' ', $attrs );

			if ( empty( $video_url ) && 0 !== $video_id ) {
				$video_url = wp_get_attachment_url( $video_id );
			}

			$output = sprintf(
				'<video %s src="%s" poster="%s"></video>',
				$attrs,
				$video_url,
				$video_poster
			);
		}
		$allowed_html = array(
			'a'      => array(
				'href'  => array(),
				'rel' => array(),
                'data-e2e' => array(),
                'title' => array(),
			),
			'br'     => array(),
			'em'     => array(),
			'blockquote' => array(),
            'strong' => array(),
			'iframe' => array(
				'src'             => array(),
				'id'              => array(),
				'loading'         => array(),
				'title'           => array(),
				'allow'           => array(),
				'allowfullscreen' => array(),
				'style'           => array(),
                'sandbox'           => array(),
                'name'           => array(),
				'frameborder'     => array(),
				'width'           => true,
				'height'          => true,
			),
			'video'  => array(
				'src'      => array(),
				'poster'   => array(),
				'autoplay' => true,
				'muted'    => true,
				'loop'     => true,
				'controls' => true,
			),
            'blockquote'  => array(
                'class'      => array(),
                'cite'   => array(),
                'data-video-id' => array(),
                'data-embed-from' => array(),
                'style' => array(),
                'id' => array(),
            ),
		);

		return sprintf( '<div class="recipe-card-video no-print"><h3 class="video-title">%s</h3>%s</div>', $attributes['videoTitle'], wp_kses( $output, $allowed_html ) );
	}

	/**
	 * Add snippets at the top of post content
	 *
	 * @since 1.2.0
	 * @param string $content Main post content
	 * @return string HTML of post content
	 */
	public static function prepend_content_recipe_buttons( $content ) {
		$output = '';

		// Automatically display snippets at the top of post content.
		if ( '1' === WPZOOM_Settings::get( 'wpzoom_rcb_settings_display_snippets' ) ) {
			$custom_blocks = array(
				'wpzoom-recipe-card/block-jump-to-recipe',
				'wpzoom-recipe-card/block-print-recipe',
			);

			$output .= '<div class="wpzoom-recipe-card-buttons">';

			foreach ( $custom_blocks as $block_name ) {
				if ( 'wpzoom-recipe-card/block-jump-to-recipe' === $block_name ) {
					$attrs   = array(
						'id'   => esc_attr( self::$recipeBlockID ),
						'text' => esc_attr( WPZOOM_Settings::get( 'wpzoom_rcb_settings_jump_to_recipe_text' ) ),
					);
					$block   = array(
						'blockName'    => $block_name,
						'attrs'        => $attrs,
						'innerBlocks'  => array(),
						'innerHTML'    => '',
						'innerContent' => array(),
					);
					$output .= render_block( $block );
				}
				if ( 'wpzoom-recipe-card/block-print-recipe' === $block_name ) {
					$attrs   = array(
						'id'   => esc_attr( self::$recipeBlockID ),
						'text' => esc_attr( WPZOOM_Settings::get( 'wpzoom_rcb_settings_print_recipe_text' ) ),
					);
					$block   = array(
						'blockName'    => $block_name,
						'attrs'        => $attrs,
						'innerBlocks'  => array(),
						'innerHTML'    => '',
						'innerContent' => array(),
					);
					$output .= render_block( $block );
				}
			}

			$output .= '</div>';
		}

		$content = $output . $content;

		return $content;
	}

	/**
	 * Parse HTML tag styles
	 *
	 * @since 2.1.0
	 * @param string|array $style Tag styles to parse
	 * @return string             CSS styles
	 */
	public static function parseTagStyle( $styles ) {
		$css = '';
		if ( is_array( $styles ) ) {
			foreach ( $styles as $property => $value ) {
				$css .= $property . ': ' . $value . ';';
			}
		} elseif ( is_string( $styles ) ) {
			$css = $styles;
		}
		return $css;
	}

	/**
	 * Get HTML for print button
	 *
	 * @since 2.2.0
	 *
	 * @param array  $media        The recipe media image array which include 'url'
	 * @param string $url         The recipe permalink url
	 * @param string $description The description to display on pinterest board
	 * @param array  $attributes   Additional html attributes like ('style' => 'color: red; font-size: inherit')
	 * @return string
	 */
	public static function get_print_button( $content_id, $attributes = array() ) {
		if ( empty( $content_id ) ) {
			return '';
		}

		$print_classes = implode( ' ', array( 'wpzoom-recipe-card-print-link' ) );

		/**
		 * Add additional attributes to print button
		 * [serving-size, recipe-id]
		 *
		 * @since 2.6.3
		 */
		$servings   = isset( self::$attributes['details'][0]['value'] ) ? self::$attributes['details'][0]['value'] : 0;
		$attributes = array_merge( $attributes, array( 'data-servings-size' => $servings ) );

		if ( self::$recipe ) {
			$attributes = array_merge( $attributes, array( 'data-recipe-id' => self::$recipe->ID ) );
		}

		$attributes = apply_filters( 'wpzoom/recipe_card/print_button/attributes', $attributes );
		$atts       = self::$helpers->render_attributes( $attributes );

		$output = sprintf(
			'<div class="%s">
	            <a class="btn-print-link no-print" href="#%s" %s>
	            	<SVG class="wpzoom-rcb-icon-print-link" viewBox="0 0 32 32" width="32" height="32" xmlns="http://www.w3.org/2000/svg">
 	            	    <g data-name="Layer 55" id="Layer_55">
 	            	        <Path class="wpzoom-rcb-print-icon" d="M28,25H25a1,1,0,0,1,0-2h3a1,1,0,0,0,1-1V10a1,1,0,0,0-1-1H4a1,1,0,0,0-1,1V22a1,1,0,0,0,1,1H7a1,1,0,0,1,0,2H4a3,3,0,0,1-3-3V10A3,3,0,0,1,4,7H28a3,3,0,0,1,3,3V22A3,3,0,0,1,28,25Z" />
 	            	        <Path class="wpzoom-rcb-print-icon" d="M25,31H7a1,1,0,0,1-1-1V20a1,1,0,0,1,1-1H25a1,1,0,0,1,1,1V30A1,1,0,0,1,25,31ZM8,29H24V21H8Z" />
 	            	        <Path class="wpzoom-rcb-print-icon" d="M25,9a1,1,0,0,1-1-1V3H8V8A1,1,0,0,1,6,8V2A1,1,0,0,1,7,1H25a1,1,0,0,1,1,1V8A1,1,0,0,1,25,9Z" />
 	            	        <rect class="wpzoom-rcb-print-icon" height="2" width="2" x="24" y="11" />
 	            	        <rect class="wpzoom-rcb-print-icon" height="2" width="4" x="18" y="11" />
 	            	    </g>
 	            	</SVG>
	                <span>%s</span>
	            </a>
	        </div>',
			esc_attr( $print_classes ),
			esc_attr( $content_id ),
			$atts,
			esc_html__( 'Print', 'recipe-card-blocks-by-wpzoom' )
		);

		return $output;
	}

	/**
	 * "Ask about this recipe" button for the Yamidoo AI chat widget.
	 *
	 * Rendered in the card body, just above the ingredients, with its own
	 * skin-independent styling. The widget's no-code trigger
	 * (`data-yamidoo="ask"`) opens the chat and sends the text;
	 * the widget adds `yamidoo-ready` to <html> when it boots, so the button is
	 * hidden until then and never appears on sites without the widget.
	 *
	 * @since 3.6.0
	 * @return string
	 */
	public static function get_yamidoo_ask_button() {
		$title = '';
		if ( ! empty( self::$stored_data['recipeTitle'] ) ) {
			$title = wp_strip_all_tags( self::$stored_data['recipeTitle'] );
		} elseif ( ! empty( self::$recipe ) && ! empty( self::$recipe->post_title ) ) {
			$title = wp_strip_all_tags( self::$recipe->post_title );
		}
		$ask = $title
			? sprintf( __( 'I have a question about the %s recipe.', 'recipe-card-blocks-by-wpzoom' ), $title )
			: __( 'I have a question about this recipe.', 'recipe-card-blocks-by-wpzoom' );
		$ask = apply_filters( 'wpzoom/recipe_card/yamidoo_ask_button/text', $ask, self::$recipe );

		return sprintf(
			'<div class="wpzoom-recipe-card-yamidoo-ask no-print">
	            <a class="btn-yamidoo-ask" href="#" data-yamidoo="ask" data-yamidoo-mode="prefill" data-yamidoo-text="%1$s">
	                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M21 12a8 8 0 0 1-8 8H8l-5 3 1.5-4.5A8 8 0 1 1 21 12Z"/></svg>
	                <span>%2$s</span>
	            </a>
	            <span class="wpzoom-recipe-card-yamidoo-ask__hint">%3$s</span>
	        </div>
	        <style>.wpzoom-recipe-card-yamidoo-ask{display:none}.yamidoo-ready .wpzoom-recipe-card-yamidoo-ask{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin:0 0 24px}.wpzoom-recipe-card-yamidoo-ask .btn-yamidoo-ask{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border:1px solid currentColor;border-radius:999px;font-size:14px;font-weight:600;line-height:1.2;text-decoration:none;color:inherit;background:transparent;cursor:pointer;transition:.2s ease opacity}.wpzoom-recipe-card-yamidoo-ask .btn-yamidoo-ask:hover{opacity:.7;text-decoration:none}.wpzoom-recipe-card-yamidoo-ask .btn-yamidoo-ask svg{flex:none}.wpzoom-recipe-card-yamidoo-ask__hint{font-size:13px;opacity:.7}</style>',
			esc_attr( $ask ),
			esc_html__( 'Ask about this recipe', 'recipe-card-blocks-by-wpzoom' ),
			esc_html__( 'Substitutions, scaling, timing — answered from this recipe.', 'recipe-card-blocks-by-wpzoom' )
		);
	}

	/**
	 * Get HTML for pinterest button
	 *
	 * @since 2.2.0
	 *
	 * @param array        $media        The recipe media image array which include 'url'
	 * @param string       $url         The recipe permalink url
	 * @param string       $description The description to display on pinterest board
	 * @param array|string $attributes   Additional html attributes: array('style' => 'color: red; font-size: inherit') or
	 *                                   string 'style="color: red; font-size: inherit"'
	 * @return string
	 */
	public static function get_pinterest_button( $media, $url, $description = '', $attributes = '' ) {
		if ( ! isset( $media['url'] ) ) {
			return '';
		}

		$PinterestClasses = implode( ' ', array( 'wpzoom-recipe-card-pinit' ) );
		$pinitURL         = 'https://www.pinterest.com/pin/create/button/?url=' . esc_url( $url ) . '&media=' . esc_url( $media['url'] ) . '&description=' . esc_html( $description ) . '';

		$atts = self::$helpers->render_attributes( $attributes );

		$output = sprintf(
			'<div class="%s">
	            <a class="btn-pinit-link no-print" target="_blank" data-pin-do="buttonPin" href="%s" data-pin-custom="true" %s>
	            	<SVG class="wpzoom-rcb-icon-pinit-link" enable-background="new 0 0 30 30" height="30px" id="Pinterest" version="1.1" viewBox="0 0 30 30" width="30px" xmlns="http://www.w3.org/2000/svg">
 	            	    <Path class="wpzoom-rcb-pinit-icon" d="M16,0C7.813,0,3,6.105,3,11c0,2.964,2,6,3,6s2,0,2-1s-2-2-2-5c0-4.354,4.773-8,10-8c4.627,0,7,3.224,7,7  c0,4.968-2.735,9-6,9c-1.803,0-3.433-1.172-3-3c0.519-2.184,1-2,2-6c0.342-1.368-0.433-3-2-3c-1.843,0-4,1.446-4,4c0,1.627,1,3,1,3  s-2.245,7.863-2.576,9.263C7.766,26.049,6.938,30,7.938,30S10,28,12,23c0.295-0.738,1-3,1-3c0.599,1.142,3.14,2,5,2  c5.539,0,9-5.24,9-12C27,4.888,22.58,0,16,0z" />
 	            	</SVG>
	            	<span>%s</span>
	            </a>
	        </div>',
			esc_attr( $PinterestClasses ),
			esc_url( $pinitURL ),
			$atts,
			esc_html__( 'Pin', 'recipe-card-blocks-by-wpzoom' )
		);

		return $output;
	}

	/**
	 * Get recipe card image size name
	 *
	 * @since 2.6.3
	 *
	 * @return object
	 */
	public static function get_recipe_image_size( $sizes, $src ) {
		if ( is_array( $sizes ) && ! empty( $sizes ) ) {
			foreach ( $sizes as $size_name => $size_attrs ) {
				if ( isset( $size_attrs['url'] ) ) {
					if ( $size_attrs['url'] === $src ) {
						$size = $size_name;
					}
				} elseif ( isset( $size_attrs['source_url'] ) ) {
					if ( $size_attrs['source_url'] === $src ) {
						$size = $size_name;
					}
				}
			}
		}

		if ( ! isset( $size ) ) {
			$size = 'full';

			if ( 'simple' === self::$style || self::is_base_family_style() ) {
				$size = 'wpzoom-rcb-block-header-square';
			}
			if ( 'default' === self::$style || 'newdesign' === self::$style ) {
				$size = 'wpzoom-rcb-block-header';
			}
		}

		return $size;
	}

	/**
	 * Get image url by specified $size
	 *
	 * @since 2.6.3
	 *
	 * @param  string|number $image_id      The image id to get url
	 * @param  string        $size                 The specific image size
	 * @param  array         $image_sizes          Available image sizes for specified image id
	 * @return string                       The image url
	 */
	public static function get_image_size_url( $image_id, $size = 'full', $image_sizes = array() ) {
		if ( isset( $image_sizes[ $size ] ) ) {
			if ( isset( $image_sizes[ $size ]['url'] ) ) {
				$image_url = $image_sizes[ $size ]['url'];
			} elseif ( isset( $image_sizes[ $size ]['source_url'] ) ) {
				$image_url = $image_sizes[ $size ]['source_url'];
			}
		}

		if ( function_exists( 'fly_get_attachment_image_src' ) ) {
			$thumb = fly_get_attachment_image_src( $image_id, $size );

			if ( $thumb ) {
				$image_url = isset( $thumb[0] ) ? $thumb[0] : $thumb['src'];
			}
		}

		if ( ! isset( $image_url ) ) {
			$thumb     = wp_get_attachment_image_src( $image_id, $size );
			$image_url = $thumb && isset( $thumb[0] ) ? $thumb[0] : '';
		}

		return $image_url;
	}

	/**
	 * Check whether a url is a blob url.
	 *
	 * @since 2.6.3
	 *
	 * @param string $url   The URL.
	 *
	 * @return boolean      Is the url a blob url?
	 */
	public static function is_blob_URL( $url ) {
		if ( ! is_string( $url ) || empty( $url ) ) {
			return false;
		}
		return strpos( $url, 'blob:' ) === 0;
	}
}
