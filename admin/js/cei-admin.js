/**
 * CEI Admin — Background job progress polling.
 *
 * Polls the AJAX endpoint every 3 seconds while a job is active,
 * updates the progress bar and status text, and reloads the page
 * when the job completes or fails.
 *
 * @package Custom_Export_Import
 * @since   1.0.0
 */

/* global ceiAdmin */

(function () {
    'use strict';

    var jobId   = document.getElementById('cei-job-id');
    var jobType = document.getElementById('cei-job-type');
    var nonce   = document.getElementById('cei_ajax_nonce');

    if (!jobId || !jobType || !nonce) {
        return;
    }

    var pollInterval = 3000; // 3 seconds
    var maxRetries   = 600;  // 30 minutes max
    var retries      = 0;

    function getProgressFill() {
        return document.getElementById('cei-progress-fill');
    }

    function getProgressText() {
        return document.getElementById('cei-progress-text');
    }

    function updateUI(job) {
        var fill = getProgressFill();
        var text = getProgressText();

        if (!fill || !text) {
            return;
        }

        var total     = parseInt(job.progress.total, 10) || 0;
        var processed = parseInt(job.progress.processed, 10) || 0;
        var failed    = parseInt(job.progress.failed, 10) || 0;
        var imported  = parseInt(job.progress.imported, 10) || 0;
        var updated   = parseInt(job.progress.updated, 10) || 0;
        var skipped   = parseInt(job.progress.skipped, 10) || 0;

        var percent = 0;
        if (total > 0) {
            percent = Math.min(Math.round((processed / total) * 100), 100);
        }

        fill.style.width = percent + '%';

        var msg = processed + ' / ' + total + ' processed';
        if (job.type === 'import') {
            msg += ' (' + imported + ' imported, ' + updated + ' updated, ' + skipped + ' skipped';
            if (failed > 0) {
                msg += ', ' + failed + ' failed';
            }
            msg += ')';
        } else if (failed > 0) {
            msg += ' (' + failed + ' errors)';
        }

        text.textContent = msg;
    }

    function poll() {
        retries++;

        if (retries > maxRetries) {
            var text = getProgressText();
            if (text) {
                text.textContent = 'Polling timed out. Please reload the page.';
            }
            return;
        }

        var url = ceiAdmin.ajaxUrl +
            '?action=cei_job_status' +
            '&type=' + encodeURIComponent(jobType.value) +
            '&id='   + encodeURIComponent(jobId.value) +
            '&nonce=' + encodeURIComponent(nonce.value);

        fetch(url)
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (!data.success || !data.data) {
                    // Job not found — reload to show form.
                    window.location.reload();
                    return;
                }

                var job = data.data;

                if (job.status === 'completed' || job.status === 'failed') {
                    // Job done — reload to show results.
                    window.location.reload();
                    return;
                }

                updateUI(job);
                setTimeout(poll, pollInterval);
            })
            .catch(function () {
                // Network error — retry.
                setTimeout(poll, pollInterval);
            });
    }

    // Start polling after a short initial delay.
    setTimeout(poll, 1000);
})();
