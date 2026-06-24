<?php

declare(strict_types=1);

namespace AISP;

final class ImageProcessor
{
    public function register(): void
    {
        add_action('add_attachment', $this->onUpload(...));
    }

    public function onUpload(int $attachmentId): void
    {
        if (!Settings::isEnabled('enable_auto_on_upload')) {
            return;
        }

        if (!wp_attachment_is_image($attachmentId)) {
            return;
        }

        $this->processImage($attachmentId);
    }

    public function processImage(int $attachmentId): array
    {
        $attachment = get_post($attachmentId);
        if (!$attachment instanceof \WP_Post || $attachment->post_type !== 'attachment') {
            return ['error' => 'Not a valid attachment'];
        }

        if (!wp_attachment_is_image($attachmentId)) {
            return ['error' => 'Not an image'];
        }

        $results = [];

        if (Settings::isEnabled('enable_image_alt')) {
            $results['alt'] = $this->generateAltText($attachmentId);
        }

        if (Settings::isEnabled('enable_image_title')) {
            $results['title'] = $this->generateTitleAttr($attachmentId);
        }

        return $results;
    }

    private function generateAltText(int $attachmentId): string
    {
        $currentAlt = get_post_meta($attachmentId, '_wp_attachment_image_alt', true);
        if ($currentAlt !== '' && $currentAlt !== false) {
            $this->log($attachmentId, 'alt_text', 'skip', 'ALT text already exists');
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $filename = basename(get_attached_file($attachmentId) ?: '');
        $imageUrl = wp_get_attachment_url($attachmentId);

        if (!$imageUrl) {
            return 'error_no_url';
        }

        $language = Settings::get('language');
        $system = "You are an accessibility and SEO expert. Write a concise, descriptive ALT text for the image. Write in {$language}. The ALT text should be 10-15 words, describe what's in the image, and be useful for screen readers. Do not start with 'Image of' or 'Photo of'. Output ONLY the ALT text, nothing else.";
        $prompt = "Write ALT text for this image. The filename is: {$filename}";

        $mediumUrl = $this->getMediumSizeUrl($attachmentId) ?? $imageUrl;
        $result = $client->generateFromImage($system, $mediumUrl, $prompt);

        if (!$this->isValidOutput($result)) {
            $result = $this->generateAltFromFilename($client, $filename, $language);
        }

        if (!$this->isValidOutput($result)) {
            $this->log($attachmentId, 'alt_text', 'error', 'AI generation failed or returned invalid output');
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        if ($result === '') {
            $this->log($attachmentId, 'alt_text', 'error', 'AI returned empty output after cleanup');
            return 'error_empty';
        }

        update_post_meta($attachmentId, '_wp_attachment_image_alt', $result);
        $this->log($attachmentId, 'alt_text', 'success', 'Generated ALT text', $result);

        return $result;
    }

    private function generateTitleAttr(int $attachmentId): string
    {
        $attachment = get_post($attachmentId);
        if (!$attachment) {
            return 'error';
        }

        $currentTitle = $attachment->post_title;
        $filename = pathinfo(basename(get_attached_file($attachmentId) ?: ''), PATHINFO_FILENAME);
        $cleanFilename = str_replace(['-', '_'], ' ', $filename);

        if ($currentTitle !== '' && $currentTitle !== $cleanFilename && $currentTitle !== $filename) {
            $this->log($attachmentId, 'image_title', 'skip', 'Title already customized');
            return 'skipped_exists';
        }

        $client = ApiClient::create();
        if ($client === false) {
            return 'error_no_api_key';
        }

        $language = Settings::get('language');
        $altText = get_post_meta($attachmentId, '_wp_attachment_image_alt', true);
        $context = $altText ? "ALT text: {$altText}" : "Filename: {$cleanFilename}";

        $system = "You are an SEO expert. Write a brief, descriptive title for an image. Write in {$language}. Keep it under 60 characters. Output ONLY the title, nothing else.";
        $prompt = "Write an image title. {$context}";

        $result = $client->generateText($system, $prompt);
        if (!$this->isValidOutput($result)) {
            $this->log($attachmentId, 'image_title', 'error', 'AI generation failed or returned invalid output');
            return 'error_api';
        }

        $result = $this->cleanOutput($result);
        if ($result === '') {
            $this->log($attachmentId, 'image_title', 'error', 'AI returned empty output after cleanup');
            return 'error_empty';
        }

        wp_update_post([
            'ID'         => $attachmentId,
            'post_title' => $result,
        ]);
        $this->log($attachmentId, 'image_title', 'success', 'Generated image title', $result);

        return $result;
    }

    public function scanImages(): array
    {
        $images = get_posts([
            'post_type'      => 'attachment',
            'post_mime_type' => 'image',
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);

        $needsWork = [];

        foreach ($images as $imageId) {
            $missing = [];

            if (Settings::isEnabled('enable_image_alt')) {
                $alt = get_post_meta($imageId, '_wp_attachment_image_alt', true);
                if ($alt === '' || $alt === false) {
                    $missing[] = 'alt_text';
                }
            }

            if (Settings::isEnabled('enable_image_title')) {
                $attachment = get_post($imageId);
                $filename = pathinfo(basename(get_attached_file($imageId) ?: ''), PATHINFO_FILENAME);
                $cleanFilename = str_replace(['-', '_'], ' ', $filename);
                $currentTitle = $attachment?->post_title ?? '';

                if ($currentTitle === '' || $currentTitle === $cleanFilename || $currentTitle === $filename) {
                    $missing[] = 'image_title';
                }
            }

            if (!empty($missing)) {
                $needsWork[] = [
                    'id'       => $imageId,
                    'filename' => basename(get_attached_file($imageId) ?: ''),
                    'missing'  => $missing,
                ];
            }
        }

        return $needsWork;
    }

    private function generateAltFromFilename(ApiClient $client, string $filename, string $language): string|false
    {
        $cleanName = pathinfo($filename, PATHINFO_FILENAME);
        $cleanName = str_replace(['-', '_'], ' ', $cleanName);
        $cleanName = preg_replace('/\d{2,}/', '', $cleanName) ?? $cleanName;
        $cleanName = trim($cleanName);

        if ($cleanName === '') {
            return false;
        }

        $system = "You are an accessibility expert. Based on the image filename, write a descriptive ALT text. Write in {$language}. Keep it concise (10-15 words). Do not start with 'Image of'. Output ONLY the ALT text.";
        return $client->generateText($system, "Image filename: {$cleanName}");
    }

    private function getMediumSizeUrl(int $attachmentId): ?string
    {
        $src = wp_get_attachment_image_src($attachmentId, 'medium');
        return $src[0] ?? null;
    }

    private function isValidOutput(string|false $result): bool
    {
        if ($result === false) {
            return false;
        }

        $cleaned = strtolower(trim($result));

        if ($cleaned === '' || mb_strlen($cleaned) < 3) {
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

    private function log(int $attachmentId, string $field, string $type, string $message, string $generated = ''): void
    {
        if (!Settings::isEnabled('enable_activity_log')) {
            return;
        }

        ActivityLog::add(
            type: $type,
            message: $message,
            objectType: 'image',
            objectId: $attachmentId,
            fieldName: $field,
            generatedText: $generated,
        );
    }
}
