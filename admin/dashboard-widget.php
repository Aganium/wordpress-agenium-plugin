<?php
defined( 'ABSPATH' ) || exit;

$registered = get_option( 'agenium_registered', false );
$agent_uri  = get_option( 'agenium_agent_uri', '' );
$agent_name = get_option( 'agenium_agent_name', '' );
$messages   = get_option( 'agenium_messages_log', [] );
$recent     = array_slice( array_reverse( $messages ), 0, 5 );
?>

<div class="agenium-dashboard-widget">
	<p>
		<strong><?php esc_html_e( 'Status:', 'agenium-agent' ); ?></strong>
		<?php if ( $registered ) : ?>
			<span style="color:green;">● <?php esc_html_e( 'Registered', 'agenium-agent' ); ?></span>
		<?php else : ?>
			<span style="color:red;">● <?php esc_html_e( 'Not registered', 'agenium-agent' ); ?></span>
		<?php endif; ?>
	</p>

	<?php if ( $agent_uri ) : ?>
		<p><strong><?php esc_html_e( 'URI:', 'agenium-agent' ); ?></strong> <code><?php echo esc_html( $agent_uri ); ?></code></p>
	<?php endif; ?>

	<p>
		<strong><?php esc_html_e( 'Total messages:', 'agenium-agent' ); ?></strong>
		<?php echo esc_html( count( $messages ) ); ?>
	</p>

	<?php if ( ! empty( $recent ) ) : ?>
		<h4><?php esc_html_e( 'Recent Messages', 'agenium-agent' ); ?></h4>
		<table class="widefat striped" style="margin-top:8px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Time', 'agenium-agent' ); ?></th>
					<th><?php esc_html_e( 'From', 'agenium-agent' ); ?></th>
					<th><?php esc_html_e( 'Type', 'agenium-agent' ); ?></th>
					<th><?php esc_html_e( 'Content', 'agenium-agent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $recent as $msg ) : ?>
					<tr>
						<td><?php echo esc_html( $msg['time'] ?? '' ); ?></td>
						<td><code><?php echo esc_html( $msg['from'] ?? '?' ); ?></code></td>
						<td><?php echo esc_html( $msg['type'] ?? 'text' ); ?></td>
						<td><?php echo esc_html( mb_substr( $msg['content'] ?? '', 0, 80 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<p style="margin-top:12px;">
		<a href="<?php echo esc_url( admin_url( 'options-general.php?page=agenium-agent' ) ); ?>" class="button button-small">
			<?php esc_html_e( 'Settings', 'agenium-agent' ); ?>
		</a>
	</p>
</div>
