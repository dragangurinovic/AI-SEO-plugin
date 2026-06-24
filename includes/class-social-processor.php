<?php

declare(strict_types=1);

namespace AISP;

final class SocialProcessor
{
    private const YOAST_OG_TITLE = '_yoast_wpseo_opengraph-title';
    private const YOAST_OG_DESC = '_yoast_wpseo_opengraph-description';
    private const YOAST_TWITTER_TITLE = '_yoast_wpseo_twitter-title';
    private const YOAST_TWITTER_DESC = '_yoast_wpseo_twitter-description';

    public function processPost(int $postId): array
    {
        $post = get_post($postId);
        if (!$post instanceof \WP_Post) {
            return ['error' => 'Post not found'];
        }

        $results = [];
        $content = $this->getPostContent($post);
        $title = $post->post_title;

        if (Settings::isEnabled('enable_og_meta')) {
            $results['og_title'] = $this->generateOgTitle($postId, $title);
            $results['og_description'] = $this->generateOgDescription($postId, $title, $content);
        }

        if (Settings::isEnabled('enable_twitter_meta')) {
            $results['twitter_title'] = $this->generateTwitterTitle($postId, $title);
            $results['twitter_description'] = $this->generateTwitterDescription($postId, $title, $content);
        }

        return $results;
    }

    public function scanPosts(): array
    {
        $postTypes = get_post_types(['public' => true], 'names');
        unset($postTypes['attachment']);

        $posts = get_posts([
            'post_type'      => array_values($postTypes),
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);

        $needsWork = [];

        foreach ($posts as $postId) {
            $missing = [];

            if (Settings::isEnabled('enable_og_meta')) {
                if (!get_post_meta($postId, self::YOAST_OG_TITLE, true)) {
                    $missing[] = 'og_title';
                }
                if (!get_post_meta($postId, self::YOAST_OG_DESC, true)) {
                    $missing[] = 'og_description';
                }
            }

            if (Settings::isEnabled('enable_twitter_meta')) {
                if (!get_post_meta($postId, self::YOAST_TWITTER_TITLE, true)) {
                    $missing[] = 'twitter_title';
                }
                if (!get_post_meta($postId, self::YOAST_TWITTER_DESC, true)) {
                    $missing[] = 'twitter_description';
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

    private function generateOgTitle(int $postId, string $title): string
    {
        $current = get_post_meta($postId, self::YOAST_OG_TITLE, true);
        if ($current !== '' && $current !== false) {
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $system = "You are a social media SEO expert. Write a compelling Open Graph title for social sharing. Write in {$language}. Keep it under 60 characters, engaging, and click-worthy. Output ONLY the title, nothing else.";
        $prompt = "Write an Open Graph title for this article: {$title}";

        $result = $client->generateText($system, $prompt);
        if ($result === false) {
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        update_post_meta($postId, self::YOAST_OG_TITLE, $result);
        $this->log($postId, 'og_title', 'success', 'Generated OG title', $result);

        return $result;
    }

    private function generateOgDescription(int $postId, string $title, string $content): string
    {
        $current = get_post_meta($postId, self::YOAST_OG_DESC, true);
        if ($current !== '' && $current !== false) {
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $tone = Settings::get('tone');
        $system = "You are a social media expert. Write an Open Graph description for social sharing. Write in {$language} with a {$tone} tone in first person. Keep it under 200 characters, engaging. Output ONLY the description, nothing else.";
        $prompt = "Write an OG description.\n\nTitle: {$title}\n\nContent:\n" . mb_substr($content, 0, 2000);

        $result = $client->generateText($system, $prompt);
        if ($result === false) {
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        update_post_meta($postId, self::YOAST_OG_DESC, $result);
        $this->log($postId, 'og_description', 'success', 'Generated OG description', $result);

        return $result;
    }

    private function generateTwitterTitle(int $postId, string $title): string
    {
        $current = get_post_meta($postId, self::YOAST_TWITTER_TITLE, true);
        if ($current !== '' && $current !== false) {
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $system = "You are a social media expert. Write a compelling Twitter/X card title. Write in {$language}. Keep it under 70 characters. Output ONLY the title, nothing else.";
        $prompt = "Write a Twitter card title for: {$title}";

        $result = $client->generateText($system, $prompt);
        if ($result === false) {
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        update_post_meta($postId, self::YOAST_TWITTER_TITLE, $result);
        $this->log($postId, 'twitter_title', 'success', 'Generated Twitter title', $result);

        return $result;
    }

    private function generateTwitterDescription(int $postId, string $title, string $content): string
    {
        $current = get_post_meta($postId, self::YOAST_TWITTER_DESC, true);
        if ($current !== '' && $current !== false) {
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $tone = Settings::get('tone');
        $system = "You are a social media expert. Write a Twitter/X card description. Write in {$language} with a {$tone} tone in first person. Keep it under 200 characters. Output ONLY the description, nothing else.";
        $prompt = "Write a Twitter card description.\n\nTitle: {$title}\n\nContent:\n" . mb_substr($content, 0, 2000);

        $result = $client->generateText($system, $prompt);
        if ($result === false) {
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        update_post_meta($postId, self::YOAST_TWITTER_DESC, $result);
        $this->log($postId, 'twitter_description', 'success', 'Generated Twitter description', $result);

        return $result;
    }

    private function getPostContent(\WP_Post $post): string
    {
        $content = wp_strip_all_tags(strip_shortcodes($post->post_content));
        return trim(preg_replace('/\s+/', ' ', $content) ?? $content);
    }

    private function cleanOutput(string $text): string
    {
        return sanitize_text_field(trim($text, " \t\n\r\0\x0B\"'"));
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
