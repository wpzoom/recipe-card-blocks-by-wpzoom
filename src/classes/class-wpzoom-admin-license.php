<?php
/**
 * Class Manage Login Endpoint
 *
 * @since   3.2.0
 * @package WPZOOM_Recipe_Card_Blocks
 */

if ( ! class_exists( 'WPZoom_Admin_License' ) ) {

    class WPZoom_Admin_License {
        /**
         * Constructor.
         */
        public function __construct() {
            add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
            // Display HTML content for License page
			add_action( 'wpzoom_rcb_admin_license', array( $this, 'license_view' ) );
        }

        /**
         * Enqueue scripts and styles for admin.
         */
        public function admin_enqueue_scripts( $hook ) {

            $pos = strpos( $hook, WPZOOM_RCB_SETTINGS_PAGE );
	        
            wp_register_script( 
                'wpzoom-rcb-user-script', 
                plugin_dir_url( __FILE__ ) . 'templates/assets/js/vcustom_js.js', 
                [],
                WPZOOM_RCB_VERSION 
            );
			
            wp_localize_script( 
                'wpzoom-rcb-user-script', 
                'userParams',
                array(
				    'ajaxEndpointURL'          => esc_url( admin_url( 'admin-ajax.php' ) ),
				    'userDataNonce'            => wp_create_nonce( 'get_user_info_ai_credits' ),
                    'logoutUserDataNonce'      => wp_create_nonce( 'logout_user_ai_credits' ),
                    'refreshCreditsScoreNonce' => wp_create_nonce( 'refresh_user_ai_credits' ),
			    ) 
            );

	        wp_register_style( 
                'wpzoom-rcb-user-styles', 
                plugin_dir_url( __FILE__ ) . 'templates/assets/css/license_style1.css', 
                [],
                WPZOOM_RCB_VERSION 
            );

			wp_enqueue_style(
				'wpzoom-rcb-admin-style',
				untrailingslashit( WPZOOM_RCB_PLUGIN_URL ) . '/dist/assets/admin/css/style.css',
				array(),
				WPZOOM_RCB_VERSION
			);
        

        }
        
        /**
         * Display method for handling the wpzoom_rcb_admin_license action hook.
         */
        public function license_view() {
            $template_path = plugin_dir_path(__FILE__) . 'templates/wpzoom-license.php';
            if (file_exists($template_path)){
                include $template_path;
            }
        }

		/**
		 * Labels for the shared WPZOOM AI Connect button, in this plugin's text domain.
		 *
		 * @return array
		 */
		public static function ai_connect_labels() {
			return array(
				'install'           => __( 'Install AI Connect', 'recipe-card-blocks-by-wpzoom' ),
				'activate'          => __( 'Activate AI Connect', 'recipe-card-blocks-by-wpzoom' ),
				'open'              => __( 'Connect your AI', 'recipe-card-blocks-by-wpzoom' ),
				'installing'        => __( 'Installing AI Connect…', 'recipe-card-blocks-by-wpzoom' ),
				'activating'        => __( 'Activating…', 'recipe-card-blocks-by-wpzoom' ),
				'done'              => __( 'Done. Opening AI Connect…', 'recipe-card-blocks-by-wpzoom' ),
				'failed'            => __( 'That did not work:', 'recipe-card-blocks-by-wpzoom' ),
				'fallback'          => __( 'Install it from WordPress instead', 'recipe-card-blocks-by-wpzoom' ),
				'error_unsupported' => __( 'WPZOOM AI Connect needs WordPress 6.9 or newer.', 'recipe-card-blocks-by-wpzoom' ),
				'error_install'     => __( 'You are not allowed to install plugins on this site.', 'recipe-card-blocks-by-wpzoom' ),
				'error_activate'    => __( 'You are not allowed to activate plugins on this site.', 'recipe-card-blocks-by-wpzoom' ),
				'error_files'       => __( 'WordPress could not write the plugin files here.', 'recipe-card-blocks-by-wpzoom' ),
				'works_with'        => __( 'Works with', 'recipe-card-blocks-by-wpzoom' ),
				'learn_more'        => __( 'Learn more about AI Connect', 'recipe-card-blocks-by-wpzoom' ),
				'unsupported'       => __( 'AI features need WordPress 6.9 or newer.', 'recipe-card-blocks-by-wpzoom' ),
			);
		}

    }

    // Instantiate the class.
    new WPZoom_Admin_License();
}
