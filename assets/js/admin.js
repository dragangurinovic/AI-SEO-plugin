(function () {
    'use strict';

    const api = (endpoint, options = {}) => {
        const url = aispAdmin.restUrl + endpoint;
        return wp.apiFetch({
            url,
            ...options,
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': aispAdmin.nonce,
                ...(options.headers || {}),
            },
        });
    };

    // Toggle GitHub token visibility
    document.querySelector('.aisp-toggle-github-token')?.addEventListener('click', function () {
        const input = document.getElementById('aisp_github_token');
        if (input.type === 'password') {
            input.type = 'text';
            this.textContent = 'Hide';
        } else {
            input.type = 'password';
            this.textContent = 'Show';
        }
    });

    let scanResults = { posts: [], images: [] };
    let processing = false;
    let cancelled = false;

    // Toggle API key visibility
    document.querySelector('.aisp-toggle-key')?.addEventListener('click', function () {
        const input = document.getElementById('aisp_api_key');
        if (input.type === 'password') {
            input.type = 'text';
            this.textContent = 'Hide';
        } else {
            input.type = 'password';
            this.textContent = 'Show';
        }
    });

    // Test API connection
    document.querySelector('.aisp-test-api')?.addEventListener('click', async function () {
        const status = document.querySelector('.aisp-api-status');
        const apiKeyField = document.getElementById('aisp_api_key');
        const apiKey = apiKeyField ? apiKeyField.value.trim() : '';

        if (!apiKey) {
            status.textContent = '✗ Please enter an API key first';
            status.className = 'aisp-api-status error';
            return;
        }

        status.textContent = 'Testing...';
        status.className = 'aisp-api-status';

        try {
            const result = await api('test-api', {
                method: 'POST',
                data: { api_key: apiKey },
            });
            status.textContent = '✓ ' + result.message;
            status.className = 'aisp-api-status success';
        } catch (err) {
            status.textContent = '✗ ' + (err.message || 'Connection failed');
            status.className = 'aisp-api-status error';
        }
    });

    // Scan Posts
    document.getElementById('aisp-scan-posts')?.addEventListener('click', async function () {
        this.disabled = true;
        this.textContent = 'Scanning...';
        const summary = document.getElementById('aisp-post-summary');

        try {
            const result = await api('scan/posts');
            scanResults.posts = result.items;

            if (result.total === 0) {
                summary.textContent = 'All posts have complete SEO meta data!';
                summary.style.color = '#00a32a';
            } else {
                summary.innerHTML = `<strong>${result.total} posts</strong> found with missing SEO fields.`;
                summary.style.color = '#d63638';
                document.getElementById('aisp-process-posts').disabled = false;
                showDryRunResults('posts', result.items);
            }
        } catch (err) {
            summary.textContent = 'Scan failed: ' + (err.message || 'Unknown error');
            summary.style.color = '#d63638';
        }

        this.disabled = false;
        this.textContent = 'Scan Posts';
    });

    // Scan Images
    document.getElementById('aisp-scan-images')?.addEventListener('click', async function () {
        this.disabled = true;
        this.textContent = 'Scanning...';
        const summary = document.getElementById('aisp-image-summary');

        try {
            const result = await api('scan/images');
            scanResults.images = result.items;

            if (result.total === 0) {
                summary.textContent = 'All images have ALT text!';
                summary.style.color = '#00a32a';
            } else {
                summary.innerHTML = `<strong>${result.total} images</strong> found with missing attributes.`;
                summary.style.color = '#d63638';
                document.getElementById('aisp-process-images').disabled = false;
                showDryRunResults('images', result.items);
            }
        } catch (err) {
            summary.textContent = 'Scan failed: ' + (err.message || 'Unknown error');
            summary.style.color = '#d63638';
        }

        this.disabled = false;
        this.textContent = 'Scan Images';
    });

    // Process Posts
    document.getElementById('aisp-process-posts')?.addEventListener('click', function () {
        const ids = scanResults.posts.map(item => item.id);
        startBatchProcessing('posts', ids);
    });

    // Process Images
    document.getElementById('aisp-process-images')?.addEventListener('click', function () {
        const ids = scanResults.images.map(item => item.id);
        startBatchProcessing('images', ids);
    });

    // Cancel
    document.querySelector('.aisp-cancel-bulk')?.addEventListener('click', function () {
        cancelled = true;
        this.disabled = true;
        this.textContent = 'Cancelling...';
    });

    // Clear log
    document.querySelector('.aisp-clear-log')?.addEventListener('click', async function () {
        if (!confirm('Clear all activity log entries?')) return;

        try {
            await api('log/clear', { method: 'POST' });
            location.reload();
        } catch (err) {
            alert('Failed to clear log: ' + (err.message || 'Unknown error'));
        }
    });

    function showDryRunResults(type, items) {
        const container = document.querySelector('.aisp-dry-run-results');
        const output = document.getElementById('aisp-dry-run-output');
        container.style.display = 'block';

        const label = type === 'posts' ? 'title' : 'filename';
        let html = `<h4>${type === 'posts' ? 'Posts' : 'Images'} needing attention:</h4>`;

        items.slice(0, 50).forEach(item => {
            const tags = item.missing.map(m =>
                `<span class="aisp-tag aisp-tag-missing">${m.replace(/_/g, ' ')}</span>`
            ).join('');

            html += `<div class="aisp-dry-run-item">
                <span><strong>#${item.id}</strong> — ${escapeHtml(item[label] || '')}</span>
                <span class="aisp-missing-tags">${tags}</span>
            </div>`;
        });

        if (items.length > 50) {
            html += `<p style="text-align:center;color:#50575e;">...and ${items.length - 50} more</p>`;
        }

        output.innerHTML = html;
    }

    async function startBatchProcessing(type, allIds) {
        if (processing) return;
        processing = true;
        cancelled = false;

        const wrapper = document.querySelector('.aisp-progress-wrapper');
        const fill = document.querySelector('.aisp-progress-fill');
        const text = document.querySelector('.aisp-progress-text');
        const cancelBtn = document.querySelector('.aisp-cancel-bulk');

        wrapper.style.display = 'block';
        cancelBtn.disabled = false;
        cancelBtn.textContent = 'Cancel';

        const batchSize = 5;
        let processed = 0;
        const total = allIds.length;

        for (let i = 0; i < total; i += batchSize) {
            if (cancelled) break;

            const batch = allIds.slice(i, i + batchSize);

            try {
                await api(`process/${type}`, {
                    method: 'POST',
                    data: { ids: batch },
                });
            } catch (err) {
                console.error('Batch error:', err);
            }

            processed += batch.length;
            const pct = Math.round((processed / total) * 100);
            fill.style.width = pct + '%';
            text.textContent = `${processed} / ${total} items processed`;
        }

        fill.style.width = '100%';
        text.textContent = cancelled
            ? `Cancelled. ${processed} / ${total} processed.`
            : `Complete! ${processed} items processed.`;

        fill.style.background = cancelled
            ? '#dba617'
            : 'linear-gradient(90deg, #00a32a, #007017)';

        cancelBtn.style.display = 'none';
        processing = false;
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
})();
