<?php
/**
 * Advanced Custom Fields (ACF) Integration for Agenium.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

class Agenium_Integration_ACF extends Agenium_Integration_Base {

	protected string $slug = 'acf';

	protected function init(): void {}

	public function register_routes(): void {
		// Get field groups.
		$this->register_route( 'field-groups', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_field_groups' ],
			'permission_callback' => [ $this, 'permission_callback' ],
		] );

		// Get fields for a post.
		$this->register_route( 'fields', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_fields' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'post_id' => [ 'required' => true, 'type' => 'integer' ],
			],
		] );

		// Update a field.
		$this->register_route( 'fields', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'update_field' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'post_id'    => [ 'required' => true, 'type' => 'integer' ],
				'field_name' => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'value'      => [ 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
			],
		] );
	}

	public function get_capabilities(): array {
		return [ 'acf' ];
	}

	public function get_card_info(): array {
		return [
			'version'  => defined( 'ACF_VERSION' ) ? ACF_VERSION : 'unknown',
			'features' => [ 'field-groups', 'read', 'write' ],
		];
	}

	public function get_endpoints(): array {
		return [
			'field-groups' => 'List ACF field groups',
			'fields'       => 'Read/write custom fields',
		];
	}

	public function get_field_groups( WP_REST_Request $request ): WP_REST_Response {
		if ( ! function_exists( 'acf_get_field_groups' ) ) {
			return new WP_REST_Response( [ 'error' => 'ACF not available.' ], 400 );
		}

		$groups = acf_get_field_groups();
		$result = [];

		foreach ( $groups as $group ) {
			$fields     = acf_get_fields( $group['key'] );
			$field_list = [];

			if ( $fields ) {
				foreach ( $fields as $field ) {
					$field_list[] = [
						'key'   => $field['key'],
						'name'  => $field['name'],
						'label' => $field['label'],
						'type'  => $field['type'],
					];
				}
			}

			$result[] = [
				'key'      => $group['key'],
				'title'    => $group['title'],
				'active'   => $group['active'],
				'location' => $group['location'],
				'fields'   => $field_list,
			];
		}

		return new WP_REST_Response( [ 'field_groups' => $result ], 200 );
	}

	public function get_fields( WP_REST_Request $request ): WP_REST_Response {
		$post_id = $request->get_param( 'post_id' );

		if ( ! get_post( $post_id ) ) {
			return new WP_REST_Response( [ 'error' => 'Post not found.' ], 404 );
		}

		if ( ! function_exists( 'get_fields' ) ) {
			return new WP_REST_Response( [ 'error' => 'ACF not available.' ], 400 );
		}

		$fields = get_fields( $post_id );

		return new WP_REST_Response( [
			'post_id' => $post_id,
			'fields'  => $fields ?: [],
		], 200 );
	}

	public function update_field( WP_REST_Request $request ): WP_REST_Response {
		$post_id    = $request->get_param( 'post_id' );
		$field_name = $request->get_param( 'field_name' );
		$value      = $request->get_param( 'value' );

		if ( ! get_post( $post_id ) ) {
			return new WP_REST_Response( [ 'error' => 'Post not found.' ], 404 );
		}

		if ( ! function_exists( 'update_field' ) ) {
			return new WP_REST_Response( [ 'error' => 'ACF not available.' ], 400 );
		}

		$result = update_field( $field_name, $value, $post_id );

		return new WP_REST_Response( [
			'updated'    => (bool) $result,
			'post_id'    => $post_id,
			'field_name' => $field_name,
		], 200 );
	}
}
