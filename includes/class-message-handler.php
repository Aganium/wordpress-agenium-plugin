<?php
defined( 'ABSPATH' ) || exit;

class Agenium_Message_Handler {

	/**
	 * Process an incoming agent:// message.
	 *
	 * @param array $message {
	 *     @type string $from    Sender agent URI.
	 *     @type string $to      Recipient agent URI.
	 *     @type string $type    Message type (text, task, query, etc).
	 *     @type mixed  $content Message content.
	 *     @type string $id      Message ID.
	 * }
	 * @return array Response payload.
	 */
	public function handle( array $message ): array {
		$message = wp_parse_args( $message, [
			'from'    => '',
			'to'      => '',
			'type'    => 'text',
			'content' => '',
			'id'      => wp_generate_uuid4(),
		] );

		// Log the message.
		$this->log_message( $message );

		/**
		 * Fires when an agent message is received.
		 *
		 * Other plugins can hook here to handle messages.
		 *
		 * @param array $message The incoming message.
		 */
		do_action( 'agenium_message_received', $message );

		/**
		 * Filter the response to an agent message.
		 *
		 * @param array|null $response Response payload or null for default.
		 * @param array      $message  The incoming message.
		 */
		$response = apply_filters( 'agenium_message_response', null, $message );

		if ( null !== $response ) {
			return $response;
		}

		// Default response.
		return [
			'status'  => 'received',
			'id'      => $message['id'],
			'from'    => get_option( 'agenium_agent_uri', '' ),
			'message' => __( 'Message received. No handler configured.', 'agenium-agent' ),
		];
	}

	/**
	 * Log message to the database option (last 100).
	 */
	private function log_message( array $message ): void {
		$log   = get_option( 'agenium_messages_log', [] );
		$log[] = [
			'time'    => current_time( 'mysql' ),
			'from'    => sanitize_text_field( $message['from'] ),
			'type'    => sanitize_text_field( $message['type'] ),
			'content' => mb_substr( wp_kses_post( is_string( $message['content'] ) ? $message['content'] : wp_json_encode( $message['content'] ) ), 0, 500 ),
			'id'      => sanitize_text_field( $message['id'] ),
		];

		// Keep last 100.
		if ( count( $log ) > 100 ) {
			$log = array_slice( $log, -100 );
		}

		update_option( 'agenium_messages_log', $log, false );
	}
}
