<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap gv-admin">
	<h1 class="wp-heading-inline">
		<span class="gv-logo">⬡</span>
		<?php esc_html_e( 'Gallery Vault', 'gallery-vault' ); ?>
	</h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=gallery-vault-new' ) ); ?>" class="page-title-action">
		<?php esc_html_e( '+ New Gallery', 'gallery-vault' ); ?>
	</a>
	<hr class="wp-header-end">

	<?php if ( empty( $galleries ) ) : ?>
		<div class="gv-empty-state">
			<div class="gv-empty-icon">🖼️</div>
			<h2><?php esc_html_e( 'No galleries yet', 'gallery-vault' ); ?></h2>
			<p><?php esc_html_e( 'Upload your first gallery to get a shareable link.', 'gallery-vault' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=gallery-vault-new' ) ); ?>" class="button button-primary button-hero">
				<?php esc_html_e( 'Create Gallery', 'gallery-vault' ); ?>
			</a>
		</div>
	<?php else : ?>
		<div class="gv-stats-bar">
			<span class="gv-stat">
				<strong><?php echo esc_html( $total ); ?></strong>
				<?php esc_html_e( 'galleries', 'gallery-vault' ); ?>
			</span>
		</div>

		<table class="wp-list-table widefat fixed striped gv-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Gallery', 'gallery-vault' ); ?></th>
					<th><?php esc_html_e( 'Slug / Folder', 'gallery-vault' ); ?></th>
					<th><?php esc_html_e( 'Images', 'gallery-vault' ); ?></th>
					<th><?php esc_html_e( 'Shared Link', 'gallery-vault' ); ?></th>
					<th><?php esc_html_e( 'Created', 'gallery-vault' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'gallery-vault' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $galleries as $g ) :
					$share_url  = home_url( '/g/' . $g->share_token );
					$detail_url = admin_url( 'admin.php?page=gallery-vault&gv_gallery=' . $g->id );
				?>
				<tr data-gallery-id="<?php echo esc_attr( $g->id ); ?>">
					<td>
						<strong>
							<a href="<?php echo esc_url( $detail_url ); ?>">
								<?php echo ! empty( $g->title ) ? esc_html( $g->title ) : esc_html__( '(Untitled)', 'gallery-vault' ); ?>
							</a>
						</strong>
					</td>
					<td><code class="gv-slug"><?php echo esc_html( $g->slug ); ?></code></td>
					<td>
						<span class="gv-badge"><?php echo esc_html( $g->image_count ); ?></span>
					</td>
					<td>
						<div class="gv-share-cell">
							<code class="gv-token-display"><?php echo esc_html( $share_url ); ?></code>
							<button class="gv-copy-btn button button-small" data-url="<?php echo esc_attr( $share_url ); ?>">
								📋 <?php esc_html_e( 'Copy', 'gallery-vault' ); ?>
							</button>
						</div>
					</td>
					<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $g->created_at ) ) ); ?></td>
					<td class="gv-actions">
						<a href="<?php echo esc_url( $detail_url ); ?>" class="button button-small button-primary">
							✏️ <?php esc_html_e( 'Edit', 'gallery-vault' ); ?>
						</a>
						<a href="<?php echo esc_url( $share_url ); ?>" target="_blank" class="button button-small">
							<?php esc_html_e( 'Open', 'gallery-vault' ); ?>
						</a>
						<button class="gv-delete-gallery button button-small button-link-delete"
								data-gallery-id="<?php echo esc_attr( $g->id ); ?>">
							<?php esc_html_e( 'Delete', 'gallery-vault' ); ?>
						</button>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $pages > 1 ) :
			echo '<div class="gv-pagination tablenav"><div class="tablenav-pages">';
			echo paginate_links( array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $paged,
				'total'   => $pages,
			) );
			echo '</div></div>';
		endif; ?>
	<?php endif; ?>
</div>
