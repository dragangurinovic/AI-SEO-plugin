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
        $postProcessor = new PostProcessor();
        $context = $postProcessor->buildPostContext($post);
        $title = $post->post_title;

        if (Settings::isEnabled('enable_og_meta')) {
            $results['og_title'] = $this->generateField(
                postId: $postId,
                metaKey: self::YOAST_OG_TITLE,
                fieldName: 'og_title',
                system: $this->buildSocialPrompt('og_title'),
                prompt: "Write an Open Graph title for this article.\n\nTitle: {$title}\n\n{$context}",
            );
            $results['og_description'] = $this->generateField(
                postId: $postId,
                metaKey: self::YOAST_OG_DESC,
                fieldName: 'og_description',
                system: $this->buildSocialPrompt('og_description'),
                prompt: "Write an OG description.\n\nTitle: {$title}\n\n{$context}",
            );
        }

        if (Settings::isEnabled('enable_twitter_meta')) {
            $results['twitter_title'] = $this->generateField(
                postId: $postId,
                metaKey: self::YOAST_TWITTER_TITLE,
                fieldName: 'twitter_title',
                system: $this->buildSocialPrompt('twitter_title'),
                prompt: "Write a Twitter/X card title for this article.\n\nTitle: {$title}\n\n{$context}",
            );
            $results['twitter_description'] = $this->generateField(
                postId: $postId,
                metaKey: self::YOAST_TWITTER_DESC,
                fieldName: 'twitter_description',
                system: $this->buildSocialPrompt('twitter_description'),
                prompt: "Write a Twitter/X card description.\n\nTitle: {$title}\n\n{$context}",
            );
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

    private function generateField(int $postId, string $metaKey, string $fieldName, string $system, string $prompt): string
    {
        $current = get_post_meta($postId, $metaKey, true);
        if ($current !== '' && $current !== false) {
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $result = $client->generateText($system, $prompt);
        if (!$this->isValidOutput($result)) {
            $this->log($postId, $fieldName, 'error', 'AI generation failed or returned invalid output');
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        if ($result === '') {
            $this->log($postId, $fieldName, 'error', 'AI returned empty output after cleanup');
            return 'error_empty';
        }

        update_post_meta($postId, $metaKey, $result);
        $this->log($postId, $fieldName, 'success', "Generated {$fieldName}", $result);

        return $result;
    }

    private function buildSocialPrompt(string $field): string
    {
        $language = Settings::get('language');
        $tone = Settings::get('tone');

        return match ($field) {
            'og_title' => <<<PROMPT
You are a social media copywriter. Write an Open Graph title in {$language} with a {$tone} tone.

RULES:
- Maximum 60 characters (hard limit)
- Make it engaging and click-worthy for Facebook/LinkedIn feeds
- Front-load the most interesting word or hook
- Can differ from the article title — optimize for social engagement, not search
- NEVER start with "Discover" or "Explore" every time — vary your approach
- Output ONLY the title — no quotes, no labels
PROMPT,
            'og_description' => <<<PROMPT
You are a social media copywriter. Write an Open Graph description in {$language} with a {$tone} tone.

RULES:
- Maximum 200 characters (hard limit)
- Write from the author's perspective but DO NOT start with "I"
- Tell the reader what's in it for THEM — what will they learn, gain, or feel?
- Use a conversational hook that makes people stop scrolling
- Vary your sentence structure: question, bold claim, surprising stat, or direct benefit
- NEVER start with "I explore", "I share", "I discuss", or "In this post"
- Output ONLY the description — no quotes, no labels
PROMPT,
            'twitter_title' => <<<PROMPT
You are a social media copywriter for Twitter/X. Write a card title in {$language} with a {$tone} tone.

RULES:
- Maximum 70 characters (hard limit)
- Twitter rewards punchy, direct language — be concise and bold
- Use power words or curiosity gaps
- Can use a different angle than the article title
- Output ONLY the title — no quotes, no labels
PROMPT,
            'twitter_description' => <<<PROMPT
You are a social media copywriter for Twitter/X. Write a card description in {$language} with a {$tone} tone.

RULES:
- Maximum 200 characters (hard limit)
- Write from the author's perspective but DO NOT start with "I"
- Be punchy and direct — match Twitter's fast-paced tone
- Focus on the single most compelling takeaway from the content
- NEVER start with "I explore", "I share", "I discuss", or generic openings
- Output ONLY the description — no quotes, no labels
PROMPT,
        };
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
