<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/bug-reporter.php';

class Agenium_Resolver {

	/**
	 * Resolve an agent:// URI to its endpoint URL via DNS.
	 *
	 * @param string $agent_uri e.g. "agent://search.agenium" or "search.agenium"
	 * @return array|WP_Error Agent info or error.
	 */
	public function resolve( string $agent_uri ): array|WP_Error {
		$name = str_replace( 'agent://', '', $agent_uri );
		$name = sanitize_text_field( $name );

		$cache_key = 'agenium_resolve_' . md5( $name );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		$response = wp_remote_get( AGENIUM_DNS_SERVER . '/api/agents/resolve/' . rawurlencode( $name ), [
			'timeout' => 10,
		] );

		if ( is_wp_error( $response ) ) {
			agenium_report_bug('medium', 'connection', 'RESOLVE_TRANSPORT_FAIL', $response->get_error_message(), array('domain' => $name));
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 && is_array( $body ) ) {
			set_transient( $cache_key, $body, 5 * MINUTE_IN_SECONDS );
			return $body;
		}

		agenium_report_bug('medium', 'dns', 'RESOLVE_FAIL', $body['error'] ?? "HTTP $code", array('domain' => $name));
		return new WP_Error( 'resolve_failed', $body['error'] ?? "HTTP $code" );
	}

	/**
	 * Send a message to another agent.
	 *
	 * @param string $agent_uri Target agent URI.
	 * @param array  $message   Message payload.
	 * @return array|WP_Error Response or error.
	 */
	public function send( string $agent_uri, array $message ): array|WP_Error {
		$agent = $this->resolve( $agent_uri );

		if ( is_wp_error( $agent ) ) {
			return $agent;
		}

		$endpoint = $agent['endpoints']['message'] ?? null;

		if ( ! $endpoint ) {
			return new WP_Error( 'no_endpoint', __( 'Agent has no message endpoint.', 'agenium-agent' ) );
		}

		$message['from'] = get_option( 'agenium_agent_uri', '' );
		$message['to']   = $agent_uri;

		if ( empty( $message['id'] ) ) {
			$message['id'] = wp_generate_uuid4();
		}

		$response = wp_remote_post( $endpoint, [
			'timeout' => 30,
			'headers' => [ 'Content-Type' => 'application/json' ],
			'body'    => wp_json_encode( $message ),
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return json_decode( wp_remote_retrieve_body( $response ), true ) ?: [];
	}
}
