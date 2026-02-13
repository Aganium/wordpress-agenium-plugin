<?php
/**
 * Base class for all Agenium integrations.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

abstract class Agenium_Integration_Base {

	/** @var string Integration slug. */
	protected string $slug = '';

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		$this->init();
	}

	/**
	 * Initialize integration (hook into plugin events, etc).
	 */
	abstract protected function init(): void;

	/**
	 * Register REST API routes under /agenium/v1/{slug}/.
	 */
	abstract public function register_routes(): void;

	/**
	 * Return capability strings this integration adds.
	 *
	 * @return string[]
	 */
	abstract public function get_capabilities(): array;

	/**
	 * Return info for the Agent Card integrations block.
	 *
	 * @return array{version: string, features: string[]}
	 */
	abstract public function get_card_info(): array;

	/**
	 * Return map of endpoint_path => description.
	 *
	 * @return array<string, string>
	 */
	abstract public function get_endpoints(): array;

	/**
	 * Standard permission check: must be authenticated with manage_options or valid API key.
	 */
	protected function check_permission(): bool {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		$api_key = get_option( 'agenium_api_key', '' );
		if ( empty( $api_key ) ) {
			return false;
		}

		$auth = sanitize_text_field( $_SERVER['HTTP_AUTHORIZATION'] ?? '' );
		if ( str_starts_with( $auth, 'Bearer ' ) ) {
			return hash_equals( $api_key, substr( $auth, 7 ) );
		}

		return false;
	}

	/**
	 * Permission callback for REST routes.
	 */
	public function permission_callback(): bool {
		return $this->check_permission();
	}

	/**
	 * Register a REST route under this integration's namespace.
	 */
	protected function register_route( string $path, array $args ): void {
		register_rest_route( 'agenium/v1', '/' . $this->slug . '/' . $path, $args );
	}

	/**
	 * Fire an agent:// event by dispatching to connected agents.
	 *
	 * @param string $event Event name.
	 * @param array  $data  Event data.
	 */
	protected function fire_agent_event( string $event, array $data ): void {
		/**
		 * Fires when an integration event occurs.
		 *
		 * @param string $event     Event name (e.g., "woocommerce.new_order").
		 * @param array  $data      Event data.
		 * @param string $slug      Integration slug.
		 */
		do_action( 'agenium_integration_event', $this->slug . '.' . $event, $data, $this->slug );
	}
}
