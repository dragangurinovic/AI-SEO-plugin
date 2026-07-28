<?php

declare(strict_types=1);

namespace AISP;

final class Settings
{
    private const OPTION_KEY = 'aisp_settings';
    private const PAGE_SLUG = 'ai-seo-optimizer';

    public static array $defaults = [
        'api_key'                  => '',
        'model'                    => 'claude-haiku-4-5-20251001',
        'language'                 => 'English',
        'tone'                     => 'professional',
        'enable_meta_description'  => true,
        'enable_meta_keywords'     => true,
        'enable_focus_keyphrase'   => true,
        'enable_seo_title'         => true,
        'enable_og_meta'           => true,
        'enable_twitter_meta'      => true,
        'enable_image_alt'         => true,
        'enable_image_title'       => true,
        'enable_auto_on_publish'   => true,
        'enable_auto_on_upload'    => true,
        'enable_activity_log'      => true,
        'batch_size'               => 5,
        'github_token'             => '',
    ];

    public function register(): void
    {
        add_action('admin_menu', $this->addMenuPage(...));
        add_action('admin_init', $this->registerSettings(...));
    }

    private function addMenuPage(): void
    {
        add_menu_page(
            page_title: 'AI SEO Optimizer',
            menu_title: 'AI SEO',
            capability: 'manage_options',
            menu_slug: self::PAGE_SLUG,
            callback: $this->renderPage(...),
            icon_url: 'dashicons-superhero-alt',
            position: 90,
        );
    }

    private function registerSettings(): void
    {
        register_setting(
            option_group: 'aisp_settings_group',
            option_name: self::OPTION_KEY,
            args: [
                'type'              => 'array',
                'sanitize_callback' => self::sanitize(...),
                'default'           => self::$defaults,
            ],
        );
    }

    public static function sanitize(array $input): array
    {
        $clean = [];

        $clean['api_key'] = sanitize_text_field($input['api_key'] ?? '');
        $clean['model'] = sanitize_text_field($input['model'] ?? self::$defaults['model']);
        $clean['language'] = sanitize_text_field($input['language'] ?? 'English');
        $clean['tone'] = sanitize_text_field($input['tone'] ?? 'professional');
        $clean['batch_size'] = max(1, min(50, (int) ($input['batch_size'] ?? 5)));
        $clean['github_token'] = sanitize_text_field($input['github_token'] ?? '');

        $booleanFields = [
            'enable_meta_description', 'enable_meta_keywords', 'enable_focus_keyphrase',
            'enable_seo_title', 'enable_og_meta', 'enable_twitter_meta',
            'enable_image_alt', 'enable_image_title', 'enable_auto_on_publish',
            'enable_auto_on_upload', 'enable_activity_log',
        ];

        foreach ($booleanFields as $field) {
            $clean[$field] = !empty($input[$field]);
        }

        return $clean;
    }

    public static function get(string $key): mixed
    {
        $options = get_option(self::OPTION_KEY, self::$defaults);
        return $options[$key] ?? self::$defaults[$key] ?? null;
    }

    public static function isEnabled(string $feature): bool
    {
        return (bool) self::get($feature);
    }

    private function renderPage(): void
    {
        $options = wp_parse_args(get_option(self::OPTION_KEY, []), self::$defaults);
        $activeTab = sanitize_text_field($_GET['tab'] ?? 'settings');
        ?>
        <div class="wrap aisp-wrap">
            <h1>AI SEO Optimizer</h1>

            <nav class="nav-tab-wrapper">
                <a href="?page=<?php echo esc_attr(self::PAGE_SLUG); ?>&tab=settings"
                   class="nav-tab <?php echo $activeTab === 'settings' ? 'nav-tab-active' : ''; ?>">Settings</a>
                <a href="?page=<?php echo esc_attr(self::PAGE_SLUG); ?>&tab=bulk"
                   class="nav-tab <?php echo $activeTab === 'bulk' ? 'nav-tab-active' : ''; ?>">Bulk Processor</a>
                <a href="?page=<?php echo esc_attr(self::PAGE_SLUG); ?>&tab=log"
                   class="nav-tab <?php echo $activeTab === 'log' ? 'nav-tab-active' : ''; ?>">Activity Log</a>
            </nav>

            <div class="aisp-tab-content">
                <?php match ($activeTab) {
                    'bulk' => $this->renderBulkTab(),
                    'log'  => $this->renderLogTab(),
                    default => $this->renderSettingsTab($options),
                }; ?>
            </div>
        </div>
        <?php
    }

    private function renderSettingsTab(array $options): void
    {
        ?>
        <form method="post" action="options.php">
            <?php settings_fields('aisp_settings_group'); ?>

            <div class="aisp-card">
                <h2>API Configuration</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="aisp_api_key">Claude API Key</label></th>
                        <td>
                            <input type="password" id="aisp_api_key" name="aisp_settings[api_key]"
                                   value="<?php echo esc_attr($options['api_key']); ?>"
                                   class="regular-text" autocomplete="off" />
                            <button type="button" class="button aisp-toggle-key">Show</button>
                            <button type="button" class="button aisp-test-api">Test Connection</button>
                            <span class="aisp-api-status"></span>
                            <p class="description">Get your API key from <a href="https://console.anthropic.com/" target="_blank" rel="noopener">console.anthropic.com</a></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="aisp_model">AI Model</label></th>
                        <td>
                            <select id="aisp_model" name="aisp_settings[model]">
                                <option value="claude-haiku-4-5-20251001" <?php selected($options['model'], 'claude-haiku-4-5-20251001'); ?>>Claude Haiku 4.5 (Fast & Affordable)</option>
                                <option value="claude-sonnet-4-6" <?php selected($options['model'], 'claude-sonnet-4-6'); ?>>Claude Sonnet 4.6 (Balanced)</option>
                                <option value="claude-opus-4-8" <?php selected($options['model'], 'claude-opus-4-8'); ?>>Claude Opus 4.8 (Most Capable)</option>
                            </select>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="aisp-card">
                <h2>Plugin Updates</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="aisp_github_token">GitHub Access Token</label></th>
                        <td>
                            <input type="password" id="aisp_github_token" name="aisp_settings[github_token]"
                                   value="<?php echo esc_attr($options['github_token'] ?? ''); ?>"
                                   class="regular-text" autocomplete="off" />
                            <button type="button" class="button aisp-toggle-github-token">Show</button>
                            <p class="description">
                                Required for automatic updates from the private GitHub repository.<br>
                                Create a <strong>fine-grained personal access token</strong> at
                                <a href="https://github.com/settings/tokens?type=beta" target="_blank" rel="noopener">github.com/settings/tokens</a>
                                with <strong>Contents: Read-only</strong> access to the <code>dragangurinovic/ai-seo-plugin</code> repository.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th>Current Version</th>
                        <td>
                            <code><?php echo esc_html(AISP_VERSION); ?></code>
                            — <a href="<?php echo esc_url(admin_url('update-core.php')); ?>">Check for updates</a>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="aisp-card">
                <h2>Content Settings</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="aisp_language">Content Language</label></th>
                        <td>
                            <input type="text" id="aisp_language" name="aisp_settings[language]"
                                   value="<?php echo esc_attr($options['language']); ?>" class="regular-text" />
                            <p class="description">Language for AI-generated content (e.g., English, Spanish, German)</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="aisp_tone">Writing Tone</label></th>
                        <td>
                            <select id="aisp_tone" name="aisp_settings[tone]">
                                <?php
                                $tones = [
                                    'professional' => 'Professional',
                                    'casual'       => 'Casual',
                                    'formal'       => 'Formal',
                                    'friendly'     => 'Friendly',
                                    'authoritative' => 'Authoritative',
                                ];
                                foreach ($tones as $value => $label) {
                                    printf(
                                        '<option value="%s" %s>%s</option>',
                                        esc_attr($value),
                                        selected($options['tone'], $value, false),
                                        esc_html($label),
                                    );
                                }
                                ?>
                            </select>
                            <p class="description">All meta descriptions are written in first person (author's voice)</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="aisp_batch_size">Batch Size</label></th>
                        <td>
                            <input type="number" id="aisp_batch_size" name="aisp_settings[batch_size]"
                                   value="<?php echo esc_attr((string) $options['batch_size']); ?>"
                                   min="1" max="50" class="small-text" />
                            <p class="description">Number of items to process per batch during bulk scan (1-50)</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="aisp-card">
                <h2>Feature Toggles</h2>
                <table class="form-table">
                    <?php
                    $features = [
                        ['enable_meta_description', 'Meta Descriptions', 'Auto-generate meta descriptions for posts/pages (Yoast compatible)'],
                        ['enable_meta_keywords', 'Meta Keywords', 'Auto-generate meta keywords tag for posts/pages'],
                        ['enable_focus_keyphrase', 'Focus Keyphrase', 'Suggest a focus keyphrase for Yoast SEO scoring'],
                        ['enable_seo_title', 'SEO Titles', 'Generate optimized SEO titles when empty'],
                        ['enable_og_meta', 'Open Graph Meta', 'Auto-fill Open Graph title and description for social sharing'],
                        ['enable_twitter_meta', 'Twitter Card Meta', 'Auto-fill Twitter card title and description'],
                        ['enable_image_alt', 'Image ALT Text', 'Auto-generate ALT text for images using AI vision'],
                        ['enable_image_title', 'Image Title Attribute', 'Auto-generate title attribute for images'],
                        ['enable_auto_on_publish', 'Auto-process on Publish', 'Automatically generate SEO meta when a post is published'],
                        ['enable_auto_on_upload', 'Auto-process on Upload', 'Automatically generate ALT text when an image is uploaded'],
                        ['enable_activity_log', 'Activity Log', 'Log all AI-generated content for review'],
                    ];
                    foreach ($features as [$key, $label, $desc]) {
                        $checked = !empty($options[$key]) ? 'checked' : '';
                        echo "<tr>
                            <th>{$label}</th>
                            <td>
                                <label class='aisp-toggle'>
                                    <input type='hidden' name='aisp_settings[{$key}]' value='0' />
                                    <input type='checkbox' name='aisp_settings[{$key}]' value='1' {$checked} />
                                    <span class='aisp-toggle-slider'></span>
                                </label>
                                <p class='description'>{$desc}</p>
                            </td>
                        </tr>";
                    }
                    ?>
                </table>
            </div>

            <?php submit_button('Save Settings'); ?>
        </form>
        <?php
    }

    private function renderBulkTab(): void
    {
        ?>
        <div class="aisp-card">
            <h2>Bulk Scan & Generate</h2>
            <p>Scan all existing posts and images, then generate missing SEO meta data using AI.</p>

            <div class="aisp-bulk-actions">
                <div class="aisp-bulk-section">
                    <h3>Posts / Pages</h3>
                    <p class="aisp-scan-summary" id="aisp-post-summary">Click "Scan" to detect posts needing SEO content.</p>
                    <button type="button" class="button" id="aisp-scan-posts">Scan Posts</button>
                    <button type="button" class="button button-primary" id="aisp-process-posts" disabled>Generate Missing Meta</button>
                </div>

                <div class="aisp-bulk-section">
                    <h3>Images / Media</h3>
                    <p class="aisp-scan-summary" id="aisp-image-summary">Click "Scan" to detect images needing ALT text.</p>
                    <button type="button" class="button" id="aisp-scan-images">Scan Images</button>
                    <button type="button" class="button button-primary" id="aisp-process-images" disabled>Generate Missing ALT Text</button>
                </div>
            </div>

            <div class="aisp-progress-wrapper" style="display:none;">
                <h3>Processing...</h3>
                <div class="aisp-progress-bar">
                    <div class="aisp-progress-fill" style="width:0%"></div>
                </div>
                <p class="aisp-progress-text">0 / 0 items processed</p>
                <button type="button" class="button aisp-cancel-bulk">Cancel</button>
            </div>

            <div class="aisp-dry-run-results" style="display:none;">
                <h3>Scan Results</h3>
                <div id="aisp-dry-run-output"></div>
            </div>
        </div>
        <?php
    }

    private function renderLogTab(): void
    {
        $page = max(1, (int) ($_GET['log_page'] ?? 1));
        $perPage = 50;
        $offset = ($page - 1) * $perPage;
        $filterType = sanitize_text_field($_GET['log_type'] ?? '');

        $entries = ActivityLog::getEntries(limit: $perPage, offset: $offset, type: $filterType);
        $total = ActivityLog::count(type: $filterType);
        $totalPages = (int) ceil($total / $perPage);
        ?>
        <div class="aisp-card">
            <h2>Activity Log</h2>

            <div class="aisp-log-filters">
                <a href="?page=<?php echo esc_attr(self::PAGE_SLUG); ?>&tab=log"
                   class="button <?php echo $filterType === '' ? 'button-primary' : ''; ?>">All</a>
                <a href="?page=<?php echo esc_attr(self::PAGE_SLUG); ?>&tab=log&log_type=success"
                   class="button <?php echo $filterType === 'success' ? 'button-primary' : ''; ?>">Success</a>
                <a href="?page=<?php echo esc_attr(self::PAGE_SLUG); ?>&tab=log&log_type=error"
                   class="button <?php echo $filterType === 'error' ? 'button-primary' : ''; ?>">Errors</a>
                <a href="?page=<?php echo esc_attr(self::PAGE_SLUG); ?>&tab=log&log_type=skip"
                   class="button <?php echo $filterType === 'skip' ? 'button-primary' : ''; ?>">Skipped</a>

                <button type="button" class="button aisp-clear-log" style="float:right; color:#d63638;">Clear Log</button>
            </div>

            <table class="widefat striped aisp-log-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Object</th>
                        <th>Field</th>
                        <th>Message</th>
                        <th>Generated Text</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($entries)): ?>
                        <tr><td colspan="6">No log entries found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($entries as $entry): ?>
                            <tr>
                                <td><?php echo esc_html($entry['created_at']); ?></td>
                                <td><span class="aisp-badge aisp-badge-<?php echo esc_attr($entry['type']); ?>"><?php echo esc_html($entry['type']); ?></span></td>
                                <td>
                                    <?php
                                    if ($entry['object_id']) {
                                        $editLink = get_edit_post_link((int) $entry['object_id']);
                                        printf(
                                            '%s <a href="%s" target="_blank">#%d</a>',
                                            esc_html($entry['object_type']),
                                            esc_url((string) $editLink),
                                            (int) $entry['object_id'],
                                        );
                                    }
                                    ?>
                                </td>
                                <td><?php echo esc_html($entry['field_name']); ?></td>
                                <td><?php echo esc_html($entry['message']); ?></td>
                                <td class="aisp-generated-text"><?php echo esc_html(mb_strimwidth($entry['generated_text'], 0, 200, '...')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($totalPages > 1): ?>
                <div class="aisp-pagination">
                    <?php
                    echo paginate_links([
                        'base'    => add_query_arg('log_page', '%#%'),
                        'format'  => '',
                        'current' => $page,
                        'total'   => $totalPages,
                    ]);
                    ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
