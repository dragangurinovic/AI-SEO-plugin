<?php

declare(strict_types=1);

namespace AISP;

final class PostMetaBox
{
    public function register(): void
    {
        add_action('add_meta_boxes', $this->addMetaBox(...));
        add_filter('post_row_actions', $this->addRowAction(...), 10, 2);
        add_filter('page_row_actions', $this->addRowAction(...), 10, 2);
        add_action('admin_enqueue_scripts', $this->enqueueAssets(...));
        add_action('wp_ajax_aisp_generate_single', $this->handleAjax(...));
    }

    private function addMetaBox(): void
    {
        $postTypes = get_post_types(['public' => true], 'names');
        unset($postTypes['attachment']);

        foreach ($postTypes as $postType) {
            add_meta_box(
                id: 'aisp-seo-generator',
                title: 'AI SEO Optimizer',
                callback: $this->renderMetaBox(...),
                screen: $postType,
                context: 'side',
                priority: 'default',
            );
        }
    }

    private function renderMetaBox(\WP_Post $post): void
    {
        $postId = $post->ID;
        $metaDesc = get_post_meta($postId, '_yoast_wpseo_metadesc', true);
        $metaKw = get_post_meta($postId, '_aisp_meta_keywords', true);
        $focusKw = get_post_meta($postId, '_yoast_wpseo_focuskw', true);
        $seoTitle = get_post_meta($postId, '_yoast_wpseo_title', true);
        $ogTitle = get_post_meta($postId, '_yoast_wpseo_opengraph-title', true);
        $ogDesc = get_post_meta($postId, '_yoast_wpseo_opengraph-description', true);
        $twTitle = get_post_meta($postId, '_yoast_wpseo_twitter-title', true);
        $twDesc = get_post_meta($postId, '_yoast_wpseo_twitter-description', true);

        $fields = [
            'Meta Description'  => $metaDesc,
            'Meta Keywords'     => $metaKw,
            'Focus Keyphrase'   => $focusKw,
            'SEO Title'         => $seoTitle,
            'OG Title'          => $ogTitle,
            'OG Description'    => $ogDesc,
            'Twitter Title'     => $twTitle,
            'Twitter Description' => $twDesc,
        ];

        wp_nonce_field('aisp_generate_single', 'aisp_nonce');
        ?>
        <div id="aisp-metabox">
            <div class="aisp-mb-status">
                <?php foreach ($fields as $label => $value): ?>
                    <div class="aisp-mb-field">
                        <span class="aisp-mb-indicator <?php echo ($value !== '' && $value !== false) ? 'aisp-mb-ok' : 'aisp-mb-missing'; ?>"></span>
                        <span class="aisp-mb-label"><?php echo esc_html($label); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="aisp-mb-actions">
                <button type="button" class="button button-primary aisp-mb-generate" data-post-id="<?php echo esc_attr((string) $postId); ?>" data-force="0">
                    Generate Missing
                </button>
                <button type="button" class="button aisp-mb-generate" data-post-id="<?php echo esc_attr((string) $postId); ?>" data-force="1">
                    Regenerate All
                </button>
            </div>

            <div class="aisp-mb-progress" style="display:none;">
                <span class="spinner is-active" style="float:none; margin:0 8px 0 0;"></span>
                Generating SEO data...
            </div>

            <div class="aisp-mb-results" style="display:none;"></div>
        </div>
        <?php
    }

    private function addRowAction(array $actions, \WP_Post $post): array
    {
        if (!current_user_can('manage_options')) {
            return $actions;
        }

        if ($post->post_status !== 'publish') {
            return $actions;
        }

        $nonce = wp_create_nonce('aisp_generate_single');
        $actions['aisp_generate'] = sprintf(
            '<a href="#" class="aisp-row-generate" data-post-id="%d" data-nonce="%s" title="Generate missing SEO meta with AI">AI SEO Generate</a>',
            $post->ID,
            $nonce,
        );

        return $actions;
    }

    private function enqueueAssets(string $hook): void
    {
        if (!in_array($hook, ['post.php', 'post-new.php', 'edit.php'], true)) {
            return;
        }

        wp_enqueue_style(
            'aisp-metabox',
            AISP_URL . 'assets/css/metabox.css',
            [],
            AISP_VERSION,
        );

        wp_enqueue_script(
            'aisp-metabox',
            AISP_URL . 'assets/js/metabox.js',
            ['jquery'],
            AISP_VERSION,
            true,
        );

        wp_localize_script('aisp-metabox', 'aispMetabox', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('aisp_generate_single'),
        ]);
    }

    private function handleAjax(): void
    {
        check_ajax_referer('aisp_generate_single', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized', 403);
        }

        $postId = (int) ($_POST['post_id'] ?? 0);
        $force = (bool) ($_POST['force'] ?? false);

        if ($postId <= 0) {
            wp_send_json_error('Invalid post ID');
        }

        if ($force) {
            delete_post_meta($postId, '_yoast_wpseo_metadesc');
            delete_post_meta($postId, '_aisp_meta_keywords');
            delete_post_meta($postId, '_yoast_wpseo_focuskw');
            delete_post_meta($postId, '_yoast_wpseo_title');
            delete_post_meta($postId, '_yoast_wpseo_opengraph-title');
            delete_post_meta($postId, '_yoast_wpseo_opengraph-description');
            delete_post_meta($postId, '_yoast_wpseo_twitter-title');
            delete_post_meta($postId, '_yoast_wpseo_twitter-description');
        }

        $postProcessor = new PostProcessor();
        $socialProcessor = new SocialProcessor();

        $postResults = $postProcessor->processPost($postId);
        $socialResults = $socialProcessor->processPost($postId);

        wp_send_json_success(array_merge($postResults, $socialResults));
    }
}
