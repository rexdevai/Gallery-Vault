/* Gallery Vault Shortcode JS v2.2.0
 * - Parallel uploads (max 3 concurrent slots)
 * - Cancel button per file with server-side chunk cleanup
 * - Retry button on network failure
 * - Resume from correct chunk after reconnect
 */
(function ($) {
	'use strict';

	var LS_KEY       = 'gv_my_galleries';
	var MAX_PARALLEL = 3;   // concurrent upload slots
	var CHUNK_SIZE   = 5 * 1024 * 1024;
	var MAX_RETRY_MS = 5 * 60 * 1000;

	$(document).ready(function () {
		$('[data-gv-prefix]').each(function () {
			var $w   = $(this);
			var p    = $w.data('gv-prefix') || '';
			var ajax = $w.data('gv-ajax')   || '';
			var nc   = $w.data('gv-nonce')  || '';
			if (p && ajax && nc) initInstance(p, ajax, nc);
		});
	});

	/* ================================================================
	   PER-INSTANCE INIT
	================================================================ */
	function initInstance(p, ajaxUrl, nonce) {

		var files       = [];    // File objects queued
		var gallery     = null;
		var images      = [];    // successfully uploaded items
		var lbImgs      = [];
		var lbIdx       = 0;

		/* Upload orchestration state */
		var uploadSlots    = 0;   // active concurrent uploads
		var nextFileIdx    = 0;   // next file index to dispatch
		var failedCount    = 0;
		var batchDone      = false;
		var cancelFlags    = {};  // { fileIndex: true } → file is being cancelled
		var activeXhrs     = {};  // { fileIndex: xhr } → current xhr for each file

		/* Elements */
		var $dz       = $('#' + p + '-dropzone');
		var $input    = $('#' + p + '-file');
		var $queue    = $('#' + p + '-queue');
		var $qList    = $('#' + p + '-queue-list');
		var $qCount   = $('#' + p + '-queue-count');
		var $actWrap  = $('#' + p + '-upload-action');
		var $start    = $('#' + p + '-start');
		var $prog     = $('#' + p + '-progress');
		var $progBar  = $('#' + p + '-progress-bar');
		var $progTxt  = $('#' + p + '-progress-text');
		var $progCnt  = $('#' + p + '-progress-cnt');
		var $err      = $('#' + p + '-error');
		var $panUp    = $('#' + p + '-upload');
		var $panGal   = $('#' + p + '-gallery');
		var $galTitle = $('#' + p + '-gal-title');
		var $shareUrl = $('#' + p + '-share-url');
		var $copyBtn  = $('#' + p + '-copy');
		var $openBtn  = $('#' + p + '-open');
		var $dlAll    = $('#' + p + '-dl-all');
		var $newBtn   = $('#' + p + '-new');
		var $grid     = $('#' + p + '-grid');
		var $myGal    = $('#' + p + '-mygal');
		var $mgList   = $('#' + p + '-mg-list');
		var $mgClear  = $('#' + p + '-mg-clear');
		var $lb       = $('#' + p + '-lb');
		var $lbBg     = $('#' + p + '-lb-bg');
		var $lbClose  = $('#' + p + '-lb-close');
		var $lbPrev   = $('#' + p + '-lb-prev');
		var $lbNext   = $('#' + p + '-lb-next');
		var $lbImg    = $('#' + p + '-lb-img');
		var $lbCnt    = $('#' + p + '-lb-cnt');
		var $lbDl     = $('#' + p + '-lb-dl');

		if (!$input.length) return;

		/* ── Drag & drop ── */
		$dz.on('dragover dragenter', function (e) { e.preventDefault(); $dz.addClass('gv-dz-over'); });
		$dz.on('dragleave drop',     function (e) { e.preventDefault(); $dz.removeClass('gv-dz-over'); });
		$dz.on('drop', function (e) {
			var dt = e.originalEvent.dataTransfer;
			if (dt && dt.files) addFiles(dt.files);
		});

		$input.on('change', function () { addFiles(this.files); try { this.value = ''; } catch(e) {} });

		/* ================================================================
		   FILE QUEUE
		================================================================ */
		function addFiles(fileList) {
			var i, f, j, dup;
			for (i = 0; i < fileList.length; i++) {
				f = fileList[i];
				if (f.type.indexOf('image/') !== 0 && f.type.indexOf('video/') !== 0) continue;
				dup = false;
				for (j = 0; j < files.length; j++) {
					if (files[j] && files[j].name === f.name && files[j].size === f.size) { dup = true; break; }
				}
				if (!dup) files.push(f);
			}
			renderQueue();
		}

		function renderQueue() {
			$qList.empty();
			var visible = files.filter(function(f){ return f !== null; });
			if (!visible.length) { $queue.hide(); $actWrap.hide(); return; }

			$.each(files, function (i, f) {
				if (!f) return; // cancelled slot
				var isVid     = f.type.indexOf('video/') === 0;
				var thumbHtml = isVid
					? '<span style="font-size:26px;line-height:44px;display:block;text-align:center;">🎬</span>'
					: '<img src="' + esc(URL.createObjectURL(f)) + '" alt="" style="width:100%;height:100%;object-fit:cover;">';
				$qList.append(
					'<div class="gv-sc-qi-item" id="' + p + '-qi-row-' + i + '">' +
					'<div class="gv-sc-qi-thumb">' + thumbHtml + '</div>' +
					'<div class="gv-sc-qi-info">' +
					'  <span class="gv-sc-qi-name">' + esc(f.name) + '</span>' +
					'  <span class="gv-sc-qi-size">' + fmt(f.size) + '</span>' +
					'</div>' +
					'<div class="gv-sc-qi-status" id="' + p + '-qi-' + i + '">' +
					'  <span class="gv-sc-badge gv-sc-badge--pending">Pendiente</span>' +
					'</div>' +
					/* Remove button (pre-upload) */
					'<button class="gv-sc-qi-remove" type="button" data-i="' + i + '" title="Quitar">✕</button>' +
					/* Stop button (during upload — hidden until upload starts) */
					'<button class="gv-sc-qi-stop" type="button" data-i="' + i + '" title="Cancelar subida" style="display:none;">⏹</button>' +
					'</div>'
				);
			});

			$qCount.text(visible.length);
			$queue.show();
			$actWrap.show();
		}

		/* Remove before upload starts */
		$(document).on('click', '#' + p + '-queue-list .gv-sc-qi-remove', function () {
			var idx = parseInt($(this).data('i'), 10);
			files[idx] = null;
			var visible = files.filter(function(f){ return f !== null; });
			if (!visible.length) { files = []; renderQueue(); return; }
			renderQueue();
		});

		/* Stop during upload */
		$(document).on('click', '#' + p + '-queue-list .gv-sc-qi-stop', function () {
			var idx = parseInt($(this).data('i'), 10);
			if (!confirm('¿Cancelar la subida de "' + (files[idx] ? files[idx].name : 'este archivo') + '"?')) return;
			cancelFile(idx);
		});

		function cancelFile(idx) {
			cancelFlags[idx] = true;

			/* Abort active XHR for this file if any */
			if (activeXhrs[idx]) {
				try { activeXhrs[idx].abort(); } catch(e) {}
				delete activeXhrs[idx];
			}

			/* Ask server to delete any chunks already saved */
			var uploadId = fileUploadIds[idx];
			if (uploadId && gallery) {
				var fd = new FormData();
				fd.append('action',     'gv_pub_cancel_upload');
				fd.append('nonce',      nonce);
				fd.append('upload_id',  uploadId);
				fd.append('edit_token', gallery.edit_token || '');
				var cx = new XMLHttpRequest();
				cx.open('POST', ajaxUrl);
				cx.send(fd);
			}

			/* Remove row from DOM and null the file slot */
			$('#' + p + '-qi-row-' + idx).fadeOut(200, function () { $(this).remove(); });
			files[idx] = null;

			/* Update count */
			var visible = files.filter(function(f){ return f !== null; });
			$qCount.text(visible.length);
		}

		/* ================================================================
		   UPLOAD ORCHESTRATION — parallel with MAX_PARALLEL slots
		================================================================ */

		/* Track uploadId per file index so cancel can clean up server chunks */
		var fileUploadIds = {};

		$start.on('click', function () {
			var visible = files.filter(function(f){ return f !== null; });
			if (!visible.length) return;
			$start.prop('disabled', true);
			$prog.show();
			$progTxt.text('Creando galería…');

			$.post(ajaxUrl, {
				action: 'gv_pub_create_gallery',
				nonce:  nonce,
				title:  $('#' + p + '-title').val().trim(),
			}, function (res) {
				if (!res.success) {
					showErr((res.data && res.data.message) || 'Error al crear galería');
					$start.prop('disabled', false);
					return;
				}
				gallery      = res.data;
				images       = [];
				failedCount  = 0;
				batchDone    = false;
				uploadSlots  = 0;
				nextFileIdx  = 0;
				cancelFlags  = {};
				activeXhrs   = {};
				fileUploadIds = {};

				/* Switch remove buttons to stop buttons */
				$qList.find('.gv-sc-qi-remove').hide();
				$qList.find('.gv-sc-qi-stop').show();

				/* Dispatch up to MAX_PARALLEL files immediately */
				dispatchNext();
			}).fail(function () {
				showErr('Error de conexión');
				$start.prop('disabled', false);
			});
		});

		function dispatchNext() {
			/* Keep filling slots while there are files and slots available */
			while (uploadSlots < MAX_PARALLEL && nextFileIdx < files.length) {
				var idx = nextFileIdx++;
				if (!files[idx] || cancelFlags[idx]) {
					/* Null/cancelled slot — count as done */
					onFileFinished(idx, false, null, true /* was_cancelled */);
					continue;
				}
				uploadSlots++;
				doUploadFile(idx);
			}
		}

		function onFileFinished(idx, success, data, wasCancelled) {
			if (!wasCancelled) {
				uploadSlots--;
				if (success) images.push(data);
				else if (!cancelFlags[idx]) failedCount++;
			}

			/* Update overall progress text */
			var done    = images.length + failedCount;
			var total   = files.filter(function(f){ return f !== null; }).length;
			var pct     = total > 0 ? Math.round((done / files.length) * 100) : 100;
			$progBar.css('width', Math.min(pct, 99) + '%');
			$progCnt.text(done + ' / ' + files.length);

			/* Try to dispatch more */
			dispatchNext();

			/* Check if batch is complete */
			if (nextFileIdx >= files.length && uploadSlots === 0) {
				finishBatch();
			}
		}

		function finishBatch() {
			batchDone = true;
			$progBar.css('width', '100%');

			if (images.length === 0 && failedCount > 0) {
				showErr('No se subió ningún archivo. Usa ↺ Reintentar en cada fila fallida.');
				$start.prop('disabled', false);
				$prog.hide();
			} else if (failedCount > 0) {
				$progTxt.text('Completado con ' + failedCount + ' error(es). Usa ↺ Reintentar en los fallidos.');
				saveLs(gallery, images);
				showGallery();
				renderMy();
			} else {
				$progTxt.text('¡Listo!');
				setTimeout(function () { saveLs(gallery, images); showGallery(); renderMy(); }, 600);
			}
		}

		/* ── Manual retry (after auto-retry exhausted) ── */
		$(document).on('click', '#' + p + '-queue-list .gv-sc-retry-btn', function () {
			var idx = parseInt($(this).data('retry-idx'), 10);
			if (!files[idx]) return;
			delete cancelFlags[idx];
			failedCount--;
			uploadSlots++;
			doUploadFile(idx, true /* isManualRetry */);
		});

		/* ================================================================
		   UPLOAD A SINGLE FILE — chunked, with retry and cancel support
		================================================================ */
		function doUploadFile(i, isManualRetry) {
			var f           = files[i];
			var $badge      = $('#' + p + '-qi-' + i);
			var $stopBtn    = $('#' + p + '-qi-row-' + i + ' .gv-sc-qi-stop');
			var totalChunks = Math.ceil(f.size / CHUNK_SIZE);
			var uploadId    = Math.random().toString(36).substr(2, 12);
			fileUploadIds[i] = uploadId;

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
			setBadge($badge, 0, null, 'uploading', i);
			$progTxt.text('Subiendo ' + f.name);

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
				delete activeXhrs[i];
			}

			function checkAndResume() {
				setBadge($badge, filePct, null, 'uploading', i);
				var cfd = new FormData();
				cfd.append('action',       'gv_pub_check_upload');
				cfd.append('nonce',        nonce);
				cfd.append('upload_id',    uploadId);
				cfd.append('total_chunks', totalChunks);
				cfd.append('edit_token',   gallery.edit_token || '');
				var cx = new XMLHttpRequest();
				cx.onload = function () {
					if (cancelled || cancelFlags[i]) return;
					var r; try { r = JSON.parse(cx.responseText); } catch(e) { r = null; }
					if (r && r.success && typeof r.data.next_chunk === 'number') chunkIndex = r.data.next_chunk;
					sendChunk();
				};
				cx.onerror = function () { if (!cancelled && !cancelFlags[i]) sendChunk(); };
				cx.open('POST', ajaxUrl);
				cx.send(cfd);
			}

			function onNetworkFailure() {
				if (cancelled || cancelFlags[i]) return;
				if (retryStart === null) retryStart = Date.now();
				var elapsed   = Date.now() - retryStart;
				var nextDelay = retryDelay;

				if (elapsed + nextDelay > MAX_RETRY_MS) {
					cleanup();
					$stopBtn.hide();
					setBadge($badge, filePct, null, 'failed', i);
					onFileFinished(i, false, null, false);
					return;
				}

				setBadge($badge, filePct, null, 'retry', i);
				retryDelay = Math.min(retryDelay * 2, 30000);
				retryTimer = setTimeout(function () {
					retryTimer = null; currentSpeed = 0; lastLoaded = 0; speedTs = Date.now();
					checkAndResume();
				}, nextDelay);
			}

			function sendChunk() {
				if (cancelled || cancelFlags[i]) return;

				var start = chunkIndex * CHUNK_SIZE;
				var end   = Math.min(start + CHUNK_SIZE, f.size);
				var blob  = f.slice(start, end);

				var fd = new FormData();
				fd.append('action',       'gv_pub_upload_chunk');
				fd.append('nonce',        nonce);
				fd.append('gallery_id',   gallery.gallery_id);
				fd.append('upload_id',    uploadId);
				fd.append('chunk_index',  chunkIndex);
				fd.append('total_chunks', totalChunks);
				fd.append('orig_name',    f.name);
				fd.append('mime_type',    f.type);
				fd.append('total_size',   f.size);
				fd.append('chunk',        blob);

				var xhr = new XMLHttpRequest();
				xhr.timeout = 90000;
				activeXhrs[i] = xhr;

				xhr.upload.onprogress = function (e) {
					if (!e.lengthComputable || cancelled || cancelFlags[i]) return;
					var chunkPct = (chunkIndex + e.loaded / e.total) / totalChunks;
					filePct      = Math.round(chunkPct * 100);
					var now = Date.now();
					var dt  = (now - speedTs) / 1000;
					if (dt >= 0.5) {
						currentSpeed = (e.loaded - lastLoaded) / dt;
						lastLoaded = e.loaded; speedTs = now;
					}
					setBadge($badge, filePct, currentSpeed, 'uploading', i);
				};

				xhr.onload = function () {
					if (cancelled || cancelFlags[i]) return;
					console.log('[GV] chunk=' + chunkIndex + ' file=' + i + ' status=' + xhr.status);

					if (xhr.status < 200 || xhr.status >= 300) { onNetworkFailure(); return; }

					var res;
					try { res = JSON.parse(xhr.responseText); } catch(ex) { res = null; }
					if (!res) { onNetworkFailure(); return; }

					if (res.success) {
						if (res.data.done) {
							cleanup();
							$stopBtn.hide();
							setBadge($badge, 100, null, 'done', i);
							onFileFinished(i, true, res.data, false);
						} else {
							retryDelay = 2000; retryStart = null;
							chunkIndex++;
							sendChunk();
						}
					} else {
						var msg = (res.data && res.data.message) ? res.data.message : 'Error del servidor';
						cleanup();
						$stopBtn.hide();
						setBadge($badge, filePct, null, msg, i);
						onFileFinished(i, false, null, false);
					}
				};

				xhr.onerror   = onNetworkFailure;
				xhr.ontimeout = onNetworkFailure;

				xhr.open('POST', ajaxUrl);
				/* Force fresh TCP connection per chunk — avoids LiteSpeed keep-alive request limit */
				xhr.setRequestHeader('Connection', 'close');
				xhr.send(fd);
			}

			sendChunk();
		}

		/* ================================================================
		   GALLERY PANEL
		================================================================ */
		var editMode    = false;  // are checkboxes visible?
		var scEditFiles = [];
		var scEditSlots = 0, scEditNext = 0, scEditFailed = 0;
		var scEditCancel = {}, scEditXhrs = {}, scEditIds = {};

		/* Extra elements for edit mode */
		var $editToggle  = $('#' + p + '-edit-toggle');
		var $bulkBar     = $('#' + p + '-bulk-bar');
		var $bulkSelCnt  = $('#' + p + '-bulk-count');
		var $bulkDel     = $('#' + p + '-bulk-delete');
		var $selectAll   = $('#' + p + '-select-all');
		var $addMoreWrap = $('#' + p + '-add-more-wrap');
		var $addMoreFile = $('#' + p + '-add-more-file');
		var $addMoreQ    = $('#' + p + '-add-more-queue');
		var $addMoreQList= $('#' + p + '-add-more-qlist');
		var $addMoreQCnt = $('#' + p + '-add-more-qcount');
		var $addMoreStart= $('#' + p + '-add-more-start');
		var $addMoreProg = $('#' + p + '-add-more-prog');
		var $addMoreBar  = $('#' + p + '-add-more-bar');
		var $addMoreTxt  = $('#' + p + '-add-more-txt');

		function showGallery() {
			$galTitle.text(gallery.title || 'Galería');
			$shareUrl.val(gallery.share_url);
			$openBtn.attr('href', gallery.share_url);
			$dlAll.attr('href', gallery.share_url + '/download-all');
			editMode = false;
			renderGrid(images);
			$panUp.hide();
			$panGal.show();
		}

		function renderGrid(imgs) {
			$grid.empty();
			lbImgs = imgs;
			$.each(imgs, function (idx, img) {
				var isVid    = img.is_video ? true : false;
				var mediaThu = isVid
					? '<video src="' + esc(img.url) + '" preload="metadata" style="width:100%;display:block;"></video>'
					: '<img src="' + esc(img.url) + '" alt="' + esc(img.orig_name) + '" loading="lazy">';
				var icon = isVid ? '▶' : '🔍';
				$grid.append(
					'<div class="gv-sc-gitem" data-img-id="' + img.image_id + '">' +
					'<label class="gv-sc-gitem-check-wrap" style="display:none;">' +
					'<input type="checkbox" class="gv-sc-gitem-check" value="' + img.image_id + '">' +
					'</label>' +
					'<div class="gv-sc-gitem-inner">' + mediaThu +
					'<div class="gv-sc-gitem-over">' +
					'<button class="gv-sc-gitem-btn gv-lb-t" type="button" data-i="' + idx + '">' + icon + '</button>' +
					'<a href="' + esc(img.download_url) + '" class="gv-sc-gitem-btn">⬇</a>' +
					'</div></div>' +
					'<div class="gv-sc-gitem-cap">' + (isVid ? '🎬 ' : '') + esc(img.orig_name) + '</div>' +
					'</div>'
				);
			});
		}

		/* Edit toggle button */
		$editToggle.on('click', function () {
			editMode = !editMode;
			$grid.find('.gv-sc-gitem-check-wrap').toggle(editMode);
			$selectAll.closest('label').toggle(editMode);
			$addMoreWrap.toggle(editMode);
			$bulkBar.hide();
			if (!editMode) {
				$grid.find('.gv-sc-gitem-check').prop('checked', false);
				$grid.find('.gv-sc-gitem').removeClass('gv-sc-gitem-selected');
				$selectAll.prop('checked', false).prop('indeterminate', false);
				scEditFiles = [];
				$addMoreQ.hide();
				$addMoreProg.hide();
			}
			$(this).text(editMode ? '✕ Cancelar' : '✏️ Editar');
		});

		/* Select all */
		$selectAll.on('change', function () {
			$grid.find('.gv-sc-gitem-check').prop('checked', this.checked);
			$grid.find('.gv-sc-gitem').toggleClass('gv-sc-gitem-selected', this.checked);
			updateScBulkBar();
		});

		$grid.on('change', '.gv-sc-gitem-check', function () {
			$(this).closest('.gv-sc-gitem').toggleClass('gv-sc-gitem-selected', this.checked);
			var total   = $grid.find('.gv-sc-gitem-check').length;
			var checked = $grid.find('.gv-sc-gitem-check:checked').length;
			$selectAll.prop('indeterminate', checked > 0 && checked < total);
			$selectAll.prop('checked', checked === total && total > 0);
			updateScBulkBar();
		});

		function updateScBulkBar() {
			var n = $grid.find('.gv-sc-gitem-check:checked').length;
			if (n > 0) { $bulkSelCnt.text(n); $bulkBar.show(); }
			else { $bulkBar.hide(); }
		}

		/* Bulk delete */
		$bulkDel.on('click', function () {
			var ids = $grid.find('.gv-sc-gitem-check:checked').map(function(){ return $(this).val(); }).get();
			if (!ids.length) return;
			var total = $grid.find('.gv-sc-gitem').length;
			var msg   = ids.length === total
				? 'Se borrarán TODOS los items. La galería también se eliminará. ¿Confirmar?'
				: 'Eliminar los ' + ids.length + ' items seleccionados?';
			if (!confirm(msg)) return;

			$.post(ajaxUrl, {
				action:      'gv_pub_bulk_delete_images',
				nonce:       nonce,
				edit_token:  gallery.edit_token || '',
				share_token: gallery.share_token || '',
				image_ids:   ids,
			}, function (res) {
				if (!res.success) { alert(res.data && res.data.message ? res.data.message : 'Error'); return; }
				if (res.data.gallery_deleted) {
					/* Remove from localStorage and return to upload panel */
					var list = loadLs().filter(function(g){ return g.token !== gallery.share_token; });
					try { localStorage.setItem(LS_KEY, JSON.stringify(list)); } catch(e) {}
					$panGal.hide(); $panUp.show();
					renderMy();
					return;
				}
				$.each(ids, function(_, id){
					$grid.find('.gv-sc-gitem[data-img-id="' + id + '"]').fadeOut(150, function(){ $(this).remove(); });
					images = images.filter(function(img){ return String(img.image_id) !== String(id); });
				});
				$bulkBar.hide();
				$selectAll.prop('checked', false).prop('indeterminate', false);
				saveLs(gallery, images);
				renderMy();
			});
		});

		/* Add-more files */
		$addMoreFile.on('change', function(){ addScEditFiles(this.files); this.value = ''; });

		function addScEditFiles(fileList) {
			for (var i = 0; i < fileList.length; i++) {
				var f = fileList[i];
				if (f.type.indexOf('image/') !== 0 && f.type.indexOf('video/') !== 0) continue;
				var dup = false;
				for (var j = 0; j < scEditFiles.length; j++) {
					if (scEditFiles[j] && scEditFiles[j].name === f.name && scEditFiles[j].size === f.size){ dup = true; break; }
				}
				if (!dup) scEditFiles.push(f);
			}
			renderScEditQueue();
		}

		function renderScEditQueue() {
			$addMoreQList.empty();
			var visible = scEditFiles.filter(function(f){ return f !== null; });
			if (!visible.length){ $addMoreQ.hide(); return; }
			$.each(scEditFiles, function(idx, f){
				if (!f) return;
				var isVid = f.type.indexOf('video/') === 0;
				var thumb = isVid ? '🎬' : '<img src="' + esc(URL.createObjectURL(f)) + '" style="width:100%;height:100%;object-fit:cover;" alt="">';
				$addMoreQList.append(
					'<div class="gv-sc-qi-item">' +
					'<div class="gv-sc-qi-thumb">' + thumb + '</div>' +
					'<div class="gv-sc-qi-info"><span class="gv-sc-qi-name">' + esc(f.name) + '</span><span class="gv-sc-qi-size">' + fmt(f.size) + '</span></div>' +
					'<div class="gv-sc-qi-status" id="' + p + '-ed-st-' + idx + '"><span class="gv-sc-badge gv-sc-badge--pending">Pendiente</span></div>' +
					'<button class="gv-sc-am-remove" type="button" data-idx="' + idx + '">✕</button>' +
					'</div>'
				);
			});
			$addMoreQCnt.text(visible.length);
			$addMoreQ.show();
		}

		$(document).on('click', '#' + p + '-add-more-qlist .gv-sc-am-remove', function(){
			scEditFiles[parseInt($(this).data('idx'),10)] = null;
			renderScEditQueue();
		});

		$addMoreStart.on('click', function(){
			var visible = scEditFiles.filter(function(f){ return f !== null; });
			if (!visible.length) return;
			$(this).prop('disabled', true);
			$addMoreProg.show();
			$addMoreTxt.text('Subiendo…');
			scEditSlots = 0; scEditNext = 0; scEditFailed = 0;
			scEditCancel = {}; scEditXhrs = {}; scEditIds = {};
			dispatchScEdit();
		});

		function dispatchScEdit() {
			while (scEditSlots < MAX_PARALLEL && scEditNext < scEditFiles.length) {
				var idx = scEditNext++;
				if (!scEditFiles[idx] || scEditCancel[idx]) { onScEditDone(idx, false, true); continue; }
				scEditSlots++;
				doScEditUpload(idx);
			}
		}

		function onScEditDone(idx, success, wasCancelled) {
			if (!wasCancelled) {
				scEditSlots--;
				if (success && arguments[2] !== true) {} // images pushed inside doScEditUpload
				if (!success && !scEditCancel[idx]) scEditFailed++;
			}
			dispatchScEdit();
			if (scEditNext >= scEditFiles.length && scEditSlots === 0) {
				$addMoreBar.css('width', '100%');
				$addMoreTxt.text(scEditFailed > 0 ? 'Completado con ' + scEditFailed + ' error(es).' : '¡Listo!');
				$addMoreStart.prop('disabled', false);
				saveLs(gallery, images);
				renderGrid(images);
				renderMy();
			}
		}

		function doScEditUpload(idx) {
			var f           = scEditFiles[idx];
			var $st         = $('#' + p + '-ed-st-' + idx);
			var totalChunks = Math.ceil(f.size / CHUNK_SIZE);
			var uploadId    = Math.random().toString(36).substr(2, 12);
			scEditIds[idx]  = uploadId;

			var chunkIndex = 0, retryDelay = 2000, retryStart = null, retryTimer = null;
			var speedTs = Date.now(), lastLoaded = 0, currentSpeed = 0, filePct = 0, cancelled = false;

			function cleanup(){ cancelled = true; if (retryTimer){clearTimeout(retryTimer);retryTimer=null;} delete scEditXhrs[idx]; }

			function onNetFail(){
				if (cancelled || scEditCancel[idx]) return;
				if (retryStart === null) retryStart = Date.now();
				if (Date.now() - retryStart + retryDelay > MAX_RETRY_MS){ cleanup(); $st.html('<span class="gv-sc-badge gv-sc-badge--error">✗ Error</span>'); onScEditDone(idx, false, false); return; }
				$st.html('<span class="gv-sc-badge gv-sc-badge--pending">⏸ ' + filePct + '%</span>');
				retryDelay = Math.min(retryDelay * 2, 30000);
				retryTimer = setTimeout(function(){ retryTimer = null; sendChunk(); }, retryDelay);
			}

			function sendChunk(){
				if (cancelled || scEditCancel[idx]) return;
				var start = chunkIndex * CHUNK_SIZE, end = Math.min(start + CHUNK_SIZE, f.size);
				var fd = new FormData();
				fd.append('action', 'gv_pub_upload_chunk'); fd.append('nonce', nonce);
				fd.append('gallery_id', gallery.gallery_id); fd.append('upload_id', uploadId); fd.append('edit_token', gallery.edit_token || '');
				fd.append('chunk_index', chunkIndex); fd.append('total_chunks', totalChunks);
				fd.append('orig_name', f.name); fd.append('mime_type', f.type); fd.append('total_size', f.size);
				fd.append('chunk', f.slice(start, end));

				var xhr = new XMLHttpRequest(); xhr.timeout = 90000; scEditXhrs[idx] = xhr;
				xhr.upload.onprogress = function(e){
					if (!e.lengthComputable || cancelled || scEditCancel[idx]) return;
					var cp = (chunkIndex + e.loaded/e.total) / totalChunks;
					filePct = Math.round(cp * 100);
					$addMoreBar.css('width', Math.min(Math.round(((scEditNext - scEditSlots + cp) / scEditFiles.length) * 100), 99) + '%');
					$st.html('<span class="gv-sc-badge gv-sc-badge--uploading">' + filePct + '%</span>');
				};
				xhr.onload = function(){
					if (cancelled || scEditCancel[idx]) return;
					if (xhr.status < 200 || xhr.status >= 300){ onNetFail(); return; }
					var res; try{ res = JSON.parse(xhr.responseText); }catch(ex){ res = null; }
					if (!res){ onNetFail(); return; }
					if (res.success){
						if (res.data.done){
							cleanup();
							$st.html('<span class="gv-sc-badge gv-sc-badge--done">✓ Ok</span>');
							images.push(res.data);
							onScEditDone(idx, true, false);
						} else { retryDelay = 2000; retryStart = null; chunkIndex++; sendChunk(); }
					} else {
						var msg = (res.data && res.data.message) ? res.data.message : 'Error';
						cleanup(); $st.html('<span class="gv-sc-badge gv-sc-badge--error">✗ ' + esc(msg) + '</span>');
						onScEditDone(idx, false, false);
					}
				};
				xhr.onerror = onNetFail; xhr.ontimeout = onNetFail;
				xhr.open('POST', ajaxUrl);
				xhr.setRequestHeader('Connection', 'close');
				xhr.send(fd);
			}
			sendChunk();
		}

		$grid.on('click', '.gv-lb-t', function () { openLb(parseInt($(this).data('i'), 10)); });

		$copyBtn.on('click', function () {
			var u = $shareUrl.val(); if (!u) return;
			if (navigator.clipboard) {
				navigator.clipboard.writeText(u).then(function () {
					$copyBtn.text('✅ ¡Copiado!');
					setTimeout(function () { $copyBtn.text('📋 Copiar'); }, 2000);
				});
			} else {
				$shareUrl[0].select(); document.execCommand('copy');
				$copyBtn.text('✅ Copiado'); setTimeout(function () { $copyBtn.text('📋 Copiar'); }, 2000);
			}
		});

		$newBtn.on('click', function () {
			files = []; gallery = null; images = [];
			cancelFlags = {}; activeXhrs = {}; fileUploadIds = {};
			$('#' + p + '-title').val('');
			$qList.empty(); $queue.hide(); $actWrap.hide();
			$progBar.css('width', '0%'); $start.prop('disabled', false);
			$prog.hide(); $err.hide();
			$panGal.hide(); $panUp.show();
		});

		/* ── Lightbox ── */
		function openLb(i) {
			lbIdx = i; var img = lbImgs[i];
			$lbImg.css('opacity', 0).attr('src', img.url);
			$lbImg.off('load.gv').on('load.gv', function () { $lbImg.css('opacity', 1); });
			$lbDl.attr('href', img.download_url);
			$lbCnt.text((i + 1) + ' / ' + lbImgs.length);
			$lbPrev.toggle(i > 0); $lbNext.toggle(i < lbImgs.length - 1);
			$lb.css('display', 'flex').attr('aria-hidden', 'false');
			$('body').css('overflow', 'hidden');
		}
		function closeLb() { $lb.hide().attr('aria-hidden', 'true'); $('body').css('overflow', ''); }
		$lbClose.on('click', closeLb); $lbBg.on('click', closeLb);
		$lbPrev.on('click', function () { if (lbIdx > 0) openLb(lbIdx - 1); });
		$lbNext.on('click', function () { if (lbIdx < lbImgs.length - 1) openLb(lbIdx + 1); });
		$(document).on('keydown.gv_' + p, function (e) {
			if (!$lb.is(':visible')) return;
			if (e.key === 'Escape') closeLb();
			if (e.key === 'ArrowLeft'  && lbIdx > 0)                  openLb(lbIdx - 1);
			if (e.key === 'ArrowRight' && lbIdx < lbImgs.length - 1) openLb(lbIdx + 1);
		});

		/* ── My Galleries ── */
		function loadLs() { try { return JSON.parse(localStorage.getItem(LS_KEY)) || []; } catch(e) { return []; } }
		function saveLs(g, imgs) {
			var list = loadLs().filter(function (x) { return x.token !== g.share_token; });
			list.unshift({ token: g.share_token, url: g.share_url, title: g.title || '', count: imgs.length, thumb: imgs.length ? imgs[0].url : '', date: new Date().toISOString(), edit_token: g.edit_token || '' });
			if (list.length > 50) list = list.slice(0, 50);
			try { localStorage.setItem(LS_KEY, JSON.stringify(list)); } catch(e) {}
		}
		function renderMy() {
			var list = loadLs(); if (!list.length) { $myGal.hide(); return; }
			$myGal.show(); $mgList.empty();
			$.each(list, function (i, g) {
				var d = g.date ? new Date(g.date).toLocaleDateString() : '';
				var t = g.thumb ? '<img src="' + esc(g.thumb) + '" loading="lazy" alt="">' : '🖼️';
				$mgList.append(
					'<div class="gv-sc-mg-row">' +
					'<div class="gv-sc-mg-thumb">' + t + '</div>' +
					'<div class="gv-sc-mg-info"><strong class="gv-sc-mg-name">' + esc(g.title || '(Sin título)') + '</strong><small class="gv-sc-mg-meta">' + g.count + ' · ' + d + '</small></div>' +
					'<div class="gv-sc-mg-btns">' +
					'<button type="button" class="gv-sc-mg-btn" data-load="' + esc(g.token) + '">Ver</button>' +
					'<a href="' + esc(g.url) + '" target="_blank" class="gv-sc-mg-btn">↗</a>' +
					'<button type="button" class="gv-sc-mg-btn gv-sc-mg-btn--rm" data-rm="' + esc(g.token) + '">✕</button>' +
					'</div></div>'
				);
			});
		}
		$mgList.on('click', '[data-load]', function () {
			var token      = String($(this).data('load'));
			var lsEntry    = loadLs().filter(function(g){ return g.token === token; })[0] || {};
			$.post(ajaxUrl, { action: 'gv_pub_gallery_data', nonce: nonce, token: token }, function (res) {
				if (!res.success) { showErr('No se pudo cargar la galería'); return; }
				var d = res.data;
				gallery = { gallery_id: d.gallery_id, share_url: d.share_url, share_token: token, title: d.title, edit_token: lsEntry.edit_token || '' };
				images  = d.images; showGallery();
			});
		});
		$mgList.on('click', '[data-rm]', function () {
			var t = String($(this).data('rm'));
			var l = loadLs().filter(function (g) { return g.token !== t; });
			try { localStorage.setItem(LS_KEY, JSON.stringify(l)); } catch(e) {}
			renderMy();
		});
		$mgClear.on('click', function () { try { localStorage.removeItem(LS_KEY); } catch(e) {} renderMy(); });

		/* ── Helpers ── */
		function setBadge($b, pct, speed, state, fileIdx) {
			var pctHtml = '', spdHtml = '';
			switch (state) {
				case 'uploading':
					pctHtml = '<span class="gv-sc-badge gv-sc-badge--uploading">' + pct + '%</span>';
					if (speed !== null && speed > 0)
						spdHtml = '<span class="gv-sc-badge gv-sc-badge--speed">' + fmtSpeed(speed) + '</span>';
					break;
				case 'retry':
					pctHtml = '<span class="gv-sc-badge gv-sc-badge--pending">⏸ ' + pct + '%</span>';
					spdHtml = '<span class="gv-sc-badge gv-sc-badge--speed">Reintentando…</span>';
					break;
				case 'done':
					pctHtml = '<span class="gv-sc-badge gv-sc-badge--done">✓ Ok</span>';
					break;
				case 'failed':
					pctHtml = '<span class="gv-sc-badge gv-sc-badge--error">✗ Sin conexión</span>';
					spdHtml = '<button class="gv-sc-retry-btn" type="button" data-retry-idx="' + fileIdx + '">↺ Reintentar</button>';
					break;
				default:
					pctHtml = '<span class="gv-sc-badge gv-sc-badge--error">✗ ' + esc(String(state)) + '</span>';
					break;
			}
			$b.html(pctHtml + (spdHtml ? '&nbsp;' + spdHtml : ''));
		}

		function fmtSpeed(bps) {
			if (bps < 1024)    return bps.toFixed(0) + ' B/s';
			if (bps < 1048576) return (bps / 1024).toFixed(1) + ' KB/s';
			return (bps / 1048576).toFixed(2) + ' MB/s';
		}
		function showErr(msg) { $err.text(msg).show(); }
		function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
		function fmt(b) { if (b < 1024) return b + ' B'; if (b < 1048576) return (b/1024).toFixed(1)+' KB'; return (b/1048576).toFixed(1)+' MB'; }

		renderMy();
	}

})(jQuery);
