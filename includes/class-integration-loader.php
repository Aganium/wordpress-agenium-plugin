<?php
/**
 * Integration Loader - Auto-detects active plugins and loads matching integrations.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

class Agenium_Integration_Loader {

	/**
	 * Registry of integration slug => class file and class name.
	 *
	 * @var array<string, array{file: string, class: string, detect: callable}>
	 */
	private array $registry = [];

	/**
	 * Loaded integration instances.
	 *
	 * @var array<string, Agenium_Integration_Base>
	 */
	private array $loaded = [];

	public function __construct() {
		$this->register_integrations();
		add_action( 'plugins_loaded', [ $this, 'load_active_integrations' ], 20 );
		add_filter( 'agenium_agent_card', [ $this, 'extend_agent_card' ] );
	}

	/**
	 * Register all known integrations.
	 */
	private function register_integrations(): void {
		$dir = AGENIUM_AGENT_DIR . 'includes/integrations/';

		$this->registry = [
			'woocommerce'  => [
				'file'   => $dir . 'class-woocommerce.php',
				'class'  => 'Agenium_Integration_WooCommerce',
				'detect' => fn() => class_exists( 'WooCommerce' ),
			],
			'forms'        => [
				'file'   => $dir . 'class-forms.php',
				'class'  => 'Agenium_Integration_Forms',
				'detect' => fn() => defined( 'WPCF7_VERSION' ) || defined( 'WPFORMS_VERSION' ) || class_exists( 'GFForms' ),
			],
			'seo'          => [
				'file'   => $dir . 'class-seo.php',
				'class'  => 'Agenium_Integration_SEO',
				'detect' => fn() => defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ),
			],
			'acf'          => [
				'file'   => $dir . 'class-acf.php',
				'class'  => 'Agenium_Integration_ACF',
				'detect' => fn() => class_exists( 'ACF' ),
			],
			'page-builders' => [
				'file'   => $dir . 'class-page-builders.php',
				'class'  => 'Agenium_Integration_Page_Builders',
				'detect' => fn() => defined( 'ELEMENTOR_VERSION' ) || defined( 'WPB_VC_VERSION' ),
			],
			'multilingual' => [
				'file'   => $dir . 'class-multilingual.php',
				'class'  => 'Agenium_Integration_Multilingual',
				'detect' => fn() => defined( 'ICL_SITEPRESS_VERSION' ) || defined( 'POLYLANG_VERSION' ),
			],
			'community'    => [
				'file'   => $dir . 'class-community.php',
				'class'  => 'Agenium_Integration_Community',
				'detect' => fn() => class_exists( 'BuddyPress' ) || class_exists( 'bbPress' ),
			],
		];
	}

	/**
	 * Load integrations whose target plugins are active.
	 */
	public function load_active_integrations(): void {
		require_once AGENIUM_AGENT_DIR . 'includes/integrations/class-base.php';

		$enabled = get_option( 'agenium_integrations_enabled', [] );

		foreach ( $this->registry as $slug => $info ) {
			// Check if plugin is detected and integration is not explicitly disabled.
			if ( ! call_user_func( $info['detect'] ) ) {
				continue;
			}
			if ( is_array( $enabled ) && isset( $enabled[ $slug ] ) && ! $enabled[ $slug ] ) {
				continue;
			}

			if ( file_exists( $info['file'] ) ) {
				require_once $info['file'];
				if ( class_exists( $info['class'] ) ) {
					$this->loaded[ $slug ] = new $info['class']();
				}
			}
		}
	}

	/**
	 * Extend the Agent Card with integration data.
	 *
	 * @param array $card Agent card data.
	 * @return array Modified agent card.
	 */
	public function extend_agent_card( array $card ): array {
		$integrations_data = [];

		foreach ( $this->loaded as $slug => $integration ) {
			$card['capabilities'] = array_merge( $card['capabilities'], $integration->get_capabilities() );
			$integrations_data[ $slug ] = $integration->get_card_info();

			foreach ( $integration->get_endpoints() as $path => $label ) {
				$card['endpoints'][ $slug . '.' . $path ] = rest_url( 'agenium/v1/' . $slug . '/' . $path );
			}
		}

		$card['capabilities'] = array_values( array_unique( $card['capabilities'] ) );

		if ( ! empty( $integrations_data ) ) {
			$card['integrations'] = $integrations_data;
		}

		return $card;
	}

	/**
	 * Get all detected integrations (loaded or not).
	 *
	 * @return array<string, array{detected: bool, enabled: bool, loaded: bool}>
	 */
	public function get_all_statuses(): array {
		$enabled  = get_option( 'agenium_integrations_enabled', [] );
		$statuses = [];

		foreach ( $this->registry as $slug => $info ) {
			$detected = call_user_func( $info['detect'] );
			$statuses[ $slug ] = [
				'detected' => $detected,
				'enabled'  => $detected && ( ! is_array( $enabled ) || ! isset( $enabled[ $slug ] ) || $enabled[ $slug ] ),
				'loaded'   => isset( $this->loaded[ $slug ] ),
			];
		}

		return $statuses;
	}

	/**
	 * Get a loaded integration by slug.
	 */
	public function get( string $slug ): ?Agenium_Integration_Base {
		return $this->loaded[ $slug ] ?? null;
	}
}
