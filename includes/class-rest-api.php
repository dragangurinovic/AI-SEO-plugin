<?php

declare(strict_types=1);

namespace AISP;

final class RestApi
{
    private const NAMESPACE = 'aisp/v1';

    public function register(): void
    {
        add_action('rest_api_init', $this->registerRoutes(...));
    }

    private function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/scan/posts', [
            'methods'             => 'GET',
            'callback'            => $this->scanPosts(...),
            'permission_callback' => $this->checkPermission(...),
        ]);

        register_rest_route(self::NAMESPACE, '/scan/images', [
            'methods'             => 'GET',
            'callback'            => $this->scanImages(...),
            'permission_callback' => $this->checkPermission(...),
        ]);

        register_rest_route(self::NAMESPACE, '/process/posts', [
            'methods'             => 'POST',
            'callback'            => $this->processPosts(...),
            'permission_callback' => $this->checkPermission(...),
            'args'                => [
                'ids' => [
                    'required'          => true,
                    'type'              => 'array',
                    'items'             => ['type' => 'integer'],
                    'sanitize_callback' => static fn(array $ids): array => array_map('intval', $ids),
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/process/images', [
            'methods'             => 'POST',
            'callback'            => $this->processImages(...),
            'permission_callback' => $this->checkPermission(...),
            'args'                => [
                'ids' => [
                    'required'          => true,
                    'type'              => 'array',
                    'items'             => ['type' => 'integer'],
                    'sanitize_callback' => static fn(array $ids): array => array_map('intval', $ids),
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/process/single-post', [
            'methods'             => 'POST',
            'callback'            => $this->processSinglePost(...),
            'permission_callback' => $this->checkPermission(...),
            'args'                => [
                'id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'force' => [
                    'type'    => 'boolean',
                    'default' => false,
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/test-api', [
            'methods'             => 'POST',
            'callback'            => $this->testApi(...),
            'permission_callback' => $this->checkPermission(...),
            'args'                => [
                'api_key' => [
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                    'default'           => '',
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/log/clear', [
            'methods'             => 'POST',
            'callback'            => $this->clearLog(...),
            'permission_callback' => $this->checkPermission(...),
        ]);

        register_rest_route(self::NAMESPACE, '/job/(?P<id>[a-f0-9-]+)', [
            'methods'             => 'GET',
            'callback'            => $this->getJobStatus(...),
            'permission_callback' => $this->checkPermission(...),
        ]);

        register_rest_route(self::NAMESPACE, '/job/(?P<id>[a-f0-9-]+)/cancel', [
            'methods'             => 'POST',
            'callback'            => $this->cancelJob(...),
            'permission_callback' => $this->checkPermission(...),
        ]);
    }

    private function checkPermission(): bool
    {
        return current_user_can('manage_options');
    }

    private function scanPosts(\WP_REST_Request $request): \WP_REST_Response
    {
        $postProcessor = new PostProcessor();
        $socialProcessor = new SocialProcessor();

        $postItems = $postProcessor->scanPosts();
        $socialItems = $socialProcessor->scanPosts();

        $merged = $this->mergeScans($postItems, $socialItems);

        return new \WP_REST_Response([
            'items' => $merged,
            'total' => count($merged),
        ]);
    }

    private function scanImages(\WP_REST_Request $request): \WP_REST_Response
    {
        $imageProcessor = new ImageProcessor();
        $items = $imageProcessor->scanImages();

        return new \WP_REST_Response([
            'items' => $items,
            'total' => count($items),
        ]);
    }

    private function processPosts(\WP_REST_Request $request): \WP_REST_Response
    {
        $ids = $request->get_param('ids');
        $bulkProcessor = new BulkProcessor();
        $results = $bulkProcessor->processBatchDirect('posts', $ids);

        return new \WP_REST_Response([
            'results'   => $results,
            'processed' => count(array_filter($results)),
            'errors'    => count(array_filter($results, static fn($r) => $r === false)),
        ]);
    }

    private function processImages(\WP_REST_Request $request): \WP_REST_Response
    {
        $ids = $request->get_param('ids');
        $bulkProcessor = new BulkProcessor();
        $results = $bulkProcessor->processBatchDirect('images', $ids);

        return new \WP_REST_Response([
            'results'   => $results,
            'processed' => count(array_filter($results)),
            'errors'    => count(array_filter($results, static fn($r) => $r === false)),
        ]);
    }

    private function processSinglePost(\WP_REST_Request $request): \WP_REST_Response
    {
        $postId = (int) $request->get_param('id');
        $force = (bool) $request->get_param('force');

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

        return new \WP_REST_Response([
            'post_id' => $postId,
            'results' => array_merge($postResults, $socialResults),
        ]);
    }

    private function testApi(\WP_REST_Request $request): \WP_REST_Response
    {
        $apiKey = $request->get_param('api_key');

        if ($apiKey !== '') {
            $options = get_option('aisp_settings', Settings::$defaults);
            $model = !empty($options['model']) ? $options['model'] : 'claude-haiku-4-5-20251001';
            $client = new ApiClient(apiKey: $apiKey, model: $model);
        } else {
            $client = ApiClient::create();
        }

        if ($client === false) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => 'API key not configured. Enter your key and try again.',
            ], 400);
        }

        $result = $client->generateText(
            'You are a helpful assistant.',
            'Reply with exactly: "API connection successful"',
        );

        if ($result === false) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => 'API connection failed. Check your API key.',
            ], 400);
        }

        return new \WP_REST_Response([
            'success' => true,
            'message' => 'Connected successfully! Response: ' . $result,
        ]);
    }

    private function clearLog(\WP_REST_Request $request): \WP_REST_Response
    {
        ActivityLog::clear();
        return new \WP_REST_Response(['success' => true]);
    }

    private function getJobStatus(\WP_REST_Request $request): \WP_REST_Response
    {
        $jobId = $request->get_param('id');
        $bulkProcessor = new BulkProcessor();
        $status = $bulkProcessor->getJobStatus($jobId);

        if ($status === false) {
            return new \WP_REST_Response(['error' => 'Job not found'], 404);
        }

        return new \WP_REST_Response([
            'status'    => $status['status'],
            'total'     => $status['total'],
            'processed' => $status['processed'],
            'errors'    => $status['errors'],
        ]);
    }

    private function cancelJob(\WP_REST_Request $request): \WP_REST_Response
    {
        $jobId = $request->get_param('id');
        $bulkProcessor = new BulkProcessor();
        $bulkProcessor->cancelJob($jobId);
        return new \WP_REST_Response(['success' => true]);
    }

    private function mergeScans(array $postItems, array $socialItems): array
    {
        $merged = [];

        foreach ($postItems as $item) {
            $merged[$item['id']] = $item;
        }

        foreach ($socialItems as $item) {
            if (isset($merged[$item['id']])) {
                $merged[$item['id']]['missing'] = array_unique(
                    array_merge($merged[$item['id']]['missing'], $item['missing']),
                );
            } else {
                $merged[$item['id']] = $item;
            }
        }

        return array_values($merged);
    }
}
