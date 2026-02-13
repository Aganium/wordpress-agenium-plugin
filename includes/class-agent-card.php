<?php
defined( 'ABSPATH' ) || exit;

class Agenium_Agent_Card {

	public function __construct() {
		add_action( 'init', [ $this, 'add_rewrite_rule' ] );
		add_action( 'template_redirect', [ $this, 'serve_agent_card' ] );
	}

	public function add_rewrite_rule(): void {
		add_rewrite_rule( '^\.well-known/agent\.json$', 'index.php?agenium_agent_card=1', 'top' );
		add_rewrite_tag( '%agenium_agent_card%', '1' );
	}

	public function serve_agent_card(): void {
		if ( ! get_query_var( 'agenium_agent_card' ) ) {
			return;
		}

		$agent_name   = get_option( 'agenium_agent_name', wp_parse_url( home_url(), PHP_URL_HOST ) );
		$capabilities = Agenium_Settings::get_capabilities();

		$card = [
			'name'         => $agent_name,
			'uri'          => get_option( 'agenium_agent_uri', 'agent://' . $agent_name ),
			'description'  => get_bloginfo( 'description' ),
			'url'          => home_url(),
			'provider'     => 'wordpress',
			'version'      => AGENIUM_AGENT_VERSION,
			'capabilities' => $capabilities,
			'endpoints'    => [
				'message' => rest_url( 'agenium/v1/message' ),
			],
			'authentication' => [
				'type'   => 'bearer',
				'header' => 'Authorization',
			],
		];

		/**
		 * Filter the Agent Card before serving.
		 *
		 * @param array $card The agent card data.
		 */
		$card = apply_filters( 'agenium_agent_card', $card );

		wp_send_json( $card, 200 );
	}
}
