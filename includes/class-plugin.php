<?php

declare(strict_types=1);

namespace AISP;

final class Plugin
{
    private static ?self $instance = null;

    private function __construct()
    {
        $this->init();
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function init(): void
    {
        register_activation_hook(AISP_FILE, $this->activate(...));
        register_deactivation_hook(AISP_FILE, $this->deactivate(...));

        add_action('admin_enqueue_scripts', $this->enqueueAdminAssets(...));
        add_action('enqueue_block_editor_assets', $this->enqueueEditorAssets(...));

        (new Settings())->register();
        (new PostProcessor())->register();
        (new ImageProcessor())->register();
        (new BulkProcessor())->register();
        (new RestApi())->register();
        (new PostMetaBox())->register();
        (new Updater())->register();
    }

    private function activate(): void
    {
        ActivityLog::createTable();

        if (!get_option('aisp_settings')) {
            add_option('aisp_settings', Settings::$defaults);
        }
    }

    private function deactivate(): void
    {
        wp_clear_scheduled_hook('aisp_bulk_process_batch');
    }

    private function enqueueAdminAssets(string $hook): void
    {
        if ($hook !== 'toplevel_page_ai-seo-optimizer') {
            return;
        }

        wp_enqueue_style(
            'aisp-admin',
            AISP_URL . 'assets/css/admin.css',
            [],
            AISP_VERSION,
        );

        wp_enqueue_script(
            'aisp-admin',
            AISP_URL . 'assets/js/admin.js',
            ['wp-api-fetch'],
            AISP_VERSION,
            true,
        );

        wp_localize_script('aisp-admin', 'aispAdmin', [
            'restUrl' => rest_url('aisp/v1/'),
            'nonce'   => wp_create_nonce('wp_rest'),
        ]);
    }

    private function enqueueEditorAssets(): void
    {
        wp_enqueue_script(
            'aisp-editor-sidebar',
            AISP_URL . 'assets/js/editor-sidebar.js',
            ['wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch'],
            AISP_VERSION,
            true,
        );

        wp_localize_script('aisp-editor-sidebar', 'aispEditor', [
            'restUrl' => rest_url('aisp/v1/'),
            'nonce'   => wp_create_nonce('wp_rest'),
        ]);
    }
}
