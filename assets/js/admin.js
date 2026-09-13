/* Gallery Vault — Admin JS v2.2.0
 * Parallel uploads (3 slots) + cancel per file + Connection:close fix
 */
(function ($) {
	'use strict';

	/* ================================================================
	   COPY / DELETE — unchanged
	================================================================ */
	$(document).on('click', '.gv-copy-btn', function () {
		var url  = $(this).data('url') || $('#gv-result-url').val();
		var $btn = $(this);
		if (navigator.clipboard && url) {
			navigator.clipboard.writeText(url).then(function () {
				$btn.text('✅ ' + GV.strings.copied);
				setTimeout(function () { $btn.text('📋 Copy'); }, 2000);
			});
		}
	});

	$(document).on('click', '.gv-delete-gallery', function () {
		if (!confirm(GV.strings.confirm_gallery)) return;
		var $btn      = $(this);
		var galleryId = $btn.data('gallery-id');
		var redirect  = $btn.data('redirect') || GV.admin_url;
		$.post(GV.ajax_url, { action: 'gv_delete_gallery', nonce: GV.nonce, gallery_id: galleryId }, function (res) {
			if (res.success) {
				var $row = $btn.closest('tr[data-gallery-id]');
				if ($row.length) { $row.fadeOut(300, function () { $(this).remove(); }); }
				else { window.location.href = redirect; }
			} else { alert(res.data.message || GV.strings.error); }
		});
	});

	$(document).on('click', '.gv-delete-image', function () {
		if (!confirm(GV.strings.confirm_image)) return;
		var $btn    = $(this);
		var imageId = $btn.data('image-id');
		var $card   = $btn.closest('.gv-admin-card');
		$.post(GV.ajax_url, { action: 'gv_delete_image', nonce: GV.nonce, image_id: imageId }, function (res) {
			if (res.success) { $card.fadeOut(300, function () { $(this).remove(); }); }
			else { alert(res.data.message || GV.strings.error); }
		});
	});

	/* ================================================================
	   NEW GALLERY UPLOAD PAGE
	================================================================ */
	if ($('#gv-dropzone').length === 0) return;

	var MAX_PARALLEL  = 3;
	var CHUNK_SIZE    = 5 * 1024 * 1024;
	var MAX_RETRY_MS  = 5 * 60 * 1000;

	var selectedFiles  = [];
	var currentGallery = null;

	/* Parallel state */
	var uploadSlots   = 0;
	var nextFileIdx   = 0;
	var failedFiles   = 0;
	var batchDone     = false;
	var cancelFlags   = {};
	var activeXhrs    = {};
	var fileUploadIds = {};

	var $dropzone    = $('#gv-dropzone');
	var $fileInput   = $('#gv-file-input');
	var $queue       = $('#gv-queue');
	var $queueList   = $('#gv-queue-list');
	var $queueCount  = $('#gv-queue-count');
	var $uploadAction= $('#gv-upload-action');
	var $startBtn    = $('#gv-start-upload');
	var $progressWrap= $('#gv-progress-wrap');
	var $progressBar = $('#gv-progress-bar');
	var $progressText= $('#gv-progress-text');
	var $progressCnt = $('#gv-progress-counter');
	var $success     = $('#gv-success');
	var $resultUrl   = $('#gv-result-url');

	/* ── Drag & drop ── */
	$dropzone.on('dragover dragenter', function (e) { e.preventDefault(); $(this).addClass('gv-drag-over'); });
	$dropzone.on('dragleave drop',     function (e) { e.preventDefault(); $(this).removeClass('gv-drag-over'); });
	$dropzone.on('drop', function (e) {
		var dt = e.originalEvent.dataTransfer;
		if (dt && dt.files) addFiles(dt.files);
	});
	$fileInput.on('change', function () { addFiles(this.files); this.value = ''; });

	/* ── Queue ── */
	function addFiles(files) {
		for (var i = 0; i < files.length; i++) {
			var f = files[i];
			if (f.type.indexOf('image/') !== 0 && f.type.indexOf('video/') !== 0) continue;
			var dup = false;
			for (var j = 0; j < selectedFiles.length; j++) {
				if (selectedFiles[j] && selectedFiles[j].name === f.name && selectedFiles[j].size === f.size) { dup = true; break; }
			}
			if (!dup) selectedFiles.push(f);
		}
		renderQueue();
	}

	function renderQueue() {
		$queueList.empty();
		var visible = selectedFiles.filter(function(f){ return f !== null; });
		if (!visible.length) { $queue.hide(); $uploadAction.hide(); return; }

		$.each(selectedFiles, function (idx, f) {
			if (!f) return;
			var isVideo   = f.type.indexOf('video/') === 0;
			var thumbHtml = isVideo
				? '<span style="font-size:28px;line-height:44px;">🎬</span>'
				: '<img src="' + escHtml(URL.createObjectURL(f)) + '" alt="">';
			$queueList.append(
				'<div class="gv-queue-item" id="gv-qi-row-' + idx + '">' +
				'<div class="gv-qi-thumb">' + thumbHtml + '</div>' +
				'<div class="gv-qi-info">' +
				'  <span class="gv-qi-name">' + escHtml(f.name) + '</span>' +
				'  <span class="gv-qi-size">' + formatBytes(f.size) + '</span>' +
				'</div>' +
				'<div class="gv-qi-status" id="gv-qi-status-' + idx + '"><span class="gv-badge-pending">Pending</span></div>' +
				'<button class="gv-qi-remove" type="button" data-idx="' + idx + '" title="Remove">✕</button>' +
				'<button class="gv-qi-stop"   type="button" data-idx="' + idx + '" title="Cancel upload" style="display:none;">⏹</button>' +
				'</div>'
			);
		});

		$queueCount.text('(' + visible.length + ')');
		$queue.show();
		$uploadAction.show();
	}

	/* Remove before upload */
	$(document).on('click', '.gv-qi-remove', function () {
		var idx = parseInt($(this).data('idx'), 10);
		selectedFiles[idx] = null;
		if (!selectedFiles.filter(function(f){ return f !== null; }).length) { selectedFiles = []; }
		renderQueue();
	});

	/* Cancel during upload */
	$(document).on('click', '.gv-qi-stop', function () {
		var idx = parseInt($(this).data('idx'), 10);
		var name = selectedFiles[idx] ? selectedFiles[idx].name : 'este archivo';
		if (!confirm('¿Cancelar la subida de "' + name + '"?')) return;
		cancelAdminFile(idx);
	});

	function cancelAdminFile(idx) {
		cancelFlags[idx] = true;
		if (activeXhrs[idx]) { try { activeXhrs[idx].abort(); } catch(e) {} delete activeXhrs[idx]; }
		var uploadId = fileUploadIds[idx];
		if (uploadId && currentGallery) {
			var fd = new FormData();
			fd.append('action',    'gv_cancel_upload');
			fd.append('nonce',     GV.nonce);
			fd.append('upload_id', uploadId);
			var cx = new XMLHttpRequest();
			cx.open('POST', GV.ajax_url);
			cx.send(fd);
		}
		$('#gv-qi-row-' + idx).fadeOut(200, function () { $(this).remove(); });
		selectedFiles[idx] = null;
		var visible = selectedFiles.filter(function(f){ return f !== null; });
		$queueCount.text('(' + visible.length + ')');
	}

	/* ── Manual retry ── */
	$(document).on('click', '.gv-admin-retry-btn', function () {
		var idx = parseInt($(this).data('retry-idx'), 10);
		if (!selectedFiles[idx]) return;
		delete cancelFlags[idx];
		failedFiles--;
		uploadSlots++;
		doAdminUpload(idx);
	});

	/* ================================================================
	   UPLOAD START
	================================================================ */
	$startBtn.on('click', function () {
		var visible = selectedFiles.filter(function(f){ return f !== null; });
		if (!visible.length) return;
		$startBtn.prop('disabled', true);
		$progressWrap.show();
		$progressText.text(GV.strings.uploading);

		$.post(GV.ajax_url, { action: 'gv_create_gallery', nonce: GV.nonce, title: $('#gv-gallery-title').val().trim() }, function (res) {
			if (!res.success) {
				alert(res.data.message || GV.strings.error);
				$startBtn.prop('disabled', false);
				return;
			}
			currentGallery = res.data;
			failedFiles    = 0;
			batchDone      = false;
			uploadSlots    = 0;
			nextFileIdx    = 0;
			cancelFlags    = {};
			activeXhrs     = {};
			fileUploadIds  = {};

			/* Switch remove → stop buttons */
			$queueList.find('.gv-qi-remove').hide();
			$queueList.find('.gv-qi-stop').show();

			dispatchNext();
		});
	});

	function dispatchNext() {
		while (uploadSlots < MAX_PARALLEL && nextFileIdx < selectedFiles.length) {
			var idx = nextFileIdx++;
			if (!selectedFiles[idx] || cancelFlags[idx]) {
				onFileFinished(idx, false, true);
				continue;
			}
			uploadSlots++;
			doAdminUpload(idx);
		}
	}

	function onFileFinished(idx, success, wasCancelled) {
		if (!wasCancelled) {
			uploadSlots--;
			if (!success && !cancelFlags[idx]) failedFiles++;
		}
		var done  = selectedFiles.filter(function(f,i){ return f === null || cancelFlags[i]; }).length;
		var total = selectedFiles.length;
		var pct   = total > 0 ? Math.round((done / total) * 100) : 100;
		$progressBar.css('width', Math.min(pct, 99) + '%');

		dispatchNext();

		if (nextFileIdx >= selectedFiles.length && uploadSlots === 0) {
			finishBatch();
		}
	}

	function finishBatch() {
		batchDone = true;
		$progressBar.css('width', '100%');
		var successCount = selectedFiles.filter(function(f,i){ return f === null && !cancelFlags[i]; }).length;
		if (failedFiles > 0 && successCount === 0) {
			$progressText.text('Error: no se subió ningún archivo. Usa ↺ Reintentar.');
			$startBtn.prop('disabled', false);
		} else if (failedFiles > 0) {
			$progressText.text('Completado con ' + failedFiles + ' error(es). Usa ↺ Reintentar.');
			showSuccess();
		} else {
			$progressText.text(GV.strings.done);
			showSuccess();
		}
	}

	/* ================================================================
	   UPLOAD A SINGLE FILE — chunked parallel-safe
	================================================================ */
	function doAdminUpload(idx) {
		var f           = selectedFiles[idx];
		var $status     = $('#gv-qi-status-' + idx);
		var $stopBtn    = $('#gv-qi-row-' + idx + ' .gv-qi-stop');
		var totalChunks = Math.ceil(f.size / CHUNK_SIZE);
		var uploadId    = Math.random().toString(36).substr(2, 12);
		fileUploadIds[idx] = uploadId;

		var chunkIndex   = 0;
		var retryDelay   = 2000;
		var retryStart   = null;
		var retryTimer   = null;
		var speedTs      = Date.now();
		var lastLoaded   = 0;
		var currentSpeed = 0;
		var filePct      = 0;
		var cancelled    = false;

		$stopBtn.show();
		setAdminBadge($status, 0, null, 'uploading', idx);
		$progressText.text(GV.strings.uploading + ' ' + f.name);

		function onVisibility() {
			if (document.visibilityState === 'visible' && retryTimer !== null) {
				clearTimeout(retryTimer);
				retryTimer = null;
				checkAndResume();
			}
		}
		document.addEventListener('visibilitychange', onVisibility);

		function cleanup() {
			cancelled = true;
			document.removeEventListener('visibilitychange', onVisibility);
			if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }
			delete activeXhrs[idx];
		}

		function checkAndResume() {
			setAdminBadge($status, filePct, null, 'uploading', idx);
			var cfd = new FormData();
			cfd.append('action',       'gv_check_upload');
			cfd.append('nonce',        GV.nonce);
			cfd.append('upload_id',    uploadId);
			cfd.append('total_chunks', totalChunks);
			var cx = new XMLHttpRequest();
			cx.onload = function () {
				if (cancelled || cancelFlags[idx]) return;
				var r; try { r = JSON.parse(cx.responseText); } catch(e) { r = null; }
				if (r && r.success && typeof r.data.next_chunk === 'number') chunkIndex = r.data.next_chunk;
				sendChunk();
			};
			cx.onerror = function () { if (!cancelled && !cancelFlags[idx]) sendChunk(); };
			cx.open('POST', GV.ajax_url);
			cx.send(cfd);
		}

		function onNetworkFailure() {
			if (cancelled || cancelFlags[idx]) return;
			if (retryStart === null) retryStart = Date.now();
			var elapsed   = Date.now() - retryStart;
			var nextDelay = retryDelay;
			if (elapsed + nextDelay > MAX_RETRY_MS) {
				cleanup();
				$stopBtn.hide();
				setAdminBadge($status, filePct, null, 'failed', idx);
				onFileFinished(idx, false, false);
				return;
			}
			setAdminBadge($status, filePct, null, 'retry', idx);
			retryDelay = Math.min(retryDelay * 2, 30000);
			retryTimer = setTimeout(function () {
				retryTimer = null; currentSpeed = 0; lastLoaded = 0; speedTs = Date.now();
				checkAndResume();
			}, nextDelay);
		}

		function sendChunk() {
			if (cancelled || cancelFlags[idx]) return;

			var start = chunkIndex * CHUNK_SIZE;
			var end   = Math.min(start + CHUNK_SIZE, f.size);
			var blob  = f.slice(start, end);

			var fd = new FormData();
			fd.append('action',       'gv_upload_chunk');
			fd.append('nonce',        GV.nonce);
			fd.append('gallery_id',   currentGallery.gallery_id);
			fd.append('upload_id',    uploadId);
			fd.append('chunk_index',  chunkIndex);
			fd.append('total_chunks', totalChunks);
			fd.append('orig_name',    f.name);
			fd.append('mime_type',    f.type);
			fd.append('total_size',   f.size);
			fd.append('chunk',        blob);

			var xhr = new XMLHttpRequest();
			xhr.timeout = 90000;
			activeXhrs[idx] = xhr;

			xhr.upload.onprogress = function (e) {
				if (!e.lengthComputable || cancelled || cancelFlags[idx]) return;
				var chunkPct = (chunkIndex + e.loaded / e.total) / totalChunks;
				filePct      = Math.round(chunkPct * 100);
				var now = Date.now();
				var dt  = (now - speedTs) / 1000;
				if (dt >= 0.5) { currentSpeed = (e.loaded - lastLoaded) / dt; lastLoaded = e.loaded; speedTs = now; }
				setAdminBadge($status, filePct, currentSpeed, 'uploading', idx);
			};

			xhr.onload = function () {
				if (cancelled || cancelFlags[idx]) return;
				console.log('[GV] chunk=' + chunkIndex + ' file=' + idx + ' status=' + xhr.status);
				if (xhr.status < 200 || xhr.status >= 300) { onNetworkFailure(); return; }
				var res; try { res = JSON.parse(xhr.responseText); } catch(ex) { res = null; }
				if (!res) { onNetworkFailure(); return; }
				if (res.success) {
					if (res.data.done) {
						cleanup();
						$stopBtn.hide();
						setAdminBadge($status, 100, null, 'done', idx);
						onFileFinished(idx, true, false);
					} else {
						retryDelay = 2000; retryStart = null;
						chunkIndex++;
						sendChunk();
					}
				} else {
					var msg = (res.data && res.data.message) ? res.data.message : 'Error del servidor';
					cleanup();
					$stopBtn.hide();
					setAdminBadge($status, filePct, null, msg, idx);
					onFileFinished(idx, false, false);
				}
			};

			xhr.onerror   = onNetworkFailure;
			xhr.ontimeout = onNetworkFailure;

			xhr.open('POST', GV.ajax_url);
			/* Force a fresh TCP connection per chunk.
			 * LiteSpeed shared hosting enforces a keep-alive request limit (~100).
			 * Without this, the 101st request in a session is silently dropped. */
			xhr.setRequestHeader('Connection', 'close');
			xhr.send(fd);
		}

		sendChunk();
	}

	/* ── Badge helper ── */
	function fmtSpeed(bps) {
		if (bps < 1024)    return bps.toFixed(0) + ' B/s';
		if (bps < 1048576) return (bps / 1024).toFixed(1) + ' KB/s';
		return (bps / 1048576).toFixed(2) + ' MB/s';
	}

	function setAdminBadge($el, pct, speed, state, fileIdx) {
		var pctHtml = '', spdHtml = '';
		switch (state) {
			case 'uploading':
				pctHtml = '<span class="gv-badge-uploading">' + pct + '%</span>';
				if (speed !== null && speed > 0) spdHtml = '&nbsp;<span class="gv-badge-speed">' + fmtSpeed(speed) + '</span>';
				break;
			case 'retry':
				pctHtml = '<span class="gv-badge-pending">⏸ ' + pct + '%</span>';
				spdHtml = '&nbsp;<span class="gv-badge-speed">Reintentando…</span>';
				break;
			case 'done':
				pctHtml = '<span class="gv-badge-done">✓ Done</span>';
				break;
			case 'failed':
				pctHtml = '<span class="gv-badge-error">✗ Sin conexión</span>';
				spdHtml = '&nbsp;<button class="gv-admin-retry-btn button button-small" type="button" data-retry-idx="' + fileIdx + '">↺ Reintentar</button>';
				break;
			default:
				pctHtml = '<span class="gv-badge-error">✗ ' + (state || 'Error') + '</span>';
		}
		$el.html(pctHtml + spdHtml);
	}

	function showSuccess() {
		var shareUrl = currentGallery.share_url;
		$resultUrl.val(shareUrl);
		$('#gv-view-gallery').attr('href', shareUrl);
		$('#gv-admin-gallery').attr('href', GV.admin_url + '&gv_gallery=' + currentGallery.gallery_id);
		$('#gv-copy-result').data('url', shareUrl);
		$progressWrap.fadeOut(200, function () { $success.fadeIn(300); });
	}

	$('#gv-upload-another').on('click', function () {
		selectedFiles = []; currentGallery = null;
		cancelFlags = {}; activeXhrs = {}; fileUploadIds = {};
		$success.hide(); $queue.hide(); $uploadAction.hide();
		$progressBar.css('width', '0%');
		$('#gv-gallery-title').val('');
		$startBtn.prop('disabled', false);
	});

	function escHtml(str) {
		return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
	}
	function formatBytes(bytes) {
		if (bytes < 1024) return bytes + ' B';
		if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
		return (bytes / 1048576).toFixed(1) + ' MB';
	}

})(jQuery);

/* ================================================================
   GALLERY DETAIL PAGE — edit mode (checkboxes + add files)
   Runs only when the detail grid is present.
================================================================ */
(function ($) {
	'use strict';

	if ($('#gv-admin-grid').length === 0 && $('#gv-empty-state').length === 0) return;
	if (typeof GV === 'undefined') return;

	var CHUNK_SIZE   = 5 * 1024 * 1024;
	var MAX_PARALLEL = 3;
	var MAX_RETRY_MS = 5 * 60 * 1000;

	/* ── Checkbox selection ── */
	var $grid       = $('#gv-admin-grid');
	var $selectAll  = $('#gv-select-all');
	var $bulkBar    = $('#gv-bulk-bar');
	var $selCount   = $('#gv-selected-count');
	var $bulkDelete = $('#gv-bulk-delete');
	var $itemCount  = $('#gv-item-count');

	function getChecked() {
		return $grid.find('.gv-card-check:checked').map(function(){ return $(this).val(); }).get();
	}

	function updateBulkBar() {
		var checked = getChecked();
		if (checked.length > 0) {
			$selCount.text(checked.length);
			$bulkBar.css('display', 'flex');
		} else {
			$bulkBar.hide();
		}
	}

	$(document).on('change', '.gv-card-check', updateBulkBar);

	$selectAll.on('change', function () {
		$grid.find('.gv-card-check').prop('checked', this.checked);
		updateBulkBar();
		/* Visually highlight selected cards */
		$grid.find('.gv-admin-card').toggleClass('gv-card-selected', this.checked);
	});

	$(document).on('change', '.gv-card-check', function () {
		$(this).closest('.gv-admin-card').toggleClass('gv-card-selected', this.checked);
		var total   = $grid.find('.gv-card-check').length;
		var checked = $grid.find('.gv-card-check:checked').length;
		$selectAll.prop('indeterminate', checked > 0 && checked < total);
		$selectAll.prop('checked', checked === total && total > 0);
	});

	/* ── Bulk delete ── */
	$bulkDelete.on('click', function () {
		var ids        = getChecked();
		var galleryId  = $(this).data('gallery-id');
		if (!ids.length) { alert(GV.strings.select_to_delete); return; }

		var total      = $grid.find('.gv-admin-card').length;
		var confirmMsg = ids.length === total ? GV.strings.confirm_bulk_all : GV.strings.confirm_bulk;
		if (!confirm(confirmMsg)) return;

		$.post(GV.ajax_url, {
			action:     'gv_bulk_delete_images',
			nonce:      GV.nonce,
			gallery_id: galleryId,
			image_ids:  ids,
		}, function (res) {
			if (!res.success) { alert(res.data.message || GV.strings.error); return; }
			if (res.data.gallery_deleted) {
				window.location.href = GV.admin_url;
				return;
			}
			/* Remove deleted cards */
			$.each(ids, function (_, id) {
				$grid.find('.gv-admin-card[data-image-id="' + id + '"]').fadeOut(200, function(){ $(this).remove(); });
			});
			$selectAll.prop('checked', false).prop('indeterminate', false);
			$bulkBar.hide();

			/* Update item count */
			setTimeout(function () {
				var remaining = $grid.find('.gv-admin-card').length;
				$itemCount.text(remaining + ' item' + (remaining !== 1 ? 's' : ''));
			}, 250);
		});
	});

	/* ── Single-item delete updates count ── */
	$(document).on('click', '.gv-delete-image', function () {
		/* handled by existing handler; just update count after removal */
		var $card = $(this).closest('.gv-admin-card');
		/* The existing handler fades it out; we update count after */
		setTimeout(function () {
			var remaining = $grid.find('.gv-admin-card:visible').length;
			$itemCount.text(remaining + ' item' + (remaining !== 1 ? 's' : ''));
		}, 400);
	});

	/* ── Toggle add-more panel ── */
	$('#gv-toggle-add-more').on('click', function () {
		var $panel = $('#gv-add-more-panel');
		$panel.is(':visible') ? $panel.slideUp(150) : $panel.slideDown(150);
	});

	/* ── Add-more upload machinery ── */
	var editFiles      = [];
	var editSlots      = 0;
	var editNextIdx    = 0;
	var editFailed     = 0;
	var editCancelFlags = {};
	var editActiveXhrs  = {};
	var editUploadIds   = {};

	var $dz       = $('#gv-dropzone-edit');
	var $fileIn   = $('#gv-file-input-edit');
	var $qEdit    = $('#gv-queue-edit');
	var $qList    = $('#gv-queue-list-edit');
	var $qCount   = $('#gv-queue-count-edit');
	var $qaWrap   = $('#gv-upload-action-edit');
	var $startEd  = $('#gv-start-upload-edit');
	var $progWrap = $('#gv-progress-wrap-edit');
	var $progBar  = $('#gv-progress-bar-edit');
	var $progTxt  = $('#gv-progress-text-edit');
	var $progCnt  = $('#gv-progress-counter-edit');

	$dz.on('dragover dragenter', function(e){ e.preventDefault(); $dz.addClass('gv-drag-over'); });
	$dz.on('dragleave drop',     function(e){ e.preventDefault(); $dz.removeClass('gv-drag-over'); });
	$dz.on('drop', function(e){
		var dt = e.originalEvent.dataTransfer;
		if (dt && dt.files) addEditFiles(dt.files);
	});
	$fileIn.on('change', function(){ addEditFiles(this.files); this.value = ''; });

	function addEditFiles(fileList) {
		for (var i = 0; i < fileList.length; i++) {
			var f = fileList[i];
			if (f.type.indexOf('image/') !== 0 && f.type.indexOf('video/') !== 0) continue;
			var dup = false;
			for (var j = 0; j < editFiles.length; j++) {
				if (editFiles[j] && editFiles[j].name === f.name && editFiles[j].size === f.size){ dup = true; break; }
			}
			if (!dup) editFiles.push(f);
		}
		renderEditQueue();
	}

	function renderEditQueue() {
		$qList.empty();
		var visible = editFiles.filter(function(f){ return f !== null; });
		if (!visible.length){ $qEdit.hide(); $qaWrap.hide(); return; }

		$.each(editFiles, function(idx, f){
			if (!f) return;
			var isVid = f.type.indexOf('video/') === 0;
			var thumb = isVid ? '<span style="font-size:22px;">🎬</span>' : '<img src="' + escHtml(URL.createObjectURL(f)) + '" style="width:100%;height:100%;object-fit:cover;" alt="">';
			$qList.append(
				'<div class="gv-queue-item" id="gv-ed-row-' + idx + '">' +
				'<div class="gv-qi-thumb">' + thumb + '</div>' +
				'<div class="gv-qi-info"><span class="gv-qi-name">' + escHtml(f.name) + '</span><span class="gv-qi-size">' + formatBytes2(f.size) + '</span></div>' +
				'<div class="gv-qi-status" id="gv-ed-st-' + idx + '"><span class="gv-badge-pending">Pending</span></div>' +
				'<button class="gv-ed-remove" type="button" data-idx="' + idx + '">✕</button>' +
				'<button class="gv-ed-stop"   type="button" data-idx="' + idx + '" style="display:none;">⏹</button>' +
				'</div>'
			);
		});
		$qCount.text(visible.length);
		$qEdit.show(); $qaWrap.show();
	}

	$(document).on('click', '.gv-ed-remove', function(){
		var idx = parseInt($(this).data('idx'), 10);
		editFiles[idx] = null;
		renderEditQueue();
	});

	$(document).on('click', '.gv-ed-stop', function(){
		var idx = parseInt($(this).data('idx'), 10);
		var name = editFiles[idx] ? editFiles[idx].name : 'this file';
		if (!confirm('Cancel upload of "' + name + '"?')) return;
		editCancelFlags[idx] = true;
		if (editActiveXhrs[idx]) { try{ editActiveXhrs[idx].abort(); }catch(e){} delete editActiveXhrs[idx]; }
		var uid = editUploadIds[idx];
		if (uid) {
			var fd = new FormData();
			fd.append('action', 'gv_cancel_upload'); fd.append('nonce', GV.nonce); fd.append('upload_id', uid);
			var cx = new XMLHttpRequest(); cx.open('POST', GV.ajax_url); cx.send(fd);
		}
		$('#gv-ed-row-' + idx).fadeOut(150, function(){ $(this).remove(); });
		editFiles[idx] = null;
		$qCount.text(editFiles.filter(function(f){ return f !== null; }).length);
	});

	$startEd.on('click', function(){
		var galleryId = parseInt($(this).data('gallery-id'), 10);
		var visible   = editFiles.filter(function(f){ return f !== null; });
		if (!visible.length) return;

		$(this).prop('disabled', true);
		$progWrap.show();
		$progTxt.text(GV.strings.uploading);

		editSlots = 0; editNextIdx = 0; editFailed = 0;
		editCancelFlags = {}; editActiveXhrs = {}; editUploadIds = {};

		$qList.find('.gv-ed-remove').hide();
		$qList.find('.gv-ed-stop').show();

		/* Use existing gallery — skip create step */
		var fakeGallery = { gallery_id: galleryId };
		dispatchEdit(fakeGallery);
	});

	function dispatchEdit(gallery) {
		while (editSlots < MAX_PARALLEL && editNextIdx < editFiles.length) {
			var idx = editNextIdx++;
			if (!editFiles[idx] || editCancelFlags[idx]) { onEditDone(idx, false, true); continue; }
			editSlots++;
			doEditUpload(idx, gallery);
		}
	}

	function onEditDone(idx, success, wasCancelled) {
		if (!wasCancelled) {
			editSlots--;
			if (!success && !editCancelFlags[idx]) editFailed++;
		}
		var done  = editFiles.filter(function(f,i){ return f === null || editCancelFlags[i]; }).length;
		var total = editFiles.length;
		$progBar.css('width', Math.min(Math.round((done / total) * 100), 99) + '%');

		/* Store gallery ref for dispatchEdit */
		dispatchEdit(onEditDone._gallery);

		if (editNextIdx >= editFiles.length && editSlots === 0) {
			$progBar.css('width', '100%');
			$progTxt.text(editFailed > 0 ? 'Done with ' + editFailed + ' error(s).' : GV.strings.done);
			$startEd.prop('disabled', false);

			/* Reload page to show new items */
			setTimeout(function(){ window.location.reload(); }, 800);
		}
	}

	function doEditUpload(idx, gallery) {
		onEditDone._gallery = gallery; /* stash for dispatchEdit */
		var f           = editFiles[idx];
		var $st         = $('#gv-ed-st-' + idx);
		var $stopBtn    = $('#gv-ed-row-' + idx + ' .gv-ed-stop');
		var totalChunks = Math.ceil(f.size / CHUNK_SIZE);
		var uploadId    = Math.random().toString(36).substr(2, 12);
		editUploadIds[idx] = uploadId;

		var chunkIdx  = 0, retryDelay = 2000, retryStart = null, retryTimer = null;
		var speedTs   = Date.now(), lastLoaded = 0, currentSpeed = 0, filePct = 0, cancelled = false;

		$stopBtn.show();
		setBadge2($st, 0, null, 'uploading', idx);

		function cleanup(){
			cancelled = true;
			if (retryTimer){ clearTimeout(retryTimer); retryTimer = null; }
			delete editActiveXhrs[idx];
		}

		function onNetFail(){
			if (cancelled || editCancelFlags[idx]) return;
			if (retryStart === null) retryStart = Date.now();
			if (Date.now() - retryStart + retryDelay > MAX_RETRY_MS){
				cleanup(); $stopBtn.hide();
				setBadge2($st, filePct, null, 'failed', idx);
				onEditDone(idx, false, false); return;
			}
			setBadge2($st, filePct, null, 'retry', idx);
			retryDelay = Math.min(retryDelay * 2, 30000);
			retryTimer = setTimeout(function(){ retryTimer = null; currentSpeed = 0; lastLoaded = 0; speedTs = Date.now(); sendChunk(); }, retryDelay);
		}

		function sendChunk(){
			if (cancelled || editCancelFlags[idx]) return;
			var start = chunkIdx * CHUNK_SIZE, end = Math.min(start + CHUNK_SIZE, f.size);
			var fd = new FormData();
			fd.append('action', 'gv_upload_chunk'); fd.append('nonce', GV.nonce);
			fd.append('gallery_id', gallery.gallery_id); fd.append('upload_id', uploadId);
			fd.append('chunk_index', chunkIdx); fd.append('total_chunks', totalChunks);
			fd.append('orig_name', f.name); fd.append('mime_type', f.type); fd.append('total_size', f.size);
			fd.append('chunk', f.slice(start, end));

			var xhr = new XMLHttpRequest(); xhr.timeout = 90000; editActiveXhrs[idx] = xhr;
			xhr.upload.onprogress = function(e){
				if (!e.lengthComputable || cancelled || editCancelFlags[idx]) return;
				var cp = (chunkIdx + e.loaded / e.total) / totalChunks;
				filePct = Math.round(cp * 100);
				$progBar.css('width', Math.min(Math.round(((editNextIdx - editSlots + cp) / editFiles.length) * 100), 99) + '%');
				var now = Date.now(), dt = (now - speedTs) / 1000;
				if (dt >= 0.5){ currentSpeed = (e.loaded - lastLoaded) / dt; lastLoaded = e.loaded; speedTs = now; }
				setBadge2($st, filePct, currentSpeed, 'uploading', idx);
			};
			xhr.onload = function(){
				if (cancelled || editCancelFlags[idx]) return;
				if (xhr.status < 200 || xhr.status >= 300){ onNetFail(); return; }
				var res; try{ res = JSON.parse(xhr.responseText); }catch(ex){ res = null; }
				if (!res){ onNetFail(); return; }
				if (res.success){
					if (res.data.done){ cleanup(); $stopBtn.hide(); setBadge2($st, 100, null, 'done', idx); onEditDone(idx, true, false); }
					else { retryDelay = 2000; retryStart = null; chunkIdx++; sendChunk(); }
				} else {
					var msg = (res.data && res.data.message) ? res.data.message : 'Error';
					cleanup(); $stopBtn.hide(); setBadge2($st, filePct, null, msg, idx); onEditDone(idx, false, false);
				}
			};
			xhr.onerror = onNetFail; xhr.ontimeout = onNetFail;
			xhr.open('POST', GV.ajax_url);
			xhr.setRequestHeader('Connection', 'close');
			xhr.send(fd);
		}
		sendChunk();
	}

	function setBadge2($el, pct, speed, state, idx){
		var p = '', s = '';
		if (state === 'uploading'){
			p = '<span class="gv-badge-uploading">' + pct + '%</span>';
			if (speed > 0) s = '&nbsp;<span class="gv-badge-speed">' + fmtSpeed2(speed) + '</span>';
		} else if (state === 'retry'){
			p = '<span class="gv-badge-pending">⏸ ' + pct + '%</span>';
			s = '&nbsp;<span class="gv-badge-speed">Retrying…</span>';
		} else if (state === 'done'){
			p = '<span class="gv-badge-done">✓ Done</span>';
		} else if (state === 'failed'){
			p = '<span class="gv-badge-error">✗ Failed</span>';
		} else {
			p = '<span class="gv-badge-error">✗ ' + (state || 'Error') + '</span>';
		}
		$el.html(p + s);
	}
	function fmtSpeed2(bps){ if (bps < 1024) return bps.toFixed(0)+' B/s'; if (bps < 1048576) return (bps/1024).toFixed(1)+' KB/s'; return (bps/1048576).toFixed(2)+' MB/s'; }
	function formatBytes2(b){ if (b < 1024) return b+' B'; if (b < 1048576) return (b/1024).toFixed(1)+' KB'; return (b/1048576).toFixed(1)+' MB'; }
	function escHtml(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

})(jQuery);
