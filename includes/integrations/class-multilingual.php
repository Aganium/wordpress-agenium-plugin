<?php
/**
 * Multilingual Integration (WPML, Polylang) for Agenium.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

class Agenium_Integration_Multilingual extends Agenium_Integration_Base {

	protected string $slug = 'multilingual';

	protected function init(): void {}

	public function register_routes(): void {
		// Get available languages.
		$this->register_route( 'languages', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_languages' ],
			'permission_callback' => [ $this, 'permission_callback' ],
		] );

		// Get content in a specific language.
		$this->register_route( 'content', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_content' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'post_id'  => [ 'required' => true, 'type' => 'integer' ],
				'language' => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
			],
		] );

		// Translation status.
		$this->register_route( 'status', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_translation_status' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'post_id' => [ 'required' => true, 'type' => 'integer' ],
			],
		] );
	}

	public function get_capabilities(): array {
		return [ 'multilingual' ];
	}

	public function get_card_info(): array {
		$provider = defined( 'ICL_SITEPRESS_VERSION' ) ? 'wpml' : 'polylang';
		return [
			'version'  => defined( 'ICL_SITEPRESS_VERSION' ) ? ICL_SITEPRESS_VERSION : ( defined( 'POLYLANG_VERSION' ) ? POLYLANG_VERSION : 'unknown' ),
			'features' => [ 'languages', 'content', 'translation-status' ],
			'provider' => $provider,
		];
	}

	public function get_endpoints(): array {
		return [
			'languages' => 'List available languages',
			'content'   => 'Get content in a specific language',
			'status'    => 'Check translation status',
		];
	}

	public function get_languages( WP_REST_Request $request ): WP_REST_Response {
		$languages = [];

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$wpml_languages = apply_filters( 'wpml_active_languages', null );
			if ( $wpml_languages ) {
				foreach ( $wpml_languages as $lang ) {
					$languages[] = [
						'code'         => $lang['code'],
						'name'         => $lang['translated_name'],
						'native_name'  => $lang['native_name'],
						'default'      => (bool) $lang['active'],
						'url'          => $lang['url'],
					];
				}
			}
		} elseif ( function_exists( 'pll_languages_list' ) ) {
			$pll_langs = pll_languages_list( [ 'fields' => [] ] );
			foreach ( $pll_langs as $lang ) {
				$languages[] = [
					'code'        => $lang->slug,
					'name'        => $lang->name,
					'locale'      => $lang->locale,
					'default'     => pll_default_language() === $lang->slug,
					'url'         => $lang->home_url,
				];
			}
		}

		return new WP_REST_Response( [ 'languages' => $languages ], 200 );
	}

	public function get_content( WP_REST_Request $request ): WP_REST_Response {
		$post_id  = $request->get_param( 'post_id' );
		$language = $request->get_param( 'language' );

		$translated_id = null;

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$translated_id = apply_filters( 'wpml_object_id', $post_id, get_post_type( $post_id ), false, $language );
		} elseif ( function_exists( 'pll_get_post' ) ) {
			$translated_id = pll_get_post( $post_id, $language );
		}

		if ( ! $translated_id ) {
			return new WP_REST_Response( [ 'error' => 'Translation not found for language: ' . $language ], 404 );
		}

		$post = get_post( $translated_id );
		if ( ! $post ) {
			return new WP_REST_Response( [ 'error' => 'Translated post not found.' ], 404 );
		}

		return new WP_REST_Response( [
			'post_id'       => $translated_id,
			'original_id'   => $post_id,
			'language'      => $language,
			'title'         => $post->post_title,
			'content'       => $post->post_content,
			'excerpt'       => $post->post_excerpt,
			'permalink'     => get_permalink( $translated_id ),
		], 200 );
	}

	public function get_translation_status( WP_REST_Request $request ): WP_REST_Response {
		$post_id      = $request->get_param( 'post_id' );
		$translations = [];

		if ( ! get_post( $post_id ) ) {
			return new WP_REST_Response( [ 'error' => 'Post not found.' ], 404 );
		}

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$trid         = apply_filters( 'wpml_element_trid', null, $post_id );
			$all_translations = apply_filters( 'wpml_get_element_translations', null, $trid );

			if ( $all_translations ) {
				foreach ( $all_translations as $lang => $info ) {
					$translations[ $lang ] = [
						'post_id'    => $info->element_id,
						'status'     => $info->status ?? 'unknown',
						'translated' => true,
					];
				}
			}
		} elseif ( function_exists( 'pll_get_post_translations' ) ) {
			$pll_translations = pll_get_post_translations( $post_id );
			$all_langs        = pll_languages_list();

			foreach ( $all_langs as $lang ) {
				$translations[ $lang ] = [
					'post_id'    => $pll_translations[ $lang ] ?? null,
					'translated' => isset( $pll_translations[ $lang ] ),
				];
			}
		}

		return new WP_REST_Response( [
			'post_id'      => $post_id,
			'translations' => $translations,
		], 200 );
	}
}
