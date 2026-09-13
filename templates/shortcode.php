<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
$p     = 'gvsc' . wp_rand( 1000, 9999 );
$ajax  = admin_url( 'admin-ajax.php' );
$nonce = wp_create_nonce( 'gv_pub_nonce' );
?>
<div class="gv-sc-wrap"
     data-gv-prefix="<?php echo esc_attr( $p ); ?>"
     data-gv-ajax="<?php echo esc_url( $ajax ); ?>"
     data-gv-nonce="<?php echo esc_attr( $nonce ); ?>">

	<div id="<?php echo $p; ?>-upload" class="gv-sc-upload-panel">

		<div class="gv-sc-heading">
			<span class="gv-sc-icon">🖼️</span>
			<h2 class="gv-sc-h2"><?php esc_html_e( 'Crear galería', 'gallery-vault' ); ?></h2>
			<p class="gv-sc-sub"><?php esc_html_e( 'Sube una o varias imágenes y obtén un link para compartir.', 'gallery-vault' ); ?></p>
		</div>

		<div class="gv-sc-field">
			<label class="gv-sc-label" for="<?php echo $p; ?>-title">
				<?php esc_html_e( 'Título de la galería', 'gallery-vault' ); ?>
				<span class="gv-sc-opt"><?php esc_html_e( '(opcional)', 'gallery-vault' ); ?></span>
			</label>
			<input class="gv-sc-title-input" type="text" id="<?php echo $p; ?>-title"
				   placeholder="<?php esc_attr_e( 'ej. Galería de María', 'gallery-vault' ); ?>"
				   autocomplete="off">
		</div>

		<!--
			THE ENTIRE DROPZONE IS A <label> pointing to the hidden file input.
			Clicking ANYWHERE on it opens the file picker natively — no JS needed.
			Cursor is pointer everywhere. No pointer-events hacks.
		-->
		<label id="<?php echo $p; ?>-dropzone" class="gv-sc-dropzone" for="<?php echo $p; ?>-file">
			<span class="gv-sc-dz-icon">📤</span>
			<span class="gv-sc-dz-main"><?php esc_html_e( 'Arrastra tus imágenes o videos aquí', 'gallery-vault' ); ?></span>
			<span class="gv-sc-dz-sub"><?php esc_html_e( 'o', 'gallery-vault' ); ?></span>
			<span class="gv-sc-browse-label"><?php esc_html_e( 'Seleccionar archivos', 'gallery-vault' ); ?></span>
			<span class="gv-sc-dz-hint">JPG · PNG · GIF · WebP · MP4 · WebM · MOV</span>
			<input type="file" id="<?php echo $p; ?>-file" multiple accept="image/*,video/mp4,video/webm,video/ogg,video/quicktime"
				   style="position:absolute;width:1px;height:1px;opacity:0;pointer-events:none;">
		</label>

		<div id="<?php echo $p; ?>-queue" style="display:none; margin-top:16px;">
			<span class="gv-sc-queue-label">
				<?php esc_html_e( 'Imágenes seleccionadas', 'gallery-vault' ); ?>
				(<span id="<?php echo $p; ?>-queue-count">0</span>)
			</span>
			<div id="<?php echo $p; ?>-queue-list" class="gv-sc-queue-list"></div>
		</div>

		<div id="<?php echo $p; ?>-upload-action" style="display:none; margin-top:16px;">
			<button id="<?php echo $p; ?>-start" class="gv-sc-start-btn" type="button">
				🚀 <?php esc_html_e( 'Crear galería', 'gallery-vault' ); ?>
			</button>
		</div>

		<div id="<?php echo $p; ?>-progress" style="display:none; margin-top:16px;">
			<div class="gv-sc-progress-row">
				<span id="<?php echo $p; ?>-progress-text" class="gv-sc-progress-text"></span>
				<span id="<?php echo $p; ?>-progress-cnt"  class="gv-sc-progress-cnt"></span>
			</div>
			<div class="gv-sc-progress-track">
				<div id="<?php echo $p; ?>-progress-bar" class="gv-sc-progress-bar" style="width:0%"></div>
			</div>
		</div>

		<div id="<?php echo $p; ?>-error" class="gv-sc-error" style="display:none;"></div>

	</div><!-- /upload -->

	<div id="<?php echo $p; ?>-gallery" class="gv-sc-gallery-panel" style="display:none;">
		<div class="gv-sc-share-bar">
			<div id="<?php echo $p; ?>-gal-title" class="gv-sc-gal-title"></div>
			<div class="gv-sc-share-row">
				<input class="gv-sc-share-url" type="text" id="<?php echo $p; ?>-share-url" readonly>
				<button id="<?php echo $p; ?>-copy"  class="gv-sc-copy-btn" type="button">📋 <?php esc_html_e( 'Copiar', 'gallery-vault' ); ?></button>
				<a     id="<?php echo $p; ?>-open"  class="gv-sc-open-btn"  href="#" target="_blank"><?php esc_html_e( 'Abrir ↗', 'gallery-vault' ); ?></a>
			</div>
			<div class="gv-sc-gal-actions">
				<a  id="<?php echo $p; ?>-dl-all" class="gv-sc-dl-all-btn" href="#">⬇ <?php esc_html_e( 'Descargar todo (ZIP)', 'gallery-vault' ); ?></a>
				<button id="<?php echo $p; ?>-edit-toggle" class="gv-sc-edit-btn" type="button">✏️ <?php esc_html_e( 'Editar', 'gallery-vault' ); ?></button>
				<button id="<?php echo $p; ?>-new" class="gv-sc-new-btn" type="button">+ <?php esc_html_e( 'Nueva galería', 'gallery-vault' ); ?></button>
			</div>
		</div>

		<!-- Bulk action bar (hidden until items selected) -->
		<div id="<?php echo $p; ?>-bulk-bar" class="gv-sc-bulk-bar" style="display:none;">
			<label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
				<input type="checkbox" id="<?php echo $p; ?>-select-all">
				<span><?php esc_html_e( 'Seleccionar todo', 'gallery-vault' ); ?></span>
			</label>
			<span class="gv-sc-bulk-count"><span id="<?php echo $p; ?>-bulk-count">0</span> <?php esc_html_e( 'seleccionados', 'gallery-vault' ); ?></span>
			<button id="<?php echo $p; ?>-bulk-delete" class="gv-sc-bulk-del-btn" type="button">🗑 <?php esc_html_e( 'Eliminar seleccionados', 'gallery-vault' ); ?></button>
		</div>

		<!-- Add more files -->
		<div id="<?php echo $p; ?>-add-more-wrap" class="gv-sc-add-more-wrap" style="display:none;">
			<label for="<?php echo $p; ?>-add-more-file" class="gv-sc-add-more-label">
				<input type="file" id="<?php echo $p; ?>-add-more-file" multiple accept="image/*,video/mp4,video/webm,video/ogg,video/quicktime" style="display:none;">
				📎 <?php esc_html_e( 'Seleccionar archivos para agregar', 'gallery-vault' ); ?>
			</label>
			<div id="<?php echo $p; ?>-add-more-queue" style="display:none;">
				<div id="<?php echo $p; ?>-add-more-qlist"></div>
				<small><?php esc_html_e( 'Archivos a agregar:', 'gallery-vault' ); ?> <span id="<?php echo $p; ?>-add-more-qcount">0</span></small>
				<button id="<?php echo $p; ?>-add-more-start" class="gv-sc-start-btn" type="button" style="margin-top:6px;">
					🚀 <?php esc_html_e( 'Subir', 'gallery-vault' ); ?>
				</button>
			</div>
			<div id="<?php echo $p; ?>-add-more-prog" class="gv-sc-prog-wrap" style="display:none;margin-top:8px;">
				<div class="gv-sc-progress"><div id="<?php echo $p; ?>-add-more-bar" class="gv-sc-progress-bar" style="width:0%"></div></div>
				<span id="<?php echo $p; ?>-add-more-txt" class="gv-sc-prog-txt"></span>
			</div>
		</div>

		<div id="<?php echo $p; ?>-grid" class="gv-sc-grid"></div>
	</div><!-- /gallery -->

	<div id="<?php echo $p; ?>-mygal" class="gv-sc-my-gal" style="display:none;">
		<div class="gv-sc-mg-head">
			<h3 class="gv-sc-mg-title"><?php esc_html_e( 'Mis galerías', 'gallery-vault' ); ?></h3>
			<button id="<?php echo $p; ?>-mg-clear" class="gv-sc-mg-clear" type="button"><?php esc_html_e( 'Limpiar historial', 'gallery-vault' ); ?></button>
		</div>
		<div id="<?php echo $p; ?>-mg-list"></div>
	</div>

	<div id="<?php echo $p; ?>-lb" class="gv-sc-lb" style="display:none;" aria-hidden="true">
		<div id="<?php echo $p; ?>-lb-bg" class="gv-sc-lb-bg"></div>
		<div class="gv-sc-lb-wrap">
			<button id="<?php echo $p; ?>-lb-close" class="gv-sc-lb-close" type="button">✕</button>
			<button id="<?php echo $p; ?>-lb-prev"  class="gv-sc-lb-prev"  type="button">‹</button>
			<img id="<?php echo $p; ?>-lb-img" src="" alt="" class="gv-sc-lb-img">
			<button id="<?php echo $p; ?>-lb-next"  class="gv-sc-lb-next"  type="button">›</button>
			<div class="gv-sc-lb-foot">
				<span id="<?php echo $p; ?>-lb-cnt" class="gv-sc-lb-cnt"></span>
				<a id="<?php echo $p; ?>-lb-dl" href="#" class="gv-sc-lb-dl">⬇ <?php esc_html_e( 'Descargar', 'gallery-vault' ); ?></a>
			</div>
		</div>
	</div>

</div><!-- /.gv-sc-wrap -->
