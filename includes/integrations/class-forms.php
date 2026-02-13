<?php
/**
 * Forms Integration (CF7, WPForms, Gravity Forms) for Agenium.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

class Agenium_Integration_Forms extends Agenium_Integration_Base {

	protected string $slug = 'forms';

	protected function init(): void {
		// CF7 submission hook.
		add_action( 'wpcf7_mail_sent', [ $this, 'on_cf7_submission' ] );
		// WPForms submission hook.
		add_action( 'wpforms_process_complete', [ $this, 'on_wpforms_submission' ], 10, 4 );
		// Gravity Forms submission hook.
		add_action( 'gform_after_submission', [ $this, 'on_gf_submission' ], 10, 2 );
	}

	public function register_routes(): void {
		// List forms.
		$this->register_route( 'list', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'list_forms' ],
			'permission_callback' => [ $this, 'permission_callback' ],
		] );

		// Submit a form.
		$this->register_route( 'submit', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'submit_form' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'form_id'  => [ 'required' => true, 'type' => 'integer' ],
				'provider' => [ 'required' => true, 'type' => 'string', 'enum' => [ 'cf7', 'wpforms', 'gravityforms' ] ],
				'fields'   => [ 'required' => true, 'type' => 'object' ],
			],
		] );

		// Read entries.
		$this->register_route( 'entries', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_entries' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'form_id'  => [ 'required' => true, 'type' => 'integer' ],
				'provider' => [ 'required' => true, 'type' => 'string' ],
				'per_page' => [ 'type' => 'integer', 'default' => 10 ],
			],
		] );
	}

	public function get_capabilities(): array {
		$caps = [ 'forms' ];
		if ( defined( 'WPCF7_VERSION' ) ) {
			$caps[] = 'forms.cf7';
		}
		if ( defined( 'WPFORMS_VERSION' ) ) {
			$caps[] = 'forms.wpforms';
		}
		if ( class_exists( 'GFForms' ) ) {
			$caps[] = 'forms.gravityforms';
		}
		return $caps;
	}

	public function get_card_info(): array {
		$providers = [];
		if ( defined( 'WPCF7_VERSION' ) ) {
			$providers[] = 'cf7';
		}
		if ( defined( 'WPFORMS_VERSION' ) ) {
			$providers[] = 'wpforms';
		}
		if ( class_exists( 'GFForms' ) ) {
			$providers[] = 'gravityforms';
		}

		return [
			'version'   => '1.0',
			'features'  => [ 'list', 'submit', 'entries', 'events' ],
			'providers' => $providers,
		];
	}

	public function get_endpoints(): array {
		return [
			'list'    => 'List available forms',
			'submit'  => 'Submit a form programmatically',
			'entries' => 'Read form entries',
		];
	}

	// --- Callbacks ---

	public function list_forms( WP_REST_Request $request ): WP_REST_Response {
		$forms = [];

		// CF7 forms.
		if ( defined( 'WPCF7_VERSION' ) ) {
			$cf7_forms = \WPCF7_ContactForm::find();
			foreach ( $cf7_forms as $form ) {
				$forms[] = [
					'id'       => $form->id(),
					'title'    => $form->title(),
					'provider' => 'cf7',
				];
			}
		}

		// WPForms.
		if ( defined( 'WPFORMS_VERSION' ) && function_exists( 'wpforms' ) ) {
			$wpforms = wpforms()->form->get( '', [ 'posts_per_page' => 100 ] );
			if ( $wpforms ) {
				foreach ( $wpforms as $form ) {
					$forms[] = [
						'id'       => $form->ID,
						'title'    => $form->post_title,
						'provider' => 'wpforms',
					];
				}
			}
		}

		// Gravity Forms.
		if ( class_exists( 'GFAPI' ) ) {
			$gf_forms = \GFAPI::get_forms();
			foreach ( $gf_forms as $form ) {
				$forms[] = [
					'id'       => $form['id'],
					'title'    => $form['title'],
					'provider' => 'gravityforms',
				];
			}
		}

		return new WP_REST_Response( [ 'forms' => $forms ], 200 );
	}

	public function submit_form( WP_REST_Request $request ): WP_REST_Response {
		$provider = $request->get_param( 'provider' );
		$form_id  = $request->get_param( 'form_id' );
		$fields   = $request->get_param( 'fields' );

		switch ( $provider ) {
			case 'cf7':
				return $this->submit_cf7( $form_id, $fields );
			case 'wpforms':
				return $this->submit_wpforms( $form_id, $fields );
			case 'gravityforms':
				return $this->submit_gravityforms( $form_id, $fields );
			default:
				return new WP_REST_Response( [ 'error' => 'Unknown form provider.' ], 400 );
		}
	}

	public function get_entries( WP_REST_Request $request ): WP_REST_Response {
		$provider = $request->get_param( 'provider' );
		$form_id  = $request->get_param( 'form_id' );
		$per_page = $request->get_param( 'per_page' );

		switch ( $provider ) {
			case 'gravityforms':
				if ( class_exists( 'GFAPI' ) ) {
					$entries = \GFAPI::get_entries( $form_id, [], null, [ 'offset' => 0, 'page_size' => $per_page ] );
					return new WP_REST_Response( [ 'entries' => $entries ], 200 );
				}
				break;

			case 'wpforms':
				if ( function_exists( 'wpforms' ) ) {
					$entries = wpforms()->entry->get_entries( [ 'form_id' => $form_id, 'number' => $per_page ] );
					return new WP_REST_Response( [ 'entries' => $entries ], 200 );
				}
				break;

			case 'cf7':
				// CF7 doesn't store entries natively; requires Flamingo plugin.
				if ( class_exists( 'Flamingo_Inbound_Message' ) ) {
					$messages = \Flamingo_Inbound_Message::find( [ 'channel' => 'contact-form-7', 'posts_per_page' => $per_page ] );
					$entries  = [];
					foreach ( $messages as $msg ) {
						$entries[] = [
							'id'      => $msg->id(),
							'subject' => $msg->subject,
							'fields'  => $msg->fields,
							'date'    => $msg->date,
						];
					}
					return new WP_REST_Response( [ 'entries' => $entries ], 200 );
				}
				return new WP_REST_Response( [ 'error' => 'CF7 entry storage requires the Flamingo plugin.' ], 400 );
		}

		return new WP_REST_Response( [ 'error' => 'Provider not available.' ], 400 );
	}

	// --- Form submission helpers ---

	private function submit_cf7( int $form_id, array $fields ): WP_REST_Response {
		$form = \WPCF7_ContactForm::get_instance( $form_id );
		if ( ! $form ) {
			return new WP_REST_Response( [ 'error' => 'CF7 form not found.' ], 404 );
		}

		$submission_data = [];
		foreach ( $fields as $key => $value ) {
			$submission_data[ $key ] = sanitize_text_field( $value );
		}

		// Use CF7 submission API.
		$_POST = array_merge( $_POST, $submission_data );
		$_POST['_wpcf7']              = $form_id;
		$_POST['_wpcf7_version']      = WPCF7_VERSION;
		$_POST['_wpcf7_unit_tag']     = 'wpcf7-agenium-' . $form_id;
		$_POST['_wpcf7_locale']       = get_locale();
		$_POST['_wpcf7_is_ajax_call'] = '1';

		$result = $form->submit();

		return new WP_REST_Response( [
			'status'  => $result['status'] ?? 'submitted',
			'message' => $result['message'] ?? 'Form submitted via agent.',
		], 200 );
	}

	private function submit_wpforms( int $form_id, array $fields ): WP_REST_Response {
		if ( ! function_exists( 'wpforms' ) ) {
			return new WP_REST_Response( [ 'error' => 'WPForms not available.' ], 400 );
		}

		$entry_data = [
			'id'     => $form_id,
			'fields' => $fields,
		];

		// Use WPForms process API.
		do_action( 'wpforms_process_entry_save', $entry_data, [], $form_id, [] );

		return new WP_REST_Response( [ 'status' => 'submitted', 'form_id' => $form_id ], 200 );
	}

	private function submit_gravityforms( int $form_id, array $fields ): WP_REST_Response {
		if ( ! class_exists( 'GFAPI' ) ) {
			return new WP_REST_Response( [ 'error' => 'Gravity Forms not available.' ], 400 );
		}

		$entry = array_merge( [ 'form_id' => $form_id ], $fields );
		$result = \GFAPI::add_entry( $entry );

		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( [ 'error' => $result->get_error_message() ], 400 );
		}

		return new WP_REST_Response( [ 'status' => 'submitted', 'entry_id' => $result ], 201 );
	}

	// --- Event handlers ---

	public function on_cf7_submission( $form ): void {
		$submission = \WPCF7_Submission::get_instance();
		if ( $submission ) {
			$this->fire_agent_event( 'submission', [
				'provider' => 'cf7',
				'form_id'  => $form->id(),
				'title'    => $form->title(),
				'data'     => $submission->get_posted_data(),
			] );
		}
	}

	public function on_wpforms_submission( $fields, $entry, $form_data, $entry_id ): void {
		$this->fire_agent_event( 'submission', [
			'provider' => 'wpforms',
			'form_id'  => $form_data['id'] ?? 0,
			'title'    => $form_data['settings']['form_title'] ?? '',
			'data'     => $fields,
			'entry_id' => $entry_id,
		] );
	}

	public function on_gf_submission( $entry, $form ): void {
		$this->fire_agent_event( 'submission', [
			'provider' => 'gravityforms',
			'form_id'  => $form['id'],
			'title'    => $form['title'],
			'data'     => $entry,
		] );
	}
}
