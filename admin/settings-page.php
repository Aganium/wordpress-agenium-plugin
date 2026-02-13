<?php
defined( 'ABSPATH' ) || exit;

$registered = get_option( 'agenium_registered', false );
$reg_error  = get_option( 'agenium_registration_error', '' );
$agent_uri  = get_option( 'agenium_agent_uri', '' );
$active_tab = sanitize_text_field( $_GET['tab'] ?? 'general' );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Agenium Agent Settings', 'agenium-agent' ); ?></h1>

	<?php if ( $registered ) : ?>
		<div class="notice notice-success"><p>
			<?php printf(
				esc_html__( '✅ Registered as %s', 'agenium-agent' ),
				'<code>' . esc_html( $agent_uri ) . '</code>'
			); ?>
		</p></div>
	<?php elseif ( $reg_error ) : ?>
		<div class="notice notice-error"><p>
			<?php printf( esc_html__( '❌ Registration error: %s', 'agenium-agent' ), esc_html( $reg_error ) ); ?>
		</p></div>
	<?php endif; ?>

	<?php settings_errors(); ?>

	<h2 class="nav-tab-wrapper">
		<a href="?page=agenium-agent&tab=general" class="nav-tab <?php echo 'general' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'General', 'agenium-agent' ); ?>
		</a>
		<a href="?page=agenium-agent&tab=integrations" class="nav-tab <?php echo 'integrations' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'Integrations', 'agenium-agent' ); ?>
		</a>
	</h2>

	<?php if ( 'general' === $active_tab ) : ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'agenium_agent_settings' ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="agenium_api_key"><?php esc_html_e( 'API Key', 'agenium-agent' ); ?></label>
					</th>
					<td>
						<input type="text" id="agenium_api_key" name="agenium_api_key"
							value="<?php echo esc_attr( get_option( 'agenium_api_key', '' ) ); ?>"
							class="regular-text" placeholder="dom_..." />
						<p class="description"><?php esc_html_e( 'Your Agenium DNS API key (dom_<64 hex chars>).', 'agenium-agent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="agenium_agent_name"><?php esc_html_e( 'Agent Name', 'agenium-agent' ); ?></label>
					</th>
					<td>
						<input type="text" id="agenium_agent_name" name="agenium_agent_name"
							value="<?php echo esc_attr( get_option( 'agenium_agent_name', '' ) ); ?>"
							class="regular-text" placeholder="mysite.wp" />
						<p class="description"><?php esc_html_e( 'Your agent name (becomes agent://name).', 'agenium-agent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="agenium_capabilities"><?php esc_html_e( 'Capabilities', 'agenium-agent' ); ?></label>
					</th>
					<td>
						<textarea id="agenium_capabilities" name="agenium_capabilities" rows="5"
							class="large-text"><?php echo esc_textarea( get_option( 'agenium_capabilities', '' ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One capability per line (e.g., general, search, content).', 'agenium-agent' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>

		<hr />
		<h2><?php esc_html_e( 'Actions', 'agenium-agent' ); ?></h2>
		<form method="post">
			<?php wp_nonce_field( 'agenium_reregister', '_agenium_nonce' ); ?>
			<button type="submit" name="agenium_action" value="register" class="button button-secondary">
				<?php esc_html_e( 'Re-register with DNS', 'agenium-agent' ); ?>
			</button>
		</form>

		<?php
		if ( isset( $_POST['agenium_action'] ) && 'register' === $_POST['agenium_action'] ) {
			if ( wp_verify_nonce( sanitize_text_field( $_POST['_agenium_nonce'] ?? '' ), 'agenium_reregister' ) ) {
				$registrar = new Agenium_Registrar();
				if ( $registrar->register() ) {
					echo '<div class="notice notice-success"><p>' . esc_html__( 'Registration successful!', 'agenium-agent' ) . '</p></div>';
				} else {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Registration failed. Check your API key.', 'agenium-agent' ) . '</p></div>';
				}
			}
		}
		?>

	<?php elseif ( 'integrations' === $active_tab ) : ?>

		<?php
		$plugin_instance = Agenium_Agent::instance();
		$statuses        = $plugin_instance->integration_loader->get_all_statuses();
		$enabled         = get_option( 'agenium_integrations_enabled', [] );

		$labels = [
			'woocommerce'   => [ 'WooCommerce', 'Products, orders, cart, payments, stock management' ],
			'forms'         => [ 'Forms (CF7 / WPForms / Gravity Forms)', 'Form submissions, entries, event triggers' ],
			'seo'           => [ 'SEO (Yoast / Rank Math)', 'Meta titles, descriptions, keywords, SEO audit' ],
			'acf'           => [ 'Advanced Custom Fields', 'Read/write custom fields, field groups' ],
			'page-builders' => [ 'Page Builders (Elementor / WPBakery)', 'Page content structure, templates' ],
			'multilingual'  => [ 'Multilingual (WPML / Polylang)', 'Multi-language content, translation status' ],
			'community'     => [ 'Community (BuddyPress / bbPress)', 'Forums, topics, replies, activity stream' ],
		];
		?>

		<form method="post" action="options.php">
			<?php settings_fields( 'agenium_agent_settings' ); ?>

			<table class="widefat striped" style="max-width: 800px; margin-top: 20px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Integration', 'agenium-agent' ); ?></th>
						<th><?php esc_html_e( 'Status', 'agenium-agent' ); ?></th>
						<th><?php esc_html_e( 'Enabled', 'agenium-agent' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $labels as $slug => list( $name, $desc ) ) :
						$status = $statuses[ $slug ] ?? [ 'detected' => false, 'enabled' => false, 'loaded' => false ];
						$is_enabled = $status['enabled'];
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $name ); ?></strong><br>
							<span class="description"><?php echo esc_html( $desc ); ?></span>
						</td>
						<td>
							<?php if ( $status['detected'] ) : ?>
								<?php if ( $status['loaded'] ) : ?>
									<span style="color: green;">✅ <?php esc_html_e( 'Active', 'agenium-agent' ); ?></span>
								<?php else : ?>
									<span style="color: orange;">⏸ <?php esc_html_e( 'Detected (disabled)', 'agenium-agent' ); ?></span>
								<?php endif; ?>
							<?php else : ?>
								<span style="color: gray;">⬜ <?php esc_html_e( 'Not detected', 'agenium-agent' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $status['detected'] ) : ?>
								<input type="hidden" name="agenium_integrations_enabled[<?php echo esc_attr( $slug ); ?>]" value="0" />
								<input type="checkbox"
									name="agenium_integrations_enabled[<?php echo esc_attr( $slug ); ?>]"
									value="1"
									<?php checked( $is_enabled ); ?>
									<?php disabled( ! $status['detected'] ); ?> />
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="description" style="margin-top: 10px;">
				<?php esc_html_e( 'Integrations are auto-detected when the target plugin is active. Toggle them on/off as needed.', 'agenium-agent' ); ?>
			</p>

			<?php submit_button( __( 'Save Integration Settings', 'agenium-agent' ) ); ?>
		</form>

	<?php endif; ?>
</div>
