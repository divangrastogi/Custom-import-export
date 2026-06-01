/**
 * CEI Admin Interactivity — Bento Dashboard Controller.
 * Handles tab transitions, drag-and-drop, auto-detection, status polling, and storage maintenance.
 * @package Custom_Export_Import
 */
/* global ceiAdmin */
(function () {
	'use strict';
	document.addEventListener('DOMContentLoaded', function () {
		var activePanel = document.querySelector('.cei-panel-card.active');
		if (activePanel) setTimeout(function () { activePanel.classList.add('fade-in'); }, 50);

		// 1. Sleek Tab Switching
		var tabs = document.querySelectorAll('.cei-tab-trigger');
		tabs.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				var target = btn.getAttribute('data-target') || btn.getAttribute('data-tab');
				if (!target) return;
				var clean = target.toLowerCase() === 'maintenance' ? 'logs' : target.toLowerCase();
				var targetPanel = document.getElementById('cei-panel-' + clean);
				if (!targetPanel) return;
				e.preventDefault();
				tabs.forEach(function (b) { b.classList.remove('active', 'nav-tab-active'); });
				btn.classList.add('active');
				if (btn.classList.contains('nav-tab')) btn.classList.add('nav-tab-active');
				var active = document.querySelector('.cei-panel-card.active');
				if (active) {
					active.classList.remove('fade-in');
					setTimeout(function () { active.classList.remove('active'); }, 300);
				}
				setTimeout(function () {
					targetPanel.classList.add('active');
					setTimeout(function () { targetPanel.classList.add('fade-in'); }, 50);
				}, 350);
			});
		});

		// 2. Drag & Drop & Auto-Detection
		var drop = document.getElementById('cei-drag-drop-zone'), fileIn = document.getElementById('import_file');
		if (drop && fileIn) {
			drop.addEventListener('click', function () { fileIn.click(); });
			drop.addEventListener('dragover', function (e) { e.preventDefault(); drop.classList.add('dragover'); });
			['dragleave', 'dragend'].forEach(function (v) { drop.addEventListener(v, function () { drop.classList.remove('dragover'); }); });
			drop.addEventListener('drop', function (e) {
				e.preventDefault(); drop.classList.remove('dragover');
				if (e.dataTransfer.files.length) { fileIn.files = e.dataTransfer.files; handleDetect(e.dataTransfer.files[0]); }
			});
			fileIn.addEventListener('change', function () { if (fileIn.files.length) handleDetect(fileIn.files[0]); });
		}

		function handleDetect(file) {
			if (!file || !file.name.endsWith('.json')) return;
			var reader = new FileReader();
			reader.onload = function (e) {
				try {
					var data = JSON.parse(e.target.result), banner = document.getElementById('cei-detection-banner'),
						title = document.getElementById('cei-detect-title'), info = document.getElementById('cei-detect-info');
					if (!banner || !title || !info) return;
					var type = 'Unknown Package', details = '';
					if (data.posts && Array.isArray(data.posts)) {
						type = 'Post Migration Package';
						var types = [];
						data.posts.slice(0, 10).forEach(function (p) { if (p.post_type && types.indexOf(p.post_type) === -1) types.push(p.post_type); });
						details = 'Contains ' + data.posts.length + ' records of type(s): ' + types.join(', ') + '.';
					} else if (data.terms && Array.isArray(data.terms)) {
						type = 'Taxonomy Terms Package';
						details = 'Contains ' + data.terms.length + ' terms of taxonomy: ' + (data.terms[0]?.taxonomy || 'unknown') + '.';
					} else { type = 'Generic JSON File'; details = 'Unrecognized data format.'; }
					title.textContent = type; info.textContent = details + ' Size: ' + (file.size / 1024).toFixed(1) + ' KB';
					banner.classList.remove('cei-hidden');
				} catch (err) { console.error(err); }
			};
			reader.readAsText(file);
		}

		// 3. Maintenance Storage Purging
		var purge = document.getElementById('cei-btn-purge-exports'), clear = document.getElementById('cei-btn-clear-logs');
		if (purge) purge.addEventListener('click', function () {
			if (confirm('Are you sure you want to delete all downloadable export JSON files?'))
				triggerMaint('cei_purge_exports', purge, document.getElementById('cei-export-storage-stat'), '0 bytes');
		});
		if (clear) clear.addEventListener('click', function () {
			if (confirm('Are you sure you want to clear all activity migration logs?'))
				triggerMaint('cei_clear_logs', clear, document.getElementById('cei-database-logs-stat'), '0 log records');
		});

		function triggerMaint(act, btn, el, val) {
			if (btn.classList.contains('processing')) return;
			btn.classList.add('processing');
			var oldHtml = btn.innerHTML, nonce = btn.getAttribute('data-nonce') || '';
			fetch(ceiAdmin.ajaxUrl + '?action=' + act + '&nonce=' + encodeURIComponent(nonce)).then(function (r) { return r.json(); }).then(function (d) {
				btn.classList.remove('processing');
				if (d.success) {
					btn.innerHTML = '<span class="cei-checkmark">✓</span> Success';
					btn.style.background = 'var(--cei-success)'; btn.style.color = '#fff';
					if (el) { el.textContent = val; el.style.color = 'var(--cei-success)'; }
					setTimeout(function () { window.location.reload(); }, 2500);
				} else { btn.innerHTML = '✕ Failed'; setTimeout(function () { btn.innerHTML = oldHtml; }, 2000); }
			}).catch(function () {
				btn.classList.remove('processing'); btn.innerHTML = '✕ Error'; setTimeout(function () { btn.innerHTML = oldHtml; }, 2000);
			});
		}

		// 4. Robust Background Job Progress Polling
		var activeJob = document.querySelector('.cei-active-job-details');
		if (activeJob) {
			var jobId = activeJob.getAttribute('data-job-id'), jobType = activeJob.getAttribute('data-job-type'),
				nonce = ceiAdmin.ajaxNonce || '', rtr = 0, maxRtr = 600,
				fill = document.getElementById('cei-progress-fill'), txt = document.getElementById('cei-progress-text'),
				pct = document.getElementById('cei-progress-percent');
			var poll = function () {
				if (++rtr > maxRtr) { if (txt) txt.textContent = 'Polling timed out. Please reload.'; return; }
				fetch(ceiAdmin.ajaxUrl + '?action=cei_job_status&type=' + encodeURIComponent(jobType) + '&id=' + encodeURIComponent(jobId) + '&nonce=' + encodeURIComponent(nonce))
				.then(function (r) { return r.json(); }).then(function (d) {
					if (!d.success || !d.data) { window.location.reload(); return; }
					var j = d.data;
					if (j.status === 'completed' || j.status === 'failed') {
						var u = new URL(window.location.href); u.searchParams.set('new', '1');
						window.location.href = u.toString(); return;
					}
					var tot = parseInt(j.progress.total, 10) || 0, prc = parseInt(j.progress.processed, 10) || 0, p = tot > 0 ? Math.min(Math.round((prc / tot) * 100), 100) : 0;
					if (fill) fill.style.width = p + '%';
					if (pct) pct.textContent = p + '%';
					var msg = prc + ' / ' + tot + ' processed';
					if (j.type === 'import') {
						var imp = j.progress.imported || 0, upd = j.progress.updated || 0, skp = j.progress.skipped || 0, fail = j.progress.failed || 0;
						msg += ' (+' + imp + ' / ~' + upd + ' / =' + skp + (fail > 0 ? ' / !' + fail : '') + ')';
					}
					if (txt) txt.textContent = msg;
					setTimeout(poll, 2500);
				}).catch(function () { setTimeout(poll, 2500); });
			};
			setTimeout(poll, 1000);
		}

		// 5. Cancel Cron Event Listener
		var cancelBtns = document.querySelectorAll('.cei-btn-cancel-cron');
		cancelBtns.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.preventDefault();
				if (!confirm('Are you sure you want to unschedule or force stop this background task?')) return;
				var cronName = btn.getAttribute('data-cron') || btn.getAttribute('data-cron-name') || btn.getAttribute('data-cron_name');
				var nonce = btn.getAttribute('data-nonce'), oldText = btn.innerHTML;
				btn.disabled = true; btn.classList.add('processing');
				var fd = new FormData();
				fd.append('action', 'cei_cancel_cron');
				fd.append('cron_name', cronName);
				fd.append('nonce', nonce);
				fetch(ceiAdmin.ajaxUrl, { method: 'POST', body: fd })
				.then(function (r) { return r.json(); }).then(function (d) {
					btn.classList.remove('processing');
					if (d.success) {
						btn.innerHTML = '<span class="cei-checkmark">✓</span> Stopped';
						btn.style.background = 'var(--cei-success)'; btn.style.color = '#fff';
						setTimeout(function () { location.reload(); }, 1200);
					} else {
						var msg = (d.data && typeof d.data === 'object' ? d.data.message || d.data.error : d.data) || 'Could not cancel cron.';
						alert(msg); btn.disabled = false; btn.innerHTML = oldText;
					}
				}).catch(function () {
					btn.classList.remove('processing'); alert('AJAX request failed.');
					btn.disabled = false; btn.innerHTML = oldText;
				});
			});
		});

		// 6. Copy to Clipboard Blocks Listener
		document.querySelectorAll('.cei-copy-code').forEach(function (block) {
			block.addEventListener('click', function () {
				navigator.clipboard.writeText((block.textContent || block.innerText).trim()).then(function () {
					var oldHtml = block.innerHTML;
					block.innerHTML = '<span class="cei-copied-text">Copied! ✓</span>';
					block.classList.add('cei-copied');
					setTimeout(function () { block.innerHTML = oldHtml; block.classList.remove('cei-copied'); }, 1800);
				}).catch(function (err) { console.error('Clipboard copy failed:', err); });
			});
		});

		// 7. Force Stop Active Migration
		var activeCancel = document.getElementById('cei-btn-cancel-active-migration');
		if (activeCancel) {
			activeCancel.addEventListener('click', function (e) {
				e.preventDefault();
				if (!confirm('Are you sure you want to force stop the active migration? This will stop all background tasks and purge temporary chunks.')) return;
				var nonce = activeCancel.getAttribute('data-nonce') || '', oldText = activeCancel.innerHTML;
				activeCancel.disabled = true; activeCancel.classList.add('processing');
				fetch(ceiAdmin.ajaxUrl + '?action=cei_cancel_active_migration&nonce=' + encodeURIComponent(nonce))
					.then(function (r) { return r.json(); }).then(function (d) {
						activeCancel.classList.remove('processing');
						if (d.success) {
							activeCancel.innerHTML = 'Stopped ✓';
							activeCancel.style.background = '#28a745'; activeCancel.style.color = '#fff';
							setTimeout(function () { location.reload(); }, 1200);
						} else {
							alert((d.data && typeof d.data === 'object' ? d.data.message || d.data.error : d.data) || 'Could not cancel migration.');
							activeCancel.disabled = false; activeCancel.innerHTML = oldText;
						}
					}).catch(function () {
						activeCancel.classList.remove('processing'); alert('AJAX request failed.');
						activeCancel.disabled = false; activeCancel.innerHTML = oldText;
					});
			});
		}
	});
})();
