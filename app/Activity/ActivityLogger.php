<?php

declare(strict_types=1);

namespace TallerApp\Activity;

use PDO;

final class ActivityLogger
{
    public static function log(PDO $database, ?int $userId, string $action, string $entityType, int $entityId): void
    {
        $statement = $database->prepare(
            'INSERT INTO activity_log (user_id, action, entity_type, entity_id, details)
             VALUES (:user_id, :action, :entity_type, :entity_id, NULL)'
        );

        $statement->execute([
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ]);
    }

    private function __construct()
    {
    }
}
