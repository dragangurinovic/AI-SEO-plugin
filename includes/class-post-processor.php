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
        $context = $this->buildPostContext($post);
        $title = $post->post_title;

        if (Settings::isEnabled('enable_meta_description')) {
            $results['meta_description'] = $this->generateMetaDescription($post, $title, $context);
        }

        if (Settings::isEnabled('enable_meta_keywords')) {
            $results['meta_keywords'] = $this->generateMetaKeywords($postId, $title, $context);
        }

        if (Settings::isEnabled('enable_focus_keyphrase')) {
            $results['focus_keyphrase'] = $this->generateFocusKeyphrase($postId, $title, $context);
        }

        if (Settings::isEnabled('enable_seo_title')) {
            $results['seo_title'] = $this->generateSeoTitle($postId, $title, $context);
        }

        return $results;
    }

    private function generateMetaDescription(\WP_Post $post, string $title, string $context): string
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
        $prompt = "Write a meta description for this article.\n\nTitle: {$title}\n\n{$context}";

        $result = $client->generateText($system, $prompt);
        if (!$this->isValidOutput($result)) {
            $this->log($postId, 'meta_description', 'error', 'AI generation failed or returned invalid output');
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        if ($result === '') {
            $this->log($postId, 'meta_description', 'error', 'AI returned empty output after cleanup');
            return 'error_empty';
        }

        update_post_meta($postId, self::YOAST_META_DESC, $result);
        $this->log($postId, 'meta_description', 'success', 'Generated meta description', $result);

        return $result;
    }

    private function generateMetaKeywords(int $postId, string $title, string $context): string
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
        $prompt = "Generate meta keywords for this article.\n\nTitle: {$title}\n\n{$context}";

        $result = $client->generateText($system, $prompt);
        if (!$this->isValidOutput($result)) {
            $this->log($postId, 'meta_keywords', 'error', 'AI generation failed or returned invalid output');
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        if ($result === '') {
            $this->log($postId, 'meta_keywords', 'error', 'AI returned empty output after cleanup');
            return 'error_empty';
        }

        update_post_meta($postId, self::META_KEYWORDS, $result);
        $this->log($postId, 'meta_keywords', 'success', 'Generated meta keywords', $result);

        return $result;
    }

    private function generateFocusKeyphrase(int $postId, string $title, string $context): string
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
        $prompt = "Suggest a focus keyphrase for this article.\n\nTitle: {$title}\n\n{$context}";

        $result = $client->generateText($system, $prompt);
        if (!$this->isValidOutput($result)) {
            $this->log($postId, 'focus_keyphrase', 'error', 'AI generation failed or returned invalid output');
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        if ($result === '') {
            $this->log($postId, 'focus_keyphrase', 'error', 'AI returned empty output after cleanup');
            return 'error_empty';
        }

        update_post_meta($postId, self::YOAST_FOCUS_KW, $result);
        $this->log($postId, 'focus_keyphrase', 'success', 'Generated focus keyphrase', $result);

        return $result;
    }

    private function generateSeoTitle(int $postId, string $title, string $context): string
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
        $prompt = "Write an SEO title for this article.\n\nOriginal title: {$title}\n\n{$context}";

        $result = $client->generateText($system, $prompt);
        if (!$this->isValidOutput($result)) {
            $this->log($postId, 'seo_title', 'error', 'AI generation failed or returned invalid output');
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        if ($result === '') {
            $this->log($postId, 'seo_title', 'error', 'AI returned empty output after cleanup');
            return 'error_empty';
        }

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

    public function buildPostContext(\WP_Post $post): string
    {
        $parts = [];

        $textContent = $post->post_content;
        $youtubeUrls = $this->extractYoutubeInfo($textContent);
        $textContent = wp_strip_all_tags(strip_shortcodes($textContent));
        $textContent = trim(preg_replace('/\s+/', ' ', $textContent) ?? $textContent);

        $hasTextContent = mb_strlen($textContent) > 50;

        if ($hasTextContent) {
            $parts[] = "Content:\n" . mb_substr($textContent, 0, 3000);
        }

        if (!empty($youtubeUrls)) {
            $parts[] = "Embedded YouTube videos:\n" . implode("\n", $youtubeUrls);
        }

        $taxonomies = get_object_taxonomies($post->post_type, 'objects');
        foreach ($taxonomies as $taxonomy) {
            if (!$taxonomy->public) {
                continue;
            }
            $terms = get_the_terms($post->ID, $taxonomy->name);
            if (!empty($terms) && !is_wp_error($terms)) {
                $termNames = array_map(static fn(\WP_Term $t): string => $t->name, $terms);
                $parts[] = "{$taxonomy->label}: " . implode(', ', $termNames);
            }
        }

        if ($post->post_excerpt !== '') {
            $parts[] = "Excerpt: {$post->post_excerpt}";
        }

        if (!$hasTextContent && empty($youtubeUrls)) {
            $attachments = get_attached_media('image', $post->ID);
            if (!empty($attachments)) {
                $imageNames = [];
                foreach (array_slice($attachments, 0, 10) as $att) {
                    $alt = get_post_meta($att->ID, '_wp_attachment_image_alt', true);
                    $imageNames[] = $alt ?: $att->post_title;
                }
                $parts[] = "Attached images: " . implode(', ', $imageNames);
            }

            $parts[] = "(Note: This post has minimal text content — it may be primarily image or video based. Base the SEO content on the title, categories, tags, and any embedded media listed above.)";
        }

        return implode("\n\n", $parts) ?: "(No content available — generate based on the title alone.)";
    }

    private function extractYoutubeInfo(string $content): array
    {
        $urls = [];

        $patterns = [
            '/(?:https?:\/\/)?(?:www\.)?youtube\.com\/watch\?v=([a-zA-Z0-9_-]+)/',
            '/(?:https?:\/\/)?youtu\.be\/([a-zA-Z0-9_-]+)/',
            '/(?:https?:\/\/)?(?:www\.)?youtube\.com\/embed\/([a-zA-Z0-9_-]+)/',
            '/\[youtube[^\]]*\](?:https?:\/\/)?(?:www\.)?youtube\.com\/watch\?v=([a-zA-Z0-9_-]+)/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $content, $matches)) {
                foreach ($matches[1] as $videoId) {
                    $urls[$videoId] = "YouTube video: https://www.youtube.com/watch?v={$videoId}";
                }
            }
        }

        foreach ($urls as $videoId => $_) {
            $title = $this->fetchYoutubeTitle($videoId);
            if ($title !== null) {
                $urls[$videoId] .= " — \"{$title}\"";
            }
        }

        return array_values($urls);
    }

    private function fetchYoutubeTitle(string $videoId): ?string
    {
        $cacheKey = 'aisp_yt_' . $videoId;
        $cached = get_transient($cacheKey);
        if ($cached !== false) {
            return $cached ?: null;
        }

        $oembedUrl = 'https://www.youtube.com/oembed?url=' . urlencode("https://www.youtube.com/watch?v={$videoId}") . '&format=json';
        $response = wp_remote_get($oembedUrl, ['timeout' => 10]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            set_transient($cacheKey, '', HOUR_IN_SECONDS);
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        $title = $data['title'] ?? null;

        set_transient($cacheKey, $title ?? '', DAY_IN_SECONDS);
        return $title;
    }

    private function isValidOutput(string|false $result): bool
    {
        if ($result === false) {
            return false;
        }

        $cleaned = strtolower(trim($result));

        if ($cleaned === '' || mb_strlen($cleaned) < 5) {
            return false;
        }

        $failureIndicators = [
            'i cannot', 'i can\'t', 'i\'m unable', 'i am unable',
            'i don\'t have', 'i do not have', 'not enough information',
            'insufficient information', 'unable to generate',
            'error', 'failed', 'sorry,',
        ];

        foreach ($failureIndicators as $indicator) {
            if (str_starts_with($cleaned, $indicator)) {
                return false;
            }
        }

        return true;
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
