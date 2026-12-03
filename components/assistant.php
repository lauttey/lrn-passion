<?php
/**
 * The AI assistant's chat bubble (bottom right) on the home page and every signed-in page, once a Groq key is
 * set (see includes/assistant.php). What it can answer depends on the person's roles (includes/assistant_tools.php).
 */
if (!assistant_enabled()) {
    return;
}
$__me = current_user();
$__roles = assistant_roles($__me);
$__first = $__me ? (string) $__me['first_name'] : '';
if (in_array('SUPERVISOR', $__roles, true)) {
    $__chips = ['How were sales this week?', 'What\'s low on stock?', 'Which shifts still need a grade?', 'Who has the best grades this month?'];
    $__about = 'Sales, orders, stock, staff and the menu';
} elseif (in_array('ADMIN', $__roles, true) && !in_array('STAFF', $__roles, true)) {
    $__chips = ['Who changed something today?', 'What\'s in the Archive?', 'Any closed days coming up?', 'Who are the staff?'];
    $__about = 'Accounts, stations, the activity log and settings';
} elseif (in_array('STAFF', $__roles, true)) {
    $__chips = ['What orders are waiting?', 'What\'s low on stock?', 'What\'s my schedule this week?', 'How are my grades?'];
    $__about = 'Orders, stock, your schedule and the menu';
} elseif ($__me) {
    $__chips = ['Where\'s my latest order?', 'What\'s available today?', 'Are you open now?', 'How much is delivery?'];
    $__about = 'Menu, hours, delivery and your orders';
} else {
    $__chips = ['What\'s available today?', 'Are you open now?', 'How much is delivery?', 'How do I order?'];
    $__about = 'Menu, hours and delivery';
}
?>
<link rel="stylesheet" href="<?= e(asset('styles/assistant.css')) ?>">
<div class="ai" data-ai data-user="<?= $__me ? (int) $__me['user_id'] : 0 ?>">
    <button type="button" class="ai-fab" data-ai-toggle aria-expanded="false" aria-controls="ai-panel" title="AI Chatbot">
        <?= icon('sparkle') ?><span class="ai-fab-label">AI Chatbot</span>
    </button>
    <section class="ai-panel" id="ai-panel" role="dialog" aria-label="AI Chatbot" hidden>
        <header class="ai-head">
            <span class="ai-avatar"><?= icon('sparkle') ?></span>
            <div class="ai-title"><strong>AI Chatbot <span class="ai-badge">AI</span></strong><small>Automatic answers · <?= e($__about) ?></small></div>
            <button type="button" class="icon-btn" data-ai-reset title="Start over" aria-label="Start over"><?= icon('refresh') ?></button>
            <button type="button" class="icon-btn" data-ai-toggle title="Close" aria-label="Close"><?= icon('x') ?></button>
        </header>
        <div class="ai-log" data-ai-log aria-live="polite">
            <div class="ai-msg is-bot"><p>Hi<?= $__first !== '' ? ' ' . e($__first) : '' ?>! I'm Passion's <strong>AI chatbot</strong>, not a person. I can help with <?= e(assistant_can_help($__me)) ?>.</p>
                <p class="ai-human"><?= $__me && has_role('CUSTOMER', $__me)
                    ? 'To talk to a real person, open <strong>My orders</strong>, then tap the chat button on your order (<strong>Chat with Passion Staff</strong>).'
                    : ($__me ? '' : 'To talk to a real person about an order, sign in and use <strong>Chat with Passion Staff</strong> on the order.') ?></p></div>
        </div>
        <div class="ai-chips" data-ai-chips>
            <?php foreach ($__chips as $c): ?><button type="button" class="ai-chip"><?= e($c) ?></button><?php endforeach; ?>
        </div>
        <form class="ai-form" data-ai-form>
            <label class="sr-only" for="ai-input">Your question</label>
            <textarea id="ai-input" class="ai-input" rows="1" maxlength="600" placeholder="Ask a question…" required></textarea>
            <button type="submit" class="ai-send" aria-label="Send" title="Send"><?= icon('send') ?></button>
        </form>
        <p class="ai-foot">This is an AI, not a staff member. Answers come from live café data but can still be wrong, and it can only look things up, not change them.</p>
    </section>
</div>
<script src="<?= e(asset('scripts/assistant.js')) ?>" defer></script>
