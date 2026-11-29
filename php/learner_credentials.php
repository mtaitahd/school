<?php
/**
 * Shared learner username format: SMART/chil/001, SMART/chil/002, ...
 */
function learner_next_username($database): string
{
    $row = $database->fetchOne(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(username, 12) AS UNSIGNED)), 0) + 1 AS next_num
         FROM users
         WHERE role = 'learner' AND username LIKE 'SMART/chil/%'"
    );
    $next = max(1, (int) ($row['next_num'] ?? 1));

    do {
        $username = 'SMART/chil/' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
        $exists = $database->fetchOne(
            'SELECT user_id FROM users WHERE LOWER(username) = LOWER(?)',
            [$username]
        );
        $next++;
    } while ($exists);

    return $username;
}
