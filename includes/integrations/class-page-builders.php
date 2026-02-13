<?php
/**
 * Page Builders Integration (Elementor, WPBakery) for Agenium.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

class Agenium_Integration_Page_Builders extends Agenium_Integration_Base {

	protected string $slug = 'page-builders';

	protected function init(): void {}

	public function register_routes(): void {
		// Get page content/structure.
		$this->register_route( 'content', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_content' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'post_id' => [ 'required' => true, 'type' => 'integer' ],
			],
		] );

		// List templates.
		$this->register_route( 'templates', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_templates' ],
			'permission_callback' => [ $this, 'permission_callback' ],
		] );
	}

	public function get_capabilities(): array {
		$caps = [ 'page-builders' ];
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$caps[] = 'page-builders.elementor';
		}
		if ( defined( 'WPB_VC_VERSION' ) ) {
			$caps[] = 'page-builders.wpbakery';
		}
		return $caps;
	}

	public function get_card_info(): array {
		$provider = defined( 'ELEMENTOR_VERSION' ) ? 'elementor' : 'wpbakery';
		return [
			'version'  => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : ( defined( 'WPB_VC_VERSION' ) ? WPB_VC_VERSION : 'unknown' ),
			'features' => [ 'content', 'templates' ],
			'provider' => $provider,
		];
	}

	public function get_endpoints(): array {
		return [
			'content'   => 'Get page builder content structure',
			'templates' => 'List available templates',
		];
	}

	public function get_content( WP_REST_Request $request ): WP_REST_Response {
		$post_id = $request->get_param( 'post_id' );
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return new WP_REST_Response( [ 'error' => 'Post not found.' ], 404 );
		}

		$data = [
			'post_id' => $post_id,
			'title'   => $post->post_title,
		];

		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$document = \Elementor\Plugin::$instance->documents->get( $post_id );
			if ( $document && $document->is_built_with_elementor() ) {
				$elements = get_post_meta( $post_id, '_elementor_data', true );
				$data['builder']  = 'elementor';
				$data['elements'] = $elements ? json_decode( $elements, true ) : [];
				$data['settings'] = get_post_meta( $post_id, '_elementor_page_settings', true ) ?: [];
			} else {
				$data['builder'] = 'none';
				$data['content'] = $post->post_content;
			}
		} elseif ( defined( 'WPB_VC_VERSION' ) ) {
			$data['builder']    = 'wpbakery';
			$data['shortcodes'] = $post->post_content;
			// Parse shortcode structure.
			preg_match_all( '/\[(\w+)[^\]]*\]/', $post->post_content, $matches );
			$data['elements'] = array_unique( $matches[1] ?? [] );
		}

		return new WP_REST_Response( [ 'page' => $data ], 200 );
	}

	public function get_templates( WP_REST_Request $request ): WP_REST_Response {
		$templates = [];

		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$template_posts = get_posts( [
				'post_type'      => 'elementor_library',
				'posts_per_page' => 100,
				'post_status'    => 'publish',
			] );

			foreach ( $template_posts as $tpl ) {
				$templates[] = [
					'id'       => $tpl->ID,
					'title'    => $tpl->post_title,
					'type'     => get_post_meta( $tpl->ID, '_elementor_template_type', true ),
					'builder'  => 'elementor',
					'date'     => $tpl->post_date,
				];
			}
		}

		if ( defined( 'WPB_VC_VERSION' ) ) {
			$vc_templates = get_posts( [
				'post_type'      => 'vc_grid_item',
				'posts_per_page' => 100,
				'post_status'    => 'publish',
			] );

			foreach ( $vc_templates as $tpl ) {
				$templates[] = [
					'id'      => $tpl->ID,
					'title'   => $tpl->post_title,
					'builder' => 'wpbakery',
					'date'    => $tpl->post_date,
				];
			}
		}

		return new WP_REST_Response( [ 'templates' => $templates ], 200 );
	}
}
