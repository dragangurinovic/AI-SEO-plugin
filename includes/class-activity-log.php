<?php

declare(strict_types=1);

namespace AISP;

final class ActivityLog
{
    private const TABLE_SUFFIX = 'aisp_activity_log';
    private const MAX_ENTRIES = 5000;

    public static function tableName(): string
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    public static function createTable(): void
    {
        global $wpdb;
        $table = self::tableName();
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            type VARCHAR(20) NOT NULL DEFAULT 'info',
            object_type VARCHAR(20) NOT NULL DEFAULT '',
            object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            field_name VARCHAR(100) NOT NULL DEFAULT '',
            message TEXT NOT NULL,
            generated_text TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            KEY idx_created (created_at),
            KEY idx_object (object_type, object_id)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function add(
        string $type = 'info',
        string $message = '',
        string $objectType = '',
        int $objectId = 0,
        string $fieldName = '',
        string $generatedText = '',
    ): void {
        global $wpdb;

        $wpdb->insert(self::tableName(), [
            'type'           => $type,
            'object_type'    => $objectType,
            'object_id'      => $objectId,
            'field_name'     => $fieldName,
            'message'        => $message,
            'generated_text' => $generatedText,
        ]);

        self::pruneOldEntries();
    }

    public static function getEntries(int $limit = 100, int $offset = 0, string $type = ''): array
    {
        global $wpdb;
        $table = self::tableName();

        $where = '';
        $params = [];
        if ($type !== '') {
            $where = 'WHERE type = %s';
            $params[] = $type;
        }

        $params[] = $limit;
        $params[] = $offset;

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d",
                ...$params,
            ),
            ARRAY_A,
        ) ?: [];
    }

    public static function count(string $type = ''): int
    {
        global $wpdb;
        $table = self::tableName();

        if ($type !== '') {
            return (int) $wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE type = %s", $type),
            );
        }

        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    public static function clear(): void
    {
        global $wpdb;
        $wpdb->query("TRUNCATE TABLE " . self::tableName());
    }

    private static function pruneOldEntries(): void
    {
        global $wpdb;
        $table = self::tableName();
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");

        if ($count > self::MAX_ENTRIES) {
            $deleteCount = $count - self::MAX_ENTRIES;
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$table} ORDER BY created_at ASC LIMIT %d",
                    $deleteCount,
                ),
            );
        }
    }

    public static function dropTable(): void
    {
        global $wpdb;
        $wpdb->query("DROP TABLE IF EXISTS " . self::tableName());
    }
}
