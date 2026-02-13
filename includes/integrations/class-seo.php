<?php
/**
 * SEO Integration (Yoast SEO, Rank Math) for Agenium.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

class Agenium_Integration_SEO extends Agenium_Integration_Base {

	protected string $slug = 'seo';

	protected function init(): void {}

	public function register_routes(): void {
		// Get SEO data for a post/page.
		$this->register_route( 'get', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_seo_data' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'post_id' => [ 'required' => true, 'type' => 'integer' ],
			],
		] );

		// Update SEO fields.
		$this->register_route( 'update', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'update_seo_data' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'post_id'          => [ 'required' => true, 'type' => 'integer' ],
				'meta_title'       => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'meta_description' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'focus_keyword'    => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
			],
		] );

		// SEO audit.
		$this->register_route( 'audit', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'seo_audit' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'post_id' => [ 'type' => 'integer' ],
				'url'     => [ 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ],
			],
		] );
	}

	public function get_capabilities(): array {
		return [ 'seo' ];
	}

	public function get_card_info(): array {
		$provider = 'unknown';
		if ( defined( 'WPSEO_VERSION' ) ) {
			$provider = 'yoast';
		} elseif ( class_exists( 'RankMath' ) ) {
			$provider = 'rankmath';
		}

		return [
			'version'  => defined( 'WPSEO_VERSION' ) ? WPSEO_VERSION : '1.0',
			'features' => [ 'query', 'update', 'audit' ],
			'provider' => $provider,
		];
	}

	public function get_endpoints(): array {
		return [
			'get'    => 'Get SEO data for a post',
			'update' => 'Update SEO fields',
			'audit'  => 'Run an SEO audit',
		];
	}

	// --- Callbacks ---

	public function get_seo_data( WP_REST_Request $request ): WP_REST_Response {
		$post_id = $request->get_param( 'post_id' );
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return new WP_REST_Response( [ 'error' => 'Post not found.' ], 404 );
		}

		$data = [ 'post_id' => $post_id, 'title' => $post->post_title ];

		if ( defined( 'WPSEO_VERSION' ) ) {
			$data['meta_title']       = get_post_meta( $post_id, '_yoast_wpseo_title', true );
			$data['meta_description'] = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
			$data['focus_keyword']    = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
			$data['seo_score']        = get_post_meta( $post_id, '_yoast_wpseo_linkdex', true );
			$data['readability_score'] = get_post_meta( $post_id, '_yoast_wpseo_content_score', true );
			$data['canonical']        = get_post_meta( $post_id, '_yoast_wpseo_canonical', true );
			$data['provider']         = 'yoast';
		} elseif ( class_exists( 'RankMath' ) ) {
			$data['meta_title']       = get_post_meta( $post_id, 'rank_math_title', true );
			$data['meta_description'] = get_post_meta( $post_id, 'rank_math_description', true );
			$data['focus_keyword']    = get_post_meta( $post_id, 'rank_math_focus_keyword', true );
			$data['seo_score']        = get_post_meta( $post_id, 'rank_math_seo_score', true );
			$data['canonical']        = get_post_meta( $post_id, 'rank_math_canonical_url', true );
			$data['provider']         = 'rankmath';
		}

		return new WP_REST_Response( [ 'seo' => $data ], 200 );
	}

	public function update_seo_data( WP_REST_Request $request ): WP_REST_Response {
		$post_id = $request->get_param( 'post_id' );

		if ( ! get_post( $post_id ) ) {
			return new WP_REST_Response( [ 'error' => 'Post not found.' ], 404 );
		}

		$updated = [];

		if ( defined( 'WPSEO_VERSION' ) ) {
			$map = [
				'meta_title'       => '_yoast_wpseo_title',
				'meta_description' => '_yoast_wpseo_metadesc',
				'focus_keyword'    => '_yoast_wpseo_focuskw',
			];
			foreach ( $map as $param => $meta_key ) {
				$value = $request->get_param( $param );
				if ( null !== $value ) {
					update_post_meta( $post_id, $meta_key, $value );
					$updated[ $param ] = $value;
				}
			}
		} elseif ( class_exists( 'RankMath' ) ) {
			$map = [
				'meta_title'       => 'rank_math_title',
				'meta_description' => 'rank_math_description',
				'focus_keyword'    => 'rank_math_focus_keyword',
			];
			foreach ( $map as $param => $meta_key ) {
				$value = $request->get_param( $param );
				if ( null !== $value ) {
					update_post_meta( $post_id, $meta_key, $value );
					$updated[ $param ] = $value;
				}
			}
		}

		return new WP_REST_Response( [ 'updated' => $updated ], 200 );
	}

	public function seo_audit( WP_REST_Request $request ): WP_REST_Response {
		$post_id = $request->get_param( 'post_id' );
		$issues  = [];

		if ( ! $post_id ) {
			// Site-wide audit: check recent posts.
			$posts = get_posts( [ 'posts_per_page' => 20, 'post_status' => 'publish' ] );
			foreach ( $posts as $post ) {
				$post_issues = $this->audit_post( $post->ID );
				if ( ! empty( $post_issues ) ) {
					$issues[] = [
						'post_id' => $post->ID,
						'title'   => $post->post_title,
						'url'     => get_permalink( $post->ID ),
						'issues'  => $post_issues,
					];
				}
			}
		} else {
			$post_issues = $this->audit_post( $post_id );
			$post        = get_post( $post_id );
			$issues[]    = [
				'post_id' => $post_id,
				'title'   => $post ? $post->post_title : '',
				'url'     => get_permalink( $post_id ),
				'issues'  => $post_issues,
			];
		}

		return new WP_REST_Response( [ 'audit' => $issues ], 200 );
	}

	private function audit_post( int $post_id ): array {
		$issues = [];
		$post   = get_post( $post_id );

		if ( ! $post ) {
			return [ 'Post not found.' ];
		}

		// Check meta title.
		$meta_title = defined( 'WPSEO_VERSION' )
			? get_post_meta( $post_id, '_yoast_wpseo_title', true )
			: get_post_meta( $post_id, 'rank_math_title', true );

		if ( empty( $meta_title ) ) {
			$issues[] = 'Missing SEO meta title.';
		} elseif ( mb_strlen( $meta_title ) > 60 ) {
			$issues[] = 'SEO title too long (>60 chars).';
		}

		// Check meta description.
		$meta_desc = defined( 'WPSEO_VERSION' )
			? get_post_meta( $post_id, '_yoast_wpseo_metadesc', true )
			: get_post_meta( $post_id, 'rank_math_description', true );

		if ( empty( $meta_desc ) ) {
			$issues[] = 'Missing meta description.';
		} elseif ( mb_strlen( $meta_desc ) > 160 ) {
			$issues[] = 'Meta description too long (>160 chars).';
		}

		// Check focus keyword.
		$keyword = defined( 'WPSEO_VERSION' )
			? get_post_meta( $post_id, '_yoast_wpseo_focuskw', true )
			: get_post_meta( $post_id, 'rank_math_focus_keyword', true );

		if ( empty( $keyword ) ) {
			$issues[] = 'No focus keyword set.';
		}

		// Check content length.
		$content = wp_strip_all_tags( $post->post_content );
		$word_count = str_word_count( $content );
		if ( $word_count < 300 ) {
			$issues[] = "Content too short ({$word_count} words, recommended 300+).";
		}

		// Check images without alt text.
		preg_match_all( '/<img[^>]*>/i', $post->post_content, $images );
		foreach ( $images[0] as $img ) {
			if ( ! preg_match( '/alt\s*=\s*["\'][^"\']+["\']/i', $img ) ) {
				$issues[] = 'Image found without alt text.';
				break;
			}
		}

		return $issues;
	}
}
