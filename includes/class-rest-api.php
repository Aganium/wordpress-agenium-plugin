<?php
defined( 'ABSPATH' ) || exit;

class Agenium_REST_API {

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		// Receive messages from other agents.
		register_rest_route( 'agenium/v1', '/message', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_message' ],
			'permission_callback' => [ $this, 'verify_agent_auth' ], // Require bearer token or HMAC
			'args'                => [
				'from'    => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'type'    => [ 'required' => false, 'type' => 'string', 'default' => 'text', 'sanitize_callback' => 'sanitize_text_field' ],
				'content' => [ 'required' => true ],
			],
		] );

		// Send a message to another agent (authenticated WP users only).
		register_rest_route( 'agenium/v1', '/send', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'send_message' ],
			'permission_callback' => function () {
				return current_user_can( 'manage_options' ) || false !== wp_verify_nonce( sanitize_text_field( $_SERVER['HTTP_X_WP_NONCE'] ?? '' ), 'wp_rest' );
			},
			'args'                => [
				'agent'   => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'type'    => [ 'required' => false, 'type' => 'string', 'default' => 'text' ],
				'content' => [ 'required' => true ],
			],
		] );

		// Agent status.
		register_rest_route( 'agenium/v1', '/status', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_status' ],
			'permission_callback' => '__return_true',
		] );
	}

	/**
	 * Verify incoming agent message authentication.
	 * Accepts: Bearer token matching the site's API key, or open if no API key is configured.
	 */
	public function verify_agent_auth(): bool {
		$api_key = get_option( 'agenium_api_key', '' );
		// If no API key configured, allow open access (user hasn't set up auth yet).
		if ( empty( $api_key ) ) {
			return true;
		}
		$auth = sanitize_text_field( $_SERVER['HTTP_AUTHORIZATION'] ?? '' );
		if ( str_starts_with( $auth, 'Bearer ' ) ) {
			return hash_equals( $api_key, substr( $auth, 7 ) );
		}
		return false;
	}

	public function handle_message( WP_REST_Request $request ): WP_REST_Response {
		$handler = new Agenium_Message_Handler();
		$result  = $handler->handle( $request->get_json_params() );
		return new WP_REST_Response( $result, 200 );
	}

	public function send_message( WP_REST_Request $request ): WP_REST_Response {
		$resolver = new Agenium_Resolver();
		$result   = $resolver->send(
			$request->get_param( 'agent' ),
			[
				'type'    => $request->get_param( 'type' ),
				'content' => $request->get_param( 'content' ),
			]
		);

		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( [ 'error' => $result->get_error_message() ], 502 );
		}

		return new WP_REST_Response( $result, 200 );
	}

	public function get_status( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( [
			'registered'   => (bool) get_option( 'agenium_registered', false ),
			'agent_name'   => get_option( 'agenium_agent_name', '' ),
			'agent_uri'    => get_option( 'agenium_agent_uri', '' ),
			'capabilities' => Agenium_Settings::get_capabilities(),
			'version'      => AGENIUM_AGENT_VERSION,
		], 200 );
	}
}
