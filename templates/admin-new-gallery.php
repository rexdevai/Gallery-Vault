<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap gv-admin">
	<h1>
		<span class="gv-logo">⬡</span>
		<?php esc_html_e( 'New Gallery', 'gallery-vault' ); ?>
	</h1>
	<hr class="wp-header-end">

	<div class="gv-upload-wrapper">

		<!-- Title -->
		<div class="gv-field">
			<label for="gv-gallery-title"><?php esc_html_e( 'Gallery Title', 'gallery-vault' ); ?></label>
			<input type="text"
				   id="gv-gallery-title"
				   placeholder="<?php esc_attr_e( 'e.g. Galería de José', 'gallery-vault' ); ?>"
				   class="large-text">
			<p class="description">
				<?php esc_html_e( 'Optional. The folder name will be generated from this title plus a random number.', 'gallery-vault' ); ?>
			</p>
		</div>

		<!-- Dropzone -->
		<div id="gv-dropzone" class="gv-dropzone">
			<div class="gv-drop-inner">
				<div class="gv-drop-icon">📤</div>
				<p class="gv-drop-main"><?php esc_html_e( 'Drag & drop images or videos here', 'gallery-vault' ); ?></p>
				<p class="gv-drop-sub"><?php esc_html_e( 'or', 'gallery-vault' ); ?></p>
				<label for="gv-file-input" class="button button-primary gv-browse-btn">
					<?php esc_html_e( 'Browse Files', 'gallery-vault' ); ?>
				</label>
				<input type="file" id="gv-file-input" multiple accept="image/*,video/mp4,video/webm,video/ogg,video/quicktime" style="display:none;">
				<p class="gv-drop-hint"><?php esc_html_e( 'JPEG, PNG, GIF, WebP — MP4, WebM, MOV — multiple files supported', 'gallery-vault' ); ?></p>
			</div>
		</div>

		<!-- Queue Preview -->
		<div id="gv-queue" class="gv-queue" style="display:none;">
			<h3><?php esc_html_e( 'Selected Images', 'gallery-vault' ); ?> <span id="gv-queue-count"></span></h3>
			<div id="gv-queue-list" class="gv-queue-list"></div>
		</div>

		<!-- Upload Button -->
		<div class="gv-upload-action" id="gv-upload-action" style="display:none;">
			<button id="gv-start-upload" class="button button-primary button-hero">
				🚀 <?php esc_html_e( 'Upload Gallery', 'gallery-vault' ); ?>
			</button>
		</div>

		<!-- Progress -->
		<div id="gv-progress-wrap" class="gv-progress-wrap" style="display:none;">
			<div class="gv-progress-label">
				<span id="gv-progress-text"><?php esc_html_e( 'Starting…', 'gallery-vault' ); ?></span>
				<span id="gv-progress-counter"></span>
			</div>
			<div class="gv-progress-bar-bg">
				<div id="gv-progress-bar" class="gv-progress-bar" style="width:0%"></div>
			</div>
		</div>

		<!-- Success State -->
		<div id="gv-success" class="gv-success" style="display:none;">
			<div class="gv-success-icon">✅</div>
			<h2><?php esc_html_e( 'Gallery Created!', 'gallery-vault' ); ?></h2>
			<p><?php esc_html_e( 'Your shareable link:', 'gallery-vault' ); ?></p>
			<div class="gv-share-row">
				<input type="text" id="gv-result-url" readonly>
				<button class="button gv-copy-btn" id="gv-copy-result">
					📋 <?php esc_html_e( 'Copy', 'gallery-vault' ); ?>
				</button>
			</div>
			<div class="gv-success-actions">
				<a id="gv-view-gallery" href="#" target="_blank" class="button button-primary">
					<?php esc_html_e( 'Open Gallery', 'gallery-vault' ); ?>
				</a>
				<a id="gv-admin-gallery" href="#" class="button">
					<?php esc_html_e( 'Manage Gallery', 'gallery-vault' ); ?>
				</a>
				<button id="gv-upload-another" class="button">
					<?php esc_html_e( 'Upload Another', 'gallery-vault' ); ?>
				</button>
			</div>
		</div>

	</div><!-- /.gv-upload-wrapper -->
</div>
