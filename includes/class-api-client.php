<?php

declare(strict_types=1);

namespace AISP;

final class ApiClient
{
    private const API_URL = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2023-06-01';
    private const DEFAULT_MODEL = 'claude-haiku-4-5-20251001';
    private const MAX_TOKENS_TEXT = 1024;
    private const MAX_TOKENS_VISION = 512;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = self::DEFAULT_MODEL,
    ) {}

    public function generateText(string $systemPrompt, string $userPrompt): string|false
    {
        $body = [
            'model'      => $this->model,
            'max_tokens' => self::MAX_TOKENS_TEXT,
            'system'     => $systemPrompt,
            'messages'   => [
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ];

        return $this->request($body);
    }

    public function generateFromImage(string $systemPrompt, string $imageUrl, string $userPrompt): string|false
    {
        $imageData = $this->fetchImageAsBase64($imageUrl);
        if ($imageData === false) {
            return false;
        }

        $body = [
            'model'      => $this->model,
            'max_tokens' => self::MAX_TOKENS_VISION,
            'system'     => $systemPrompt,
            'messages'   => [
                [
                    'role'    => 'user',
                    'content' => [
                        [
                            'type'   => 'image',
                            'source' => [
                                'type'         => 'base64',
                                'media_type'   => $imageData['mime'],
                                'data'         => $imageData['data'],
                            ],
                        ],
                        [
                            'type' => 'text',
                            'text' => $userPrompt,
                        ],
                    ],
                ],
            ],
        ];

        return $this->request($body);
    }

    private function request(array $body): string|false
    {
        $response = wp_remote_post(self::API_URL, [
            'timeout' => 60,
            'headers' => [
                'Content-Type'      => 'application/json',
                'x-api-key'         => $this->apiKey,
                'anthropic-version' => self::API_VERSION,
            ],
            'body' => wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            ActivityLog::add(
                type: 'error',
                message: 'API request failed: ' . $response->get_error_message(),
            );
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        $responseBody = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            $errorMsg = $responseBody['error']['message'] ?? "HTTP {$code}";
            ActivityLog::add(type: 'error', message: "API error: {$errorMsg}");
            return false;
        }

        return $responseBody['content'][0]['text'] ?? false;
    }

    private function fetchImageAsBase64(string $url): array|false
    {
        $response = wp_remote_get($url, ['timeout' => 30]);

        if (is_wp_error($response)) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        $contentType = wp_remote_retrieve_header($response, 'content-type');

        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $mime = explode(';', (string) $contentType)[0];

        if (!in_array($mime, $allowedMimes, true)) {
            $filePath = get_attached_file((int) attachment_url_to_postid($url));
            if ($filePath && file_exists($filePath)) {
                $mime = mime_content_type($filePath) ?: 'image/jpeg';
                if (!in_array($mime, $allowedMimes, true)) {
                    return false;
                }
            } else {
                return false;
            }
        }

        return [
            'mime' => $mime,
            'data' => base64_encode($body),
        ];
    }

    public static function create(): self|false
    {
        $options = get_option('aisp_settings', []);
        $apiKey = $options['api_key'] ?? '';

        if ($apiKey === '') {
            return false;
        }

        $model = !empty($options['model']) ? $options['model'] : self::DEFAULT_MODEL;

        return new self(apiKey: $apiKey, model: $model);
    }
}
