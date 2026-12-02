<?php
/**
 * The AI assistant (chat bubble). ask: { messages: [{role, content}, …] } → { reply }.
 * Open to everyone; signed-in customers also get answers about their own orders.
 */
require __DIR__ . '/_api.php';

set_time_limit(90); // a question can take a few calls to Groq

api_run(function (array $in) {
    if (!assistant_enabled()) {
        fail('The assistant is not set up yet.');
    }
    switch ($in['action'] ?? '') {
        case 'ask':
            $msgs = is_array($in['messages'] ?? null) ? $in['messages'] : [];
            return ['reply' => assistant_reply(current_user(), $msgs)];
    }
    fail('Unknown action.');
});
