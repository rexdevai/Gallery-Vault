<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo ! empty( $gallery->title ) ? esc_html( $gallery->title ) . ' — ' . get_bloginfo( 'name' ) : esc_html( get_bloginfo( 'name' ) ); ?></title>
	<?php wp_head(); ?>
</head>
<body class="gv-gallery-body">

	<div class="gv-page" data-share-token="<?php echo esc_attr( $gallery->share_token ); ?>"
		 data-ajax="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>"
		 data-nonce="<?php echo esc_attr( wp_create_nonce( 'gv_pub_nonce' ) ); ?>">

		<!-- Header -->
		<header class="gv-header">
			<div class="gv-header-inner">
				<h1 class="gv-gallery-title">
					<?php echo ! empty( $gallery->title ) ? esc_html( $gallery->title ) : esc_html__( 'Gallery', 'gallery-vault' ); ?>
				</h1>
				<div class="gv-header-meta">
					<span class="gv-count-badge" id="gv-fe-count">
						<?php printf( esc_html( _n( '%d item', '%d items', count( $images ), 'gallery-vault' ) ), count( $images ) ); ?>
					</span>
					<?php if ( ! empty( $images ) ) : ?>
					<a href="<?php echo esc_url( home_url( '/g/' . $gallery->share_token . '/download-all' ) ); ?>"
					   class="gv-btn gv-btn-primary gv-download-all">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
						<?php esc_html_e( 'Download All', 'gallery-vault' ); ?>
					</a>
					<?php endif; ?>
					<!-- Edit button — shown by JS only if edit_token found in localStorage -->
					<button id="gv-fe-edit-btn" class="gv-btn gv-btn-edit" style="display:none;">
						✏️ <?php esc_html_e( 'Edit', 'gallery-vault' ); ?>
					</button>
				</div>
			</div>
			<!-- Edit toolbar — shown when edit mode is active -->
			<div id="gv-fe-edit-bar" class="gv-fe-edit-bar" style="display:none;">
				<label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
					<input type="checkbox" id="gv-fe-select-all">
					<?php esc_html_e( 'Select all', 'gallery-vault' ); ?>
				</label>
				<span id="gv-fe-sel-count" style="font-size:13px;"></span>
				<button id="gv-fe-bulk-del" class="gv-btn gv-btn-danger" style="display:none;">
					🗑 <?php esc_html_e( 'Delete selected', 'gallery-vault' ); ?>
				</button>
				<button id="gv-fe-edit-cancel" class="gv-btn gv-btn-sm">
					<?php esc_html_e( 'Cancel', 'gallery-vault' ); ?>
				</button>
			</div>
		</header>

		<!-- Gallery Grid -->
		<main class="gv-main">
			<?php if ( empty( $images ) ) : ?>
				<div class="gv-empty">
					<p><?php esc_html_e( 'This gallery has no items yet.', 'gallery-vault' ); ?></p>
				</div>
			<?php else : ?>
				<?php
				$upload_dir  = wp_upload_dir();
				$gallery_url = $upload_dir['baseurl'] . '/' . GV_UPLOAD_SUBDIR . '/' . $gallery->slug . '/';
				?>
				<div class="gv-grid" id="gv-grid">
					<?php foreach ( $images as $img ) :
						$img_url      = $gallery_url . $img->filename;
						$download_url = home_url( '/g/' . $gallery->share_token . '/download/' . $img->id );
						$is_video     = strpos( $img->mime_type, 'video/' ) === 0;
					?>
					<div class="gv-item <?php echo $is_video ? 'gv-item--video' : ''; ?>"
						 data-src="<?php echo esc_attr( $img_url ); ?>"
						 data-type="<?php echo $is_video ? 'video' : 'image'; ?>"
						 data-image-id="<?php echo esc_attr( $img->id ); ?>">
						<!-- Edit checkbox (hidden until edit mode) -->
						<label class="gv-fe-check-wrap" style="display:none;">
							<input type="checkbox" class="gv-fe-check" value="<?php echo esc_attr( $img->id ); ?>">
						</label>
						<div class="gv-item-inner">
							<?php if ( $is_video ) : ?>
							<video src="<?php echo esc_url( $img_url ); ?>"
								   preload="metadata"
								   class="gv-thumb"
								   style="width:100%;display:block;"></video>
							<div class="gv-item-overlay">
								<button class="gv-lightbox-btn" data-src="<?php echo esc_attr( $img_url ); ?>" data-type="video" aria-label="Play">
									▶
								</button>
								<a href="<?php echo esc_url( $download_url ); ?>" class="gv-dl-btn" aria-label="Download">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
								</a>
							</div>
							<?php else : ?>
							<img src="<?php echo esc_url( $img_url ); ?>"
								 alt="<?php echo esc_attr( $img->original_name ); ?>"
								 loading="lazy"
								 class="gv-thumb">
							<div class="gv-item-overlay">
								<button class="gv-lightbox-btn" data-src="<?php echo esc_attr( $img_url ); ?>" data-type="image" aria-label="View">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
								</button>
								<a href="<?php echo esc_url( $download_url ); ?>" class="gv-dl-btn" aria-label="Download">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
								</a>
							</div>
							<?php endif; ?>
						</div>
						<div class="gv-item-caption">
							<span class="gv-item-name"><?php echo $is_video ? '🎬 ' : ''; ?><?php echo esc_html( $img->original_name ); ?></span>
							<span class="gv-item-size"><?php echo esc_html( size_format( $img->file_size, 1 ) ); ?></span>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</main>

		<!-- Footer -->
		<footer class="gv-footer">
			<p><?php printf( esc_html__( 'Powered by %s', 'gallery-vault' ), '<strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong>' ); ?></p>
		</footer>

	</div><!-- /.gv-page -->

	<!-- Lightbox -->
	<div id="gv-lightbox" class="gv-lightbox" aria-hidden="true">
		<div class="gv-lb-backdrop"></div>
		<div class="gv-lb-content">
			<button class="gv-lb-close" id="gv-lb-close" aria-label="Close">✕</button>
			<button class="gv-lb-nav gv-lb-prev" id="gv-lb-prev" aria-label="Previous">‹</button>
			<div class="gv-lb-img-wrap">
				<img id="gv-lb-img" src="" alt="" style="display:none;">
				<video id="gv-lb-video" src="" controls playsinline style="display:none;max-width:90vw;max-height:78vh;border-radius:8px;"></video>
			</div>
			<button class="gv-lb-nav gv-lb-next" id="gv-lb-next" aria-label="Next">›</button>
			<div class="gv-lb-bar">
				<span id="gv-lb-counter"></span>
				<a id="gv-lb-download" href="#" class="gv-btn gv-btn-sm">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
					<?php esc_html_e( 'Download', 'gallery-vault' ); ?>
				</a>
			</div>
		</div>
	</div>

	<?php wp_footer(); ?>
</body>
</html>
