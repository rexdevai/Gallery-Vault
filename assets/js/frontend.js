/* Gallery Vault — Frontend JS (images + video) */
(function () {
	'use strict';

	var items        = [];
	var currentIndex = 0;

	var lb       = document.getElementById('gv-lightbox');
	var lbImg    = document.getElementById('gv-lb-img');
	var lbVideo  = document.getElementById('gv-lb-video');
	var lbClose  = document.getElementById('gv-lb-close');
	var lbPrev   = document.getElementById('gv-lb-prev');
	var lbNext   = document.getElementById('gv-lb-next');
	var lbDl     = document.getElementById('gv-lb-download');
	var lbCount  = document.getElementById('gv-lb-counter');

	if (!lb) return;

	/* ---- Build items list from grid ---- */
	function buildItems() {
		items = [];
		var cards = document.querySelectorAll('.gv-item');
		cards.forEach(function (card, idx) {
			var src  = card.getAttribute('data-src') || '';
			var type = card.getAttribute('data-type') || 'image'; // 'image' | 'video'
			var dl   = card.querySelector('.gv-dl-btn');
			items.push({
				src:  src,
				type: type,
				dl:   dl ? dl.href : '#',
				name: card.querySelector('.gv-item-name')
					? card.querySelector('.gv-item-name').textContent
					: '',
			});

			var btn = card.querySelector('.gv-lightbox-btn');
			if (btn) {
				(function (i) {
					btn.addEventListener('click', function () { openLightbox(i); });
				})(idx);
			}
		});
	}

	/* ---- Open / Close ---- */
	function openLightbox(idx) {
		currentIndex = idx;
		lb.classList.add('gv-lb-open');
		lb.setAttribute('aria-hidden', 'false');
		document.body.style.overflow = 'hidden';
		showMedia(currentIndex);
	}

	function closeLightbox() {
		lb.classList.remove('gv-lb-open');
		lb.setAttribute('aria-hidden', 'true');
		document.body.style.overflow = '';
		// Stop video playback
		if (lbVideo) { lbVideo.pause(); lbVideo.src = ''; lbVideo.style.display = 'none'; }
		if (lbImg)   { lbImg.src = '';   lbImg.style.display = 'none'; }
	}

	function showMedia(idx) {
		if (!items[idx]) return;
		var item = items[idx];

		lbDl.href = item.dl;
		lbCount.textContent = (idx + 1) + ' / ' + items.length;
		lbPrev.style.visibility = idx > 0 ? 'visible' : 'hidden';
		lbNext.style.visibility = idx < items.length - 1 ? 'visible' : 'hidden';

		if (item.type === 'video') {
			// Hide image, show video
			if (lbImg) { lbImg.style.display = 'none'; lbImg.src = ''; }
			lbVideo.style.display = 'block';
			lbVideo.src = item.src;
			lbVideo.load();
		} else {
			// Hide video, show image
			if (lbVideo) { lbVideo.pause(); lbVideo.style.display = 'none'; lbVideo.src = ''; }
			lbImg.style.display = 'block';
			lbImg.style.opacity = '0';
			lbImg.src = item.src;
			lbImg.onload = function () { lbImg.style.opacity = '1'; };
		}
	}

	/* ---- Navigation ---- */
	lbClose.addEventListener('click', closeLightbox);
	lb.querySelector('.gv-lb-backdrop').addEventListener('click', closeLightbox);

	lbPrev.addEventListener('click', function () {
		if (currentIndex > 0) { currentIndex--; showMedia(currentIndex); }
	});
	lbNext.addEventListener('click', function () {
		if (currentIndex < items.length - 1) { currentIndex++; showMedia(currentIndex); }
	});

	document.addEventListener('keydown', function (e) {
		if (!lb.classList.contains('gv-lb-open')) return;
		if (e.key === 'Escape')     closeLightbox();
		if (e.key === 'ArrowLeft'  && currentIndex > 0)                   { currentIndex--; showMedia(currentIndex); }
		if (e.key === 'ArrowRight' && currentIndex < items.length - 1)    { currentIndex++; showMedia(currentIndex); }
	});

	/* ---- Init ---- */
	document.addEventListener('DOMContentLoaded', function () {
		buildItems();
		// Staggered fade-in animation
		document.querySelectorAll('.gv-item').forEach(function (c, i) {
			c.style.animationDelay = (i * 0.05) + 's';
			c.classList.add('gv-item-animate');
		});

		/* ── Edit mode: check localStorage for matching edit_token ── */
		var page       = document.querySelector('.gv-page[data-share-token]');
		if (!page) return;

		var shareToken = page.getAttribute('data-share-token');
		var ajaxUrl    = page.getAttribute('data-ajax');
		var nonce      = page.getAttribute('data-nonce');
		var editToken  = '';

		try {
			var ls = JSON.parse(localStorage.getItem('gv_my_galleries') || '[]');
			var entry = ls.filter(function(g){ return g.token === shareToken; })[0];
			if (entry && entry.edit_token) editToken = entry.edit_token;
		} catch(e) {}

		if (!editToken) return; // not the creator on this browser — no edit button

		var editBtn    = document.getElementById('gv-fe-edit-btn');
		var editBar    = document.getElementById('gv-fe-edit-bar');
		var cancelBtn  = document.getElementById('gv-fe-edit-cancel');
		var selectAll  = document.getElementById('gv-fe-select-all');
		var selCount   = document.getElementById('gv-fe-sel-count');
		var bulkDel    = document.getElementById('gv-fe-bulk-del');
		var feCount    = document.getElementById('gv-fe-count');
		var editMode   = false;

		if (editBtn) editBtn.style.display = '';

		function getChecked() {
			return Array.from(document.querySelectorAll('.gv-fe-check:checked')).map(function(c){ return c.value; });
		}

		function updateSelCount() {
			var n = getChecked().length;
			selCount.textContent = n > 0 ? n + ' seleccionados' : '';
			bulkDel.style.display = n > 0 ? '' : 'none';
		}

		function enterEdit() {
			editMode = true;
			document.querySelectorAll('.gv-fe-check-wrap').forEach(function(el){ el.style.display = ''; });
			editBar.style.display = 'flex';
			editBtn.style.display = 'none';
		}

		function exitEdit() {
			editMode = false;
			document.querySelectorAll('.gv-fe-check-wrap').forEach(function(el){ el.style.display = 'none'; });
			document.querySelectorAll('.gv-fe-check').forEach(function(c){ c.checked = false; });
			document.querySelectorAll('.gv-item').forEach(function(el){ el.classList.remove('gv-item-selected'); });
			editBar.style.display = 'none';
			editBtn.style.display = '';
			if (selectAll) selectAll.checked = false;
		}

		if (editBtn)   editBtn.addEventListener('click', enterEdit);
		if (cancelBtn) cancelBtn.addEventListener('click', exitEdit);

		if (selectAll) {
			selectAll.addEventListener('change', function() {
				document.querySelectorAll('.gv-fe-check').forEach(function(c){ c.checked = selectAll.checked; });
				document.querySelectorAll('.gv-item').forEach(function(el){ el.classList.toggle('gv-item-selected', selectAll.checked); });
				updateSelCount();
			});
		}

		document.addEventListener('change', function(e) {
			if (!e.target.classList.contains('gv-fe-check')) return;
			e.target.closest('.gv-item').classList.toggle('gv-item-selected', e.target.checked);
			var total   = document.querySelectorAll('.gv-fe-check').length;
			var checked = document.querySelectorAll('.gv-fe-check:checked').length;
			if (selectAll) {
				selectAll.indeterminate = checked > 0 && checked < total;
				selectAll.checked = checked === total && total > 0;
			}
			updateSelCount();
		});

		if (bulkDel) {
			bulkDel.addEventListener('click', function() {
				var ids  = getChecked();
				if (!ids.length) return;
				var total = document.querySelectorAll('.gv-fe-check').length;
				var msg   = ids.length === total
					? 'Se borrarán TODOS los items. La galería también se eliminará. ¿Confirmar?'
					: '¿Eliminar los ' + ids.length + ' items seleccionados?';
				if (!confirm(msg)) return;

				var fd = new FormData();
				fd.append('action',      'gv_pub_bulk_delete_images');
				fd.append('nonce',       nonce);
				fd.append('edit_token',  editToken);
				fd.append('share_token', shareToken);
				ids.forEach(function(id){ fd.append('image_ids[]', id); });

				var xhr = new XMLHttpRequest();
				xhr.open('POST', ajaxUrl);
				xhr.onload = function() {
					var res; try { res = JSON.parse(xhr.responseText); } catch(e) { res = null; }
					if (!res || !res.success) { alert('Error al eliminar.'); return; }
					if (res.data.gallery_deleted) {
						/* Update localStorage and redirect */
						try {
							var ls2 = JSON.parse(localStorage.getItem('gv_my_galleries') || '[]');
							ls2 = ls2.filter(function(g){ return g.token !== shareToken; });
							localStorage.setItem('gv_my_galleries', JSON.stringify(ls2));
						} catch(e2) {}
						window.location.href = document.referrer || '/';
						return;
					}
					/* Remove deleted items from DOM */
					ids.forEach(function(id) {
						var el = document.querySelector('.gv-item[data-image-id="' + id + '"]');
						if (el) el.parentNode.removeChild(el);
					});
					buildItems(); // rebuild lightbox list
					var remaining = document.querySelectorAll('.gv-item').length;
					if (feCount) feCount.textContent = remaining + ' item' + (remaining !== 1 ? 's' : '');
					exitEdit();
				};
				xhr.send(fd);
			});
		}
	});

})();
