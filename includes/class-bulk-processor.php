<?php

declare(strict_types=1);

namespace AISP;

final class BulkProcessor
{
    private const CRON_HOOK = 'aisp_bulk_process_batch';
    private const TRANSIENT_PREFIX = 'aisp_bulk_';

    public function register(): void
    {
        add_action(self::CRON_HOOK, $this->processCronBatch(...));
    }

    public function startBulkProcess(string $type, array $itemIds): string
    {
        $jobId = wp_generate_uuid4();
        $batchSize = (int) Settings::get('batch_size');

        $batches = array_chunk($itemIds, $batchSize);

        set_transient(self::TRANSIENT_PREFIX . $jobId, [
            'type'       => $type,
            'total'      => count($itemIds),
            'processed'  => 0,
            'errors'     => 0,
            'batches'    => $batches,
            'current'    => 0,
            'status'     => 'running',
            'cancelled'  => false,
        ], HOUR_IN_SECONDS);

        if (!empty($batches)) {
            wp_schedule_single_event(time(), self::CRON_HOOK, [$jobId]);
            spawn_cron();
        }

        return $jobId;
    }

    public function processCronBatch(string $jobId): void
    {
        $job = get_transient(self::TRANSIENT_PREFIX . $jobId);
        if (!$job || $job['cancelled'] || $job['status'] === 'complete') {
            return;
        }

        $batchIndex = $job['current'];
        if (!isset($job['batches'][$batchIndex])) {
            $job['status'] = 'complete';
            set_transient(self::TRANSIENT_PREFIX . $jobId, $job, HOUR_IN_SECONDS);
            return;
        }

        $batch = $job['batches'][$batchIndex];
        $processed = 0;
        $errors = 0;

        foreach ($batch as $itemId) {
            $refreshed = get_transient(self::TRANSIENT_PREFIX . $jobId);
            if ($refreshed && $refreshed['cancelled']) {
                $job['cancelled'] = true;
                $job['status'] = 'cancelled';
                set_transient(self::TRANSIENT_PREFIX . $jobId, $job, HOUR_IN_SECONDS);
                return;
            }

            $result = match ($job['type']) {
                'posts'  => $this->processPostItem($itemId),
                'images' => $this->processImageItem($itemId),
                default  => false,
            };

            $processed++;
            if ($result === false) {
                $errors++;
            }

            usleep(200_000);
        }

        $job['processed'] += $processed;
        $job['errors'] += $errors;
        $job['current'] = $batchIndex + 1;

        if ($job['current'] >= count($job['batches'])) {
            $job['status'] = 'complete';
        }

        set_transient(self::TRANSIENT_PREFIX . $jobId, $job, HOUR_IN_SECONDS);

        if ($job['status'] !== 'complete') {
            wp_schedule_single_event(time() + 2, self::CRON_HOOK, [$jobId]);
            spawn_cron();
        }
    }

    public function processBatchDirect(string $type, array $itemIds): array
    {
        $results = [];

        foreach ($itemIds as $itemId) {
            $result = match ($type) {
                'posts'  => $this->processPostItem((int) $itemId),
                'images' => $this->processImageItem((int) $itemId),
                default  => false,
            };

            $results[$itemId] = $result;
            usleep(200_000);
        }

        return $results;
    }

    private function processPostItem(int $postId): bool
    {
        $postProcessor = new PostProcessor();
        $socialProcessor = new SocialProcessor();

        $postResult = $postProcessor->processPost($postId);
        $socialResult = $socialProcessor->processPost($postId);

        $allResults = array_merge($postResult, $socialResult);

        foreach ($allResults as $result) {
            if (str_starts_with((string) $result, 'error')) {
                return false;
            }
        }

        return true;
    }

    private function processImageItem(int $attachmentId): bool
    {
        $imageProcessor = new ImageProcessor();
        $results = $imageProcessor->processImage($attachmentId);

        foreach ($results as $result) {
            if (str_starts_with((string) $result, 'error')) {
                return false;
            }
        }

        return true;
    }

    public function getJobStatus(string $jobId): array|false
    {
        return get_transient(self::TRANSIENT_PREFIX . $jobId) ?: false;
    }

    public function cancelJob(string $jobId): bool
    {
        $job = get_transient(self::TRANSIENT_PREFIX . $jobId);
        if (!$job) {
            return false;
        }

        $job['cancelled'] = true;
        $job['status'] = 'cancelled';
        set_transient(self::TRANSIENT_PREFIX . $jobId, $job, HOUR_IN_SECONDS);
        return true;
    }
}
