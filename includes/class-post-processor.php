<?php

declare(strict_types=1);

namespace AISP;

final class PostProcessor
{
    private const YOAST_META_DESC = '_yoast_wpseo_metadesc';
    private const YOAST_FOCUS_KW = '_yoast_wpseo_focuskw';
    private const YOAST_SEO_TITLE = '_yoast_wpseo_title';
    private const META_KEYWORDS = '_aisp_meta_keywords';

    public function register(): void
    {
        add_action('transition_post_status', $this->onPublish(...), 10, 3);
        add_action('wp_head', $this->outputMetaKeywords(...), 1);
        add_filter('manage_posts_columns', $this->addAdminColumn(...));
        add_action('manage_posts_custom_column', $this->renderAdminColumn(...), 10, 2);
    }

    public function onPublish(string $newStatus, string $oldStatus, \WP_Post $post): void
    {
        if ($newStatus !== 'publish' || $oldStatus === 'publish') {
            return;
        }

        if (!Settings::isEnabled('enable_auto_on_publish')) {
            return;
        }

        if (!in_array($post->post_type, $this->getSupportedPostTypes(), true)) {
            return;
        }

        $this->processPost($post->ID);
    }

    public function processPost(int $postId): array
    {
        $post = get_post($postId);
        if (!$post instanceof \WP_Post) {
            return ['error' => 'Post not found'];
        }

        $results = [];
        $content = $this->getPostContent($post);
        $title = $post->post_title;

        if (Settings::isEnabled('enable_meta_description')) {
            $results['meta_description'] = $this->generateMetaDescription($post, $title, $content);
        }

        if (Settings::isEnabled('enable_meta_keywords')) {
            $results['meta_keywords'] = $this->generateMetaKeywords($postId, $title, $content);
        }

        if (Settings::isEnabled('enable_focus_keyphrase')) {
            $results['focus_keyphrase'] = $this->generateFocusKeyphrase($postId, $title, $content);
        }

        if (Settings::isEnabled('enable_seo_title')) {
            $results['seo_title'] = $this->generateSeoTitle($postId, $title, $content);
        }

        return $results;
    }

    private function generateMetaDescription(\WP_Post $post, string $title, string $content): string
    {
        $postId = $post->ID;
        $current = get_post_meta($postId, self::YOAST_META_DESC, true);

        if ($current === '%%excerpt%%' || $current === '%excerpt%') {
            $excerpt = $post->post_excerpt;
            if ($excerpt !== '') {
                $this->log($postId, 'meta_description', 'skip', 'Has %%excerpt%% placeholder with non-empty excerpt');
                return 'skipped_has_excerpt';
            }
        } elseif ($current !== '' && $current !== false) {
            $this->log($postId, 'meta_description', 'skip', 'Meta description already exists');
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $tone = Settings::get('tone');

        $system = "You are an SEO expert writing meta descriptions for web articles. Write in {$language}. Use a {$tone} tone. Always write in first person (author's voice). The meta description must be 150-160 characters, compelling, and include key topics from the article. Output ONLY the meta description text, nothing else.";
        $prompt = "Write a meta description for this article.\n\nTitle: {$title}\n\nContent:\n" . mb_substr($content, 0, 3000);

        $result = $client->generateText($system, $prompt);
        if ($result === false) {
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        update_post_meta($postId, self::YOAST_META_DESC, $result);
        $this->log($postId, 'meta_description', 'success', 'Generated meta description', $result);

        return $result;
    }

    private function generateMetaKeywords(int $postId, string $title, string $content): string
    {
        $current = get_post_meta($postId, self::META_KEYWORDS, true);
        if ($current !== '' && $current !== false) {
            $this->log($postId, 'meta_keywords', 'skip', 'Meta keywords already exist');
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $system = "You are an SEO expert. Generate 5-8 relevant meta keywords for the given article. Write in {$language}. Output ONLY a comma-separated list of keywords, nothing else.";
        $prompt = "Generate meta keywords for this article.\n\nTitle: {$title}\n\nContent:\n" . mb_substr($content, 0, 3000);

        $result = $client->generateText($system, $prompt);
        if ($result === false) {
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        update_post_meta($postId, self::META_KEYWORDS, $result);
        $this->log($postId, 'meta_keywords', 'success', 'Generated meta keywords', $result);

        return $result;
    }

    private function generateFocusKeyphrase(int $postId, string $title, string $content): string
    {
        $current = get_post_meta($postId, self::YOAST_FOCUS_KW, true);
        if ($current !== '' && $current !== false) {
            $this->log($postId, 'focus_keyphrase', 'skip', 'Focus keyphrase already exists');
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $system = "You are an SEO expert. Suggest one focus keyphrase (2-4 words) that best represents the main topic of this article. The keyphrase should be a term people would search for. Write in {$language}. Output ONLY the keyphrase, nothing else.";
        $prompt = "Suggest a focus keyphrase for this article.\n\nTitle: {$title}\n\nContent:\n" . mb_substr($content, 0, 3000);

        $result = $client->generateText($system, $prompt);
        if ($result === false) {
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        update_post_meta($postId, self::YOAST_FOCUS_KW, $result);
        $this->log($postId, 'focus_keyphrase', 'success', 'Generated focus keyphrase', $result);

        return $result;
    }

    private function generateSeoTitle(int $postId, string $title, string $content): string
    {
        $current = get_post_meta($postId, self::YOAST_SEO_TITLE, true);
        if ($current !== '' && $current !== false) {
            $this->log($postId, 'seo_title', 'skip', 'SEO title already exists');
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $system = "You are an SEO expert. Write an optimized SEO title for the article. It must be under 60 characters, include the main keyword, and be compelling for search results. Write in {$language}. Output ONLY the SEO title, nothing else.";
        $prompt = "Write an SEO title for this article.\n\nOriginal title: {$title}\n\nContent:\n" . mb_substr($content, 0, 2000);

        $result = $client->generateText($system, $prompt);
        if ($result === false) {
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        update_post_meta($postId, self::YOAST_SEO_TITLE, $result);
        $this->log($postId, 'seo_title', 'success', 'Generated SEO title', $result);

        return $result;
    }

    public function scanPosts(): array
    {
        $postTypes = $this->getSupportedPostTypes();
        $posts = get_posts([
            'post_type'      => $postTypes,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);

        $needsWork = [];

        foreach ($posts as $postId) {
            $missing = [];

            if (Settings::isEnabled('enable_meta_description')) {
                $desc = get_post_meta($postId, self::YOAST_META_DESC, true);
                if ($desc === '' || $desc === false) {
                    $missing[] = 'meta_description';
                } elseif ($desc === '%%excerpt%%' || $desc === '%excerpt%') {
                    $excerpt = get_post_field('post_excerpt', $postId);
                    if ($excerpt === '') {
                        $missing[] = 'meta_description';
                    }
                }
            }

            if (Settings::isEnabled('enable_meta_keywords')) {
                $kw = get_post_meta($postId, self::META_KEYWORDS, true);
                if ($kw === '' || $kw === false) {
                    $missing[] = 'meta_keywords';
                }
            }

            if (Settings::isEnabled('enable_focus_keyphrase')) {
                $fk = get_post_meta($postId, self::YOAST_FOCUS_KW, true);
                if ($fk === '' || $fk === false) {
                    $missing[] = 'focus_keyphrase';
                }
            }

            if (Settings::isEnabled('enable_seo_title')) {
                $st = get_post_meta($postId, self::YOAST_SEO_TITLE, true);
                if ($st === '' || $st === false) {
                    $missing[] = 'seo_title';
                }
            }

            if (!empty($missing)) {
                $needsWork[] = [
                    'id'      => $postId,
                    'title'   => get_the_title($postId),
                    'missing' => $missing,
                ];
            }
        }

        return $needsWork;
    }

    public function outputMetaKeywords(): void
    {
        if (!is_singular()) {
            return;
        }

        $postId = get_queried_object_id();
        $keywords = get_post_meta($postId, self::META_KEYWORDS, true);

        if ($keywords !== '' && $keywords !== false) {
            printf('<meta name="keywords" content="%s" />' . "\n", esc_attr($keywords));
        }
    }

    private function addAdminColumn(array $columns): array
    {
        $columns['aisp_status'] = 'AI SEO';
        return $columns;
    }

    private function renderAdminColumn(string $column, int $postId): void
    {
        if ($column !== 'aisp_status') {
            return;
        }

        $hasDesc = (bool) get_post_meta($postId, self::YOAST_META_DESC, true);
        $hasKw = (bool) get_post_meta($postId, self::META_KEYWORDS, true);

        $status = ($hasDesc && $hasKw) ? '&#9989;' : '&#10060;';
        echo $status;
    }

    private function getPostContent(\WP_Post $post): string
    {
        $content = $post->post_content;
        $content = wp_strip_all_tags(strip_shortcodes($content));
        $content = preg_replace('/\s+/', ' ', $content) ?? $content;
        return trim($content);
    }

    private function cleanOutput(string $text): string
    {
        $text = trim($text, " \t\n\r\0\x0B\"'");
        return sanitize_text_field($text);
    }

    private function getSupportedPostTypes(): array
    {
        $types = get_post_types(['public' => true], 'names');
        unset($types['attachment']);
        return array_values($types);
    }

    private function log(int $postId, string $field, string $type, string $message, string $generated = ''): void
    {
        if (!Settings::isEnabled('enable_activity_log')) {
            return;
        }

        ActivityLog::add(
            type: $type,
            message: $message,
            objectType: 'post',
            objectId: $postId,
            fieldName: $field,
            generatedText: $generated,
        );
    }
}
