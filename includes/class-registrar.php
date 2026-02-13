<?php
defined( 'ABSPATH' ) || exit;

class Agenium_Registrar {

	/**
	 * Register this site as an agent:// endpoint with the DNS server.
	 */
	public function register(): bool {
		$api_key    = get_option( 'agenium_api_key', '' );
		$agent_name = get_option( 'agenium_agent_name', '' );

		if ( empty( $api_key ) || empty( $agent_name ) ) {
			return false;
		}

		$payload = [
			'name'         => sanitize_text_field( $agent_name ),
			'url'          => home_url(),
			'capabilities' => Agenium_Settings::get_capabilities(),
			'provider'     => 'wordpress',
			'version'      => AGENIUM_AGENT_VERSION,
			'endpoints'    => [
				'agent_card' => home_url( '/.well-known/agent.json' ),
				'message'    => rest_url( 'agenium/v1/message' ),
			],
		];

		$response = wp_remote_post( AGENIUM_DNS_SERVER . '/api/agents/register', [
			'timeout' => 15,
			'headers' => [
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
			],
			'body'    => wp_json_encode( $payload ),
		] );

		if ( is_wp_error( $response ) ) {
			update_option( 'agenium_registration_error', $response->get_error_message() );
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 ) {
			update_option( 'agenium_registered', true );
			update_option( 'agenium_agent_uri', $body['uri'] ?? 'agent://' . $agent_name );
			delete_option( 'agenium_registration_error' );
			return true;
		}

		update_option( 'agenium_registration_error', $body['error'] ?? "HTTP $code" );
		return false;
	}

	/**
	 * Unregister from DNS.
	 */
	public function unregister(): bool {
		$api_key    = get_option( 'agenium_api_key', '' );
		$agent_name = get_option( 'agenium_agent_name', '' );

		if ( empty( $api_key ) || empty( $agent_name ) ) {
			return false;
		}

		$response = wp_remote_request( AGENIUM_DNS_SERVER . '/api/agents/unregister', [
			'method'  => 'DELETE',
			'timeout' => 15,
			'headers' => [
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
			],
			'body'    => wp_json_encode( [ 'name' => $agent_name ] ),
		] );

		if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) < 300 ) {
			delete_option( 'agenium_registered' );
			delete_option( 'agenium_agent_uri' );
			return true;
		}

		return false;
	}
}
