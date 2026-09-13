<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
$s       = GV_Settings::all();
$img_mb  = (int) $s['image_max_mb'];
$vid_mb  = (int) $s['video_max_mb'];
$saved   = isset( $_GET['gv_saved'] ) && $_GET['gv_saved'] === '1';
$php_max = (int) ini_get('upload_max_filesize');   // server hard limit
?>
<div class="wrap gv-admin">
	<h1>
		<span class="gv-logo">⬡</span>
		<?php esc_html_e( 'Gallery Vault — Settings', 'gallery-vault' ); ?>
	</h1>
	<hr class="wp-header-end">

	<?php if ( $saved ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'Settings saved.', 'gallery-vault' ); ?></p>
	</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'gv_save_settings', 'gv_settings_nonce' ); ?>
		<input type="hidden" name="action" value="gv_save_settings">

		<table class="form-table" role="presentation">

			<tr>
				<th scope="row">
					<label for="gv_image_max_mb"><?php esc_html_e( 'Max image size (MB)', 'gallery-vault' ); ?></label>
				</th>
				<td>
					<input type="number" id="gv_image_max_mb" name="gv_image_max_mb"
						   value="<?php echo esc_attr( $img_mb ); ?>"
						   min="1" max="<?php echo esc_attr( $php_max ); ?>"
						   class="small-text"> MB
					<p class="description">
						<?php printf(
							esc_html__( 'Maximum allowed size per image file. Your server\'s PHP limit is %d MB — you cannot exceed that.', 'gallery-vault' ),
							$php_max
						); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="gv_video_max_mb"><?php esc_html_e( 'Max video size (MB)', 'gallery-vault' ); ?></label>
				</th>
				<td>
					<input type="number" id="gv_video_max_mb" name="gv_video_max_mb"
						   value="<?php echo esc_attr( $vid_mb ); ?>"
						   min="1" max="2048"
						   class="small-text"> MB
					<p class="description">
						<?php esc_html_e( 'Maximum allowed size per video file. Note: your server\'s PHP upload_max_filesize and post_max_size must also be large enough.', 'gallery-vault' ); ?>
						<br>
						<?php printf(
							'<strong>' . esc_html__( 'Current PHP upload_max_filesize: %s', 'gallery-vault' ) . '</strong>',
							esc_html( ini_get('upload_max_filesize') )
						); ?>
					</p>
				</td>
			</tr>

		</table>

		<?php submit_button( __( 'Save Settings', 'gallery-vault' ) ); ?>
	</form>

	<hr>
	<h2><?php esc_html_e( 'Current limits in effect', 'gallery-vault' ); ?></h2>
	<table class="widefat" style="max-width:420px;">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Type', 'gallery-vault' ); ?></th>
				<th><?php esc_html_e( 'Limit', 'gallery-vault' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td>🖼 <?php esc_html_e( 'Images', 'gallery-vault' ); ?></td>
				<td><strong><?php echo esc_html( $img_mb ); ?> MB</strong></td>
			</tr>
			<tr>
				<td>🎬 <?php esc_html_e( 'Videos', 'gallery-vault' ); ?></td>
				<td><strong><?php echo esc_html( $vid_mb ); ?> MB</strong></td>
			</tr>
			<tr style="color:#6b7280;">
				<td><?php esc_html_e( 'PHP upload_max_filesize', 'gallery-vault' ); ?></td>
				<td><?php echo esc_html( ini_get('upload_max_filesize') ); ?></td>
			</tr>
			<tr style="color:#6b7280;">
				<td><?php esc_html_e( 'PHP post_max_size', 'gallery-vault' ); ?></td>
				<td><?php echo esc_html( ini_get('post_max_size') ); ?></td>
			</tr>
		</tbody>
	</table>
</div>
