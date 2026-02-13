<?php
defined( 'ABSPATH' ) || exit;

class Agenium_Settings {

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_menu_page' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	public function add_menu_page(): void {
		add_options_page(
			__( 'Agenium Agent', 'agenium-agent' ),
			__( 'Agenium Agent', 'agenium-agent' ),
			'manage_options',
			'agenium-agent',
			function () {
				require AGENIUM_AGENT_DIR . 'admin/settings-page.php';
			}
		);
	}

	public function register_settings(): void {
		register_setting( 'agenium_agent_settings', 'agenium_api_key', [
			'type'              => 'string',
			'sanitize_callback' => [ $this, 'sanitize_api_key' ],
		] );
		register_setting( 'agenium_agent_settings', 'agenium_agent_name', [
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		] );
		register_setting( 'agenium_agent_settings', 'agenium_capabilities', [
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_textarea_field',
		] );
		register_setting( 'agenium_agent_settings', 'agenium_integrations_enabled', [
			'type'              => 'array',
			'sanitize_callback' => [ $this, 'sanitize_integrations' ],
		] );
	}

	/**
	 * Sanitize integrations toggle array.
	 */
	public function sanitize_integrations( $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}
		$clean = [];
		foreach ( $value as $key => $v ) {
			$clean[ sanitize_key( $key ) ] = (bool) $v;
		}
		return $clean;
	}

	public function sanitize_api_key( string $value ): string {
		$value = sanitize_text_field( $value );
		if ( '' !== $value && ! preg_match( '/^dom_[0-9a-f]{64}$/i', $value ) ) {
			add_settings_error( 'agenium_api_key', 'invalid_key', __( 'API key must match dom_<64 hex chars>.', 'agenium-agent' ) );
			return get_option( 'agenium_api_key', '' );
		}
		return $value;
	}

	/**
	 * Get parsed capabilities as array.
	 */
	public static function get_capabilities(): array {
		$raw = get_option( 'agenium_capabilities', '' );
		return array_values( array_filter( array_map( 'trim', explode( "\n", $raw ) ) ) );
	}
}
