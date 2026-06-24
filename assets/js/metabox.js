(function ($) {
    'use strict';

    function processGenerate(postId, force, $btn) {
        var $metabox = $btn.closest('#aisp-metabox, tr');
        var $progress = $metabox.find('.aisp-mb-progress');
        var $results = $metabox.find('.aisp-mb-results');
        var $actions = $metabox.find('.aisp-mb-actions');

        if ($actions.length) {
            $actions.hide();
            $progress.show();
            $results.hide().empty();
        }

        if ($btn.hasClass('aisp-row-generate')) {
            $btn.text('Generating...').addClass('aisp-row-generating');
        }

        $.ajax({
            url: aispMetabox.ajaxUrl,
            method: 'POST',
            data: {
                action: 'aisp_generate_single',
                nonce: aispMetabox.nonce,
                post_id: postId,
                force: force ? 1 : 0,
            },
            success: function (response) {
                if ($btn.hasClass('aisp-row-generate')) {
                    $btn.text(response.success ? 'Done!' : 'Failed').removeClass('aisp-row-generating');
                    setTimeout(function () {
                        $btn.text('AI SEO Generate');
                    }, 3000);
                    return;
                }

                $progress.hide();
                $actions.show();

                if (response.success && response.data) {
                    var html = '';
                    $.each(response.data, function (key, value) {
                        var label = key.replace(/_/g, ' ');
                        var cls, display;

                        if (typeof value === 'string' && value.indexOf('skipped') === 0) {
                            cls = 'aisp-mb-result-skip';
                            display = 'Skipped (exists)';
                        } else if (typeof value === 'string' && value.indexOf('error') === 0) {
                            cls = 'aisp-mb-result-error';
                            display = 'Error';
                        } else {
                            cls = 'aisp-mb-result-success';
                            display = typeof value === 'string' && value.length > 100
                                ? value.substring(0, 100) + '...'
                                : value;
                        }

                        html += '<div class="aisp-mb-result-item ' + cls + '">'
                            + '<strong>' + label + ':</strong> ' + $('<span>').text(display).html()
                            + '</div>';
                    });

                    $results.html(html).show();

                    // Update status indicators
                    $metabox.find('.aisp-mb-indicator').each(function () {
                        // Reload would be needed for full refresh; leave as-is for now
                    });
                } else {
                    $results.html('<div class="aisp-mb-result-item aisp-mb-result-error">Generation failed.</div>').show();
                }
            },
            error: function () {
                if ($btn.hasClass('aisp-row-generate')) {
                    $btn.text('Failed').removeClass('aisp-row-generating');
                    setTimeout(function () {
                        $btn.text('AI SEO Generate');
                    }, 3000);
                    return;
                }

                $progress.hide();
                $actions.show();
                $results.html('<div class="aisp-mb-result-item aisp-mb-result-error">Request failed. Check your API key.</div>').show();
            },
        });
    }

    // Meta box buttons
    $(document).on('click', '.aisp-mb-generate', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var postId = $btn.data('post-id');
        var force = $btn.data('force') == 1;
        processGenerate(postId, force, $btn);
    });

    // Row action link on posts list
    $(document).on('click', '.aisp-row-generate', function (e) {
        e.preventDefault();
        var $btn = $(this);
        if ($btn.hasClass('aisp-row-generating')) return;
        var postId = $btn.data('post-id');
        processGenerate(postId, false, $btn);
    });
})(jQuery);
