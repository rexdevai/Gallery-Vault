<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
$upload_dir       = wp_upload_dir();
$gallery_url      = $upload_dir['baseurl'] . '/' . GV_UPLOAD_SUBDIR . '/' . $gallery->slug . '/';
$download_all_url = home_url( '/g/' . $gallery->share_token . '/download-all' );
?>
<div class="wrap gv-admin">
	<h1 class="wp-heading-inline">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=gallery-vault' ) ); ?>" class="gv-back-link">←</a>
		<?php echo ! empty( $gallery->title ) ? esc_html( $gallery->title ) : esc_html__( '(Untitled Gallery)', 'gallery-vault' ); ?>
	</h1>
	<hr class="wp-header-end">

	<!-- Meta bar -->
	<div class="gv-meta-bar">
		<div class="gv-meta-item">
			<label><?php esc_html_e( 'Folder Slug', 'gallery-vault' ); ?></label>
			<code><?php echo esc_html( $gallery->slug ); ?></code>
		</div>
		<div class="gv-meta-item">
			<label><?php esc_html_e( 'Masked Share Link', 'gallery-vault' ); ?></label>
			<div class="gv-share-row">
				<input type="text" id="gv-share-url" value="<?php echo esc_attr( $share_url ); ?>" readonly>
				<button class="button gv-copy-btn" data-url="<?php echo esc_attr( $share_url ); ?>">
					📋 <?php esc_html_e( 'Copy Link', 'gallery-vault' ); ?>
				</button>
				<a href="<?php echo esc_url( $share_url ); ?>" target="_blank" class="button">
					🔗 <?php esc_html_e( 'Open', 'gallery-vault' ); ?>
				</a>
			</div>
		</div>
		<div class="gv-meta-item">
			<label><?php esc_html_e( 'Created', 'gallery-vault' ); ?></label>
			<span><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $gallery->created_at ) ) ); ?></span>
		</div>
	</div>

	<!-- ── Add more files ── -->
	<div class="gv-add-more-wrap" id="gv-add-more-wrap">
		<button type="button" class="button button-primary" id="gv-toggle-add-more">
			➕ <?php esc_html_e( 'Add files to this gallery', 'gallery-vault' ); ?>
		</button>

		<div id="gv-add-more-panel" style="display:none;margin-top:16px;">
			<div id="gv-dropzone-edit" class="gv-dropzone">
				<div class="gv-drop-icon">📤</div>
				<p class="gv-drop-main"><?php esc_html_e( 'Drag & drop images or videos here', 'gallery-vault' ); ?></p>
				<p class="gv-drop-sub"><?php esc_html_e( 'or', 'gallery-vault' ); ?></p>
				<label for="gv-file-input-edit" class="button button-primary gv-browse-btn">
					<?php esc_html_e( 'Browse Files', 'gallery-vault' ); ?>
				</label>
				<input type="file" id="gv-file-input-edit" multiple accept="image/*,video/mp4,video/webm,video/ogg,video/quicktime" style="display:none;">
				<p class="gv-drop-hint"><?php esc_html_e( 'JPEG, PNG, GIF, WebP — MP4, WebM, MOV', 'gallery-vault' ); ?></p>
			</div>

			<div id="gv-queue-edit" style="display:none;margin-top:12px;">
				<h4 style="margin:0 0 8px;"><?php esc_html_e( 'Selected files', 'gallery-vault' ); ?> (<span id="gv-queue-count-edit">0</span>)</h4>
				<div id="gv-queue-list-edit"></div>
				<div id="gv-upload-action-edit" style="margin-top:10px;display:none;">
					<button class="button button-primary" id="gv-start-upload-edit"
							data-gallery-id="<?php echo esc_attr( $gallery->id ); ?>">
						🚀 <?php esc_html_e( 'Upload to Gallery', 'gallery-vault' ); ?>
					</button>
				</div>
			</div>

			<div id="gv-progress-wrap-edit" style="display:none;margin-top:12px;">
				<div class="gv-progress-bar-wrap">
					<div id="gv-progress-bar-edit" class="gv-progress-bar" style="width:0%"></div>
				</div>
				<p id="gv-progress-text-edit" class="gv-progress-label"></p>
				<span id="gv-progress-counter-edit" class="gv-progress-cnt"></span>
			</div>
		</div>
	</div>

	<!-- ── Toolbar ── -->
	<div class="gv-toolbar" style="margin-top:20px;">
		<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
			<span class="gv-image-count" id="gv-item-count">
				<?php printf( esc_html( _n( '%d item', '%d items', count( $images ), 'gallery-vault' ) ), count( $images ) ); ?>
			</span>
			<?php if ( ! empty( $images ) ) : ?>
			<label style="display:flex;align-items:center;gap:5px;cursor:pointer;font-weight:600;">
				<input type="checkbox" id="gv-select-all"> <?php esc_html_e( 'Select all', 'gallery-vault' ); ?>
			</label>
			<?php endif; ?>
		</div>
		<div class="gv-toolbar-actions">
			<!-- Bulk delete bar — shown when something is selected -->
			<div id="gv-bulk-bar" style="display:none;align-items:center;gap:8px;">
				<span id="gv-selected-count" class="gv-badge" style="background:#dc2626;color:#fff;">0</span>
				<span><?php esc_html_e( 'selected', 'gallery-vault' ); ?></span>
				<button class="button button-link-delete" id="gv-bulk-delete"
						data-gallery-id="<?php echo esc_attr( $gallery->id ); ?>">
					🗑 <?php esc_html_e( 'Delete selected', 'gallery-vault' ); ?>
				</button>
			</div>
			<?php if ( ! empty( $images ) ) : ?>
			<a href="<?php echo esc_url( $download_all_url ); ?>" class="button button-primary">
				⬇ <?php esc_html_e( 'Download All (ZIP)', 'gallery-vault' ); ?>
			</a>
			<?php endif; ?>
			<button class="gv-delete-gallery button button-link-delete"
					data-gallery-id="<?php echo esc_attr( $gallery->id ); ?>"
					data-redirect="<?php echo esc_attr( admin_url( 'admin.php?page=gallery-vault' ) ); ?>">
				🗑 <?php esc_html_e( 'Delete Gallery', 'gallery-vault' ); ?>
			</button>
		</div>
	</div>

	<!-- ── Image Grid ── -->
	<?php if ( empty( $images ) ) : ?>
		<div class="gv-empty-state" id="gv-empty-state">
			<div class="gv-empty-icon">📂</div>
			<p><?php esc_html_e( 'This gallery has no items.', 'gallery-vault' ); ?></p>
		</div>
	<?php else : ?>
		<div class="gv-admin-grid" id="gv-admin-grid">
			<?php foreach ( $images as $img ) :
				$img_url      = $gallery_url . $img->filename;
				$download_url = home_url( '/g/' . $gallery->share_token . '/download/' . $img->id );
				$is_video     = strpos( $img->mime_type, 'video/' ) === 0;
			?>
			<div class="gv-admin-card" data-image-id="<?php echo esc_attr( $img->id ); ?>">
				<!-- Checkbox -->
				<label class="gv-card-check-wrap" title="<?php esc_attr_e( 'Select', 'gallery-vault' ); ?>">
					<input type="checkbox" class="gv-card-check" value="<?php echo esc_attr( $img->id ); ?>">
				</label>
				<div class="gv-admin-thumb">
					<?php if ( $is_video ) : ?>
					<video src="<?php echo esc_url( $img_url ); ?>"
						   preload="metadata"
						   style="width:100%;height:100%;object-fit:cover;display:block;">
					</video>
					<div class="gv-thumb-overlay">
						<a href="<?php echo esc_url( $img_url ); ?>" target="_blank" class="gv-overlay-btn">▶</a>
					</div>
					<?php else : ?>
					<img src="<?php echo esc_url( $img_url ); ?>"
						 alt="<?php echo esc_attr( $img->original_name ); ?>"
						 loading="lazy">
					<div class="gv-thumb-overlay">
						<a href="<?php echo esc_url( $img_url ); ?>" target="_blank" class="gv-overlay-btn">🔍</a>
					</div>
					<?php endif; ?>
				</div>
				<div class="gv-admin-card-info">
					<p class="gv-img-name" title="<?php echo esc_attr( $img->original_name ); ?>">
						<?php echo $is_video ? '🎬 ' : ''; ?><?php echo esc_html( $img->original_name ); ?>
					</p>
					<p class="gv-img-size"><?php echo esc_html( size_format( $img->file_size, 2 ) ); ?></p>
				</div>
				<div class="gv-admin-card-actions">
					<a href="<?php echo esc_url( $download_url ); ?>" class="button button-small">
						⬇ <?php esc_html_e( 'Download', 'gallery-vault' ); ?>
					</a>
					<button class="gv-delete-image button button-small button-link-delete"
							data-image-id="<?php echo esc_attr( $img->id ); ?>">
						🗑
					</button>
				</div>
			</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
