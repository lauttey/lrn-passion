<?php
/** The signed-in person's own account: profile, password and notifications. */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    $me = current_user();
    if (!$me) {
        json_out(['ok' => false, 'error' => 'Your session ended. Sign in again.'], 401);
    }
    switch ($in['action'] ?? '') {
        case 'save':
            save_profile($me, $in);
            return [];
        case 'favorite':
            return ['favorites' => set_favorite($me, (int) ($in['product_id'] ?? 0), !empty($in['on']))];
        case 'read_notifications':
            read_notifications((int) $me['user_id']);
            return [];
        case 'poll_notifications':
            // new notifications since the last one this page has seen (for order alerts)
            $after = (int) ($in['after'] ?? 0);
            $new = array_values(array_filter(rows('notifications'), fn ($n) => (int) $n['user_id'] === (int) $me['user_id'] && (int) $n['notification_id'] > $after));
            usort($new, fn ($a, $b) => (int) $a['notification_id'] <=> (int) $b['notification_id']);
            $new = array_slice($new, -5);
            return [
                'items' => array_map(fn ($n) => ['id' => (int) $n['notification_id'], 'order_id' => $n['order_id'] ? (int) $n['order_id'] : null,
                    'title' => $n['title'], 'message' => $n['message'], 'url' => notification_link($n, $me), 'time' => rel_time($n['created_at'])], $new),
                'unread' => unread_notifications((int) $me['user_id']),
            ];
    }
    fail('Unknown action.');
});
