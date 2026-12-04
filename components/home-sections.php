<?php
/**
 * Renderers for the home page sections. Each section type has several designs (templates) listed in
 * includes/site_templates.php; render_section() picks the branch for the saved template.
 */

const SECTION_ANCHORS = ['CAROUSEL' => 'top', 'FEATURED' => 'featured', 'MENU' => 'menu', 'ABOUT' => 'about',
    'EVENTS' => 'events', 'VISIT' => 'visit', 'REVIEWS' => 'reviews', 'GALLERY' => 'gallery', 'STEPS' => 'how-to-order', 'CALENDAR' => 'calendar'];

/**
 * The header's section links, in the order the home page shows them (Manage Home Page): the same on every public
 * page. On the home page they jump within the page (#menu); elsewhere they lead back to it (index.php#menu).
 * @return array<int, array{0: string, 1: string}>
 */
function public_nav_links(bool $onHome = false): array
{
    $labels = ['STEPS' => 'How to order', 'FEATURED' => 'Featured', 'MENU' => 'Menu', 'ABOUT' => 'About', 'EVENTS' => 'Events', 'VISIT' => 'Visit', 'CALENDAR' => 'Calendar'];
    $links = [];
    foreach (site_sections() as $s) {
        if ((int) $s['is_visible'] && isset($labels[$s['section_type']])) {
            $anchor = '#' . SECTION_ANCHORS[$s['section_type']];
            $links[] = [$labels[$s['section_type']], $onHome ? $anchor : url('index.php' . $anchor)];
        }
    }
    return $links;
}

/** Link for ordering a product: sign in first for guests. */
function order_link(?int $productId = null): string
{
    $target = url('pages/customer/order.php') . ($productId ? '#p' . $productId : '');
    $u = current_user();
    if ($u && has_role('CUSTOMER', $u)) {
        return $target;
    }
    return url('auth/login.php?next=' . urlencode($target));
}

/** Make admin-entered links work: #anchors stay, app paths get the base URL, full URLs pass through. */
function site_link(string $link): string
{
    if ($link === '' || str_starts_with($link, '#') || preg_match('#^(https?:|mailto:|tel:)#i', $link)) {
        return $link;
    }
    if (str_starts_with($link, 'pages/customer/order.php')) {
        $hash = strstr($link, '#') ?: '';
        return order_link() . ($hash && !str_contains(order_link(), 'login.php') ? $hash : '');
    }
    return url($link);
}

/** Opens links to other websites in a new tab (keeps visitors on the café's page). */
function ext_attrs(string $link): string
{
    $host = parse_url($link, PHP_URL_HOST);
    return $host && strcasecmp($host, $_SERVER['HTTP_HOST'] ?? '') !== 0 ? ' target="_blank" rel="noopener"' : '';
}

function youtube_id(?string $url): ?string
{
    if ($url && preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?v=|embed/|shorts/))([A-Za-z0-9_-]{11})~', $url, $m)) {
        return $m[1];
    }
    return null;
}

function render_section(array $s): string
{
    ob_start();
    $fn = 'section_' . strtolower($s['section_type']);
    if (function_exists($fn)) {
        $fn($s, $s['template_code'], $s['settings']);
    }
    return (string) ob_get_clean();
}

function section_head(array $s, string $extra = ''): void
{
    if (!$s['heading'] && !$s['subheading']) {
        return;
    }
    echo '<div class="hs-head">';
    if ($s['heading']) {
        echo '<h2>' . e($s['heading']) . '</h2>';
    }
    if ($s['subheading']) {
        echo '<p>' . e($s['subheading']) . '</p>';
    }
    echo $extra . '</div>';
}

// ───────────── carousel ─────────────
function section_carousel(array $s, string $tpl, array $set): void
{
    $slides = carousel_slides(false, true);
    if (!$slides) {
        return;
    }
    ?>
    <section class="hs hs-carousel tpl-<?= e($tpl) ?>" id="top" data-carousel data-autoplay="<?= !empty($set['autoplay']) || !isset($set['autoplay']) ? '1' : '0' ?>">
        <div class="car-frame">
            <?php foreach ($slides as $i => $sl):
                $btns = $sl['buttons'];
                $pos = strtolower($sl['text_position']);
                $anim = strtolower(str_replace('_', '-', $sl['animation'])); ?>
            <article class="slide slide-<?= strtolower($sl['slide_type']) ?> anim-<?= e($anim) ?> pos-<?= e($pos) ?> ov-<?= strtolower($sl['overlay']) ?><?= $i === 0 ? ' is-active' : '' ?>"
                     data-duration="<?= (int) $sl['duration_seconds'] ?>" aria-roledescription="slide" aria-label="<?= $i + 1 ?> of <?= count($slides) ?>">
                <div class="slide-media">
                    <?php if ($sl['slide_type'] === 'VIDEO'):
                        $yt = youtube_id($sl['video_url']);
                        if ($yt): ?>
                        <iframe src="https://www.youtube-nocookie.com/embed/<?= e($yt) ?>?autoplay=1&mute=1&loop=1&playlist=<?= e($yt) ?>&controls=0&playsinline=1&modestbranding=1" title="<?= e($sl['heading'] ?? 'Video') ?>" allow="autoplay; encrypted-media" loading="lazy"></iframe>
                        <?php else: ?>
                        <video src="<?= e($sl['media_path'] ? url($sl['media_path']) : $sl['video_url']) ?>" muted loop playsinline autoplay preload="metadata" poster="<?= e(url('assets/images/passion-facility.jpg')) ?>"></video>
                        <?php endif; ?>
                    <?php elseif ($sl['slide_type'] === 'PRODUCT' && $sl['product']): ?>
                        <div class="slide-product"><img src="<?= e(url(product_image($sl['product']))) ?>" alt="<?= e($sl['product']['product_name']) ?>"></div>
                    <?php else: ?>
                        <img src="<?= e(url($sl['media_path'])) ?>" alt="" <?= $i ? 'loading="lazy"' : '' ?>>
                    <?php endif; ?>
                </div>
                <div class="slide-text">
                    <?php if ($sl['slide_type'] === 'PRODUCT' && $sl['product']):
                        $a = $sl['product']['availability']; ?>
                        <p class="slide-kicker"><?= e($sl['product']['category_name']) ?> · <?= money_short($sl['product']['base_price']) ?><?= $a['code'] !== 'AVAILABLE' ? ' · ' . e($a['label']) : '' ?></p>
                    <?php endif; ?>
                    <?php if ($sl['heading']): ?><h2><?= e($sl['heading']) ?></h2><?php endif; ?>
                    <?php if ($sl['body']): ?><p class="slide-body"><?= e($sl['body']) ?></p><?php endif; ?>
                    <?php if ($btns): ?>
                    <div class="slide-btns">
                        <?php foreach ($btns as $b): ?>
                        <a class="btn btn-lg slide-btn-<?= strtolower($b['button_style']) ?>" href="<?= e(site_link($b['link_url'])) ?>"<?= ext_attrs((string) $b['link_url']) ?>><?= e($b['label']) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
            <?php if (count($slides) > 1): ?>
            <div class="car-controls">
                <button type="button" class="car-arrow" data-car-prev aria-label="Previous slide"><?= icon('chevron-left') ?></button>
                <div class="car-dots" role="tablist">
                    <?php foreach ($slides as $i => $sl): ?>
                    <button type="button" class="car-dot<?= $i === 0 ? ' is-active' : '' ?>" data-car-go="<?= $i ?>" aria-label="Show slide <?= $i + 1 ?>"><span></span></button>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="car-arrow" data-car-next aria-label="Next slide"><?= icon('chevron-right') ?></button>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

// ───────────── featured ─────────────
function section_featured(array $s, string $tpl, array $set): void
{
    $types = section_types();
    $count = $types['FEATURED']['templates'][$tpl]['count'] ?? 4;
    $items = array_slice(featured_products(), 0, $count);
    if (!$items) {
        return;
    }
    ?>
    <section class="hs hs-featured tpl-<?= e($tpl) ?>" id="featured">
        <div class="hs-inner">
            <?php section_head($s); ?>
            <?php if ($tpl === 'spotlight'):
                $big = array_shift($items); ?>
            <div class="spot">
                <a class="spot-big" href="<?= e(order_link((int) $big['product_id'])) ?>">
                    <span class="spot-photo"><img src="<?= e(url(product_image($big, true))) ?>" alt=""></span>
                    <span class="spot-text">
                        <?php if (!empty($big['feature']['tagline'])): ?><span class="spot-tag"><?= e($big['feature']['tagline']) ?></span><?php endif; ?>
                        <strong><?= e($big['product_name']) ?></strong>
                        <span><?= e($big['description']) ?></span>
                        <span class="spot-price"><?= money_short($big['base_price']) ?> <?= avail_chip($big['availability']) ?></span>
                    </span>
                </a>
                <div class="spot-list">
                    <?php foreach ($items as $p): ?>
                    <a class="spot-item" href="<?= e(order_link((int) $p['product_id'])) ?>">
                        <span class="cart-thumb"><img src="<?= e(url(product_image($p, true))) ?>" alt=""></span>
                        <span><strong><?= e($p['product_name']) ?></strong><small><?= e($p['feature']['tagline'] ?? $p['category_name']) ?> · <?= money_short($p['base_price']) ?></small></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php else: ?>
            <div class="feat-grid feat-<?= e($tpl) ?>">
                <?php foreach ($items as $p): ?>
                    <?= product_card($p, 'public', ['feature' => true, 'featured_photo' => true, 'tagline' => $p['feature']['tagline'] ?? null, 'order_url' => order_link((int) $p['product_id'])]) ?>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

// ───────────── full menu (live availability) ─────────────
function section_menu(array $s, string $tpl, array $set): void
{
    $cats = categories();
    $byCat = [];
    foreach (catalog() as $p) {
        $byCat[(int) $p['category_id']][] = $p;
    }
    $cats = array_values(array_filter($cats, fn ($c) => !empty($byCat[(int) $c['category_id']])));
    $legend = '<div class="avail-legend"><span><i style="background:var(--ok)"></i>Available</span><span><i style="background:var(--ice)"></i>Takes longer (baked from frozen)</span><span><i style="background:#c9bfc3"></i>Unavailable</span></div>';
    ?>
    <section class="hs hs-menu tpl-<?= e($tpl) ?>" id="menu" data-tab-scope>
        <div class="hs-inner">
            <?php section_head($s, $legend); ?>
            <?php if ($tpl === 'tabs'): ?>
            <div class="menu-tabs" role="tablist" data-tabs>
                <?php foreach ($cats as $c): ?>
                <button type="button" class="chip" data-tab="cat<?= (int) $c['category_id'] ?>" role="tab"><?= e($c['category_name']) ?></button>
                <?php endforeach; ?>
            </div>
            <?php foreach ($cats as $c): ?>
            <div class="pgrid" data-panel="cat<?= (int) $c['category_id'] ?>" role="tabpanel">
                <?php foreach ($byCat[(int) $c['category_id']] as $p): ?>
                    <?= product_card($p, 'public', ['order_url' => order_link((int) $p['product_id'])]) ?>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
            <?php elseif ($tpl === 'board'): ?>
            <div class="board-menu">
                <?php foreach ($cats as $c): ?>
                <div class="board-cat">
                    <h3><?= e($c['category_name']) ?></h3>
                    <ul>
                        <?php foreach ($byCat[(int) $c['category_id']] as $p): $a = $p['availability']; ?>
                        <li class="bm-<?= strtolower($a['code']) ?>">
                            <span class="bm-name"><?= e($p['product_name']) ?><?php if ($a['code'] === 'UNAVAILABLE'): ?> <em>(Unavailable)</em><?php elseif ($a['code'] === 'TAKES_LONGER'): ?> <em class="slow">takes longer</em><?php endif; ?></span>
                            <span class="bm-dots"></span>
                            <span class="bm-price"><?= money_short($p['base_price']) ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
                <?php foreach ($cats as $c): ?>
                <div class="menu-cat">
                    <h3><?= e($c['category_name']) ?> <small><?= e($c['description']) ?></small></h3>
                    <div class="pgrid">
                        <?php foreach ($byCat[(int) $c['category_id']] as $p): ?>
                            <?= product_card($p, 'public', ['order_url' => order_link((int) $p['product_id'])]) ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

// ───────────── about ─────────────
function section_about(array $s, string $tpl, array $set): void
{
    $paras = array_filter(array_map('trim', explode("\n", (string) $s['body'])));
    $stats = $set['stats'] ?? [];
    ?>
    <section class="hs hs-about tpl-<?= e($tpl) ?>" id="about">
        <div class="hs-inner about-<?= e($tpl) ?>">
            <?php if ($tpl === 'split-image' && $s['image_path']): ?>
                <div class="about-photo"><img src="<?= e(url($s['image_path'])) ?>" alt="" loading="lazy"></div>
            <?php endif; ?>
            <div class="about-text">
                <?php if ($s['subheading']): ?><p class="about-kicker"><?= e($s['subheading']) ?></p><?php endif; ?>
                <?php if ($s['heading']): ?><h2><?= e($s['heading']) ?></h2><?php endif; ?>
                <?php foreach ($paras as $p): ?><p><?= e($p) ?></p><?php endforeach; ?>
            </div>
            <?php if ($tpl === 'stats-band' && $stats): ?>
                <div class="about-stats">
                    <?php foreach ($stats as $st): ?>
                    <div><strong><?= e($st[0] ?? '') ?></strong><span><?= e($st[1] ?? '') ?></span></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($tpl === 'centered' && $s['image_path']): ?>
                <div class="about-photo"><img src="<?= e(url($s['image_path'])) ?>" alt="" loading="lazy"></div>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

// ───────────── how to order ─────────────
function section_steps(array $s, string $tpl, array $set): void
{
    $steps = array_values(array_filter($set['steps'] ?? [], fn ($st) => trim((string) ($st['title'] ?? '')) !== ''));
    if (!$steps) {
        return;
    }
    $label = trim((string) ($set['button_label'] ?? ''));
    $button = $label !== '' ? '<a class="btn btn-primary btn-lg" href="' . e(order_link()) . '">' . e($label) . icon('arrow-right') . '</a>' : '';
    ?>
    <section class="hs hs-steps tpl-<?= e($tpl) ?>" id="how-to-order">
        <div class="hs-inner">
            <?php if ($tpl === 'list'): ?>
            <div class="steps-split">
                <div class="steps-intro">
                    <?php if ($s['heading']): ?><h2><?= e($s['heading']) ?></h2><?php endif; ?>
                    <?php if ($s['subheading']): ?><p><?= e($s['subheading']) ?></p><?php endif; ?>
                    <?= $button ?>
                </div>
                <ol class="steps steps-list">
                    <?php foreach ($steps as $i => $st): ?>
                    <li><span class="step-num" aria-hidden="true"><?= $i + 1 ?></span><span class="step-icon"><?= icon($st['icon'] ?? 'check') ?></span>
                        <div><h3><?= e($st['title']) ?></h3><?php if (!empty($st['text'])): ?><p><?= e($st['text']) ?></p><?php endif; ?></div></li>
                    <?php endforeach; ?>
                </ol>
            </div>
            <?php else: ?>
            <?php section_head($s); ?>
            <ol class="steps steps-<?= e($tpl) ?>" style="--n:<?= count($steps) ?>">
                <?php foreach ($steps as $i => $st): ?>
                <li>
                    <div class="step-top"><span class="step-icon"><?= icon($st['icon'] ?? 'check') ?></span><span class="step-num"><span class="sr-only">Step </span><?= $i + 1 ?></span></div>
                    <h3><?= e($st['title']) ?></h3>
                    <?php if (!empty($st['text'])): ?><p><?= e($st['text']) ?></p><?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ol>
            <?php if ($button): ?><div class="steps-cta"><?= $button ?></div><?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

// ───────────── events ─────────────
function section_events(array $s, string $tpl, array $set): void
{
    $events = site_events(true);
    // optional: also list the most recent past events (news), newest first, after the upcoming ones
    if (!empty($set['show_past'])) {
        $past = array_filter(site_events(false), fn ($e) => (int) $e['is_visible'] && ($e['ends_at'] ?? $e['starts_at']) < now());
        $past = array_slice(array_reverse(array_values($past)), 0, max(1, min(12, (int) ($set['past_count'] ?? 6))));
        $events = array_merge($events, array_map(fn ($e) => $e + ['is_past' => true], $past));
    }
    ?>
    <section class="hs hs-events tpl-<?= e($tpl) ?>" id="events">
        <div class="hs-inner">
            <?php section_head($s); ?>
            <?php if (!$events): ?>
                <p class="muted">No events coming up. Check back soon.</p>
            <?php elseif ($tpl === 'timeline'): ?>
                <ol class="ev-timeline">
                    <?php foreach ($events as $ev): ?>
                    <li class="<?= !empty($ev['is_past']) ? 'is-past' : '' ?>">
                        <span class="ev-date"><strong><?= e(fmt_date($ev['starts_at'], 'j')) ?></strong><?= e(fmt_date($ev['starts_at'], 'M')) ?></span>
                        <div><h3><?= e($ev['title']) ?></h3><p class="ev-when"><?= e(event_when($ev)) ?><?= $ev['venue'] ? ' · ' . e($ev['venue']) : '' ?></p><p><?= e($ev['description']) ?></p>
                        <?php if ($ev['button_label']): ?><a class="link-btn" href="<?= e(site_link($ev['button_link'])) ?>"<?= ext_attrs((string) $ev['button_link']) ?>><?= e($ev['button_label']) ?> →</a><?php endif; ?></div>
                    </li>
                    <?php endforeach; ?>
                </ol>
            <?php else:
                $list = $events;
                if ($tpl === 'banner') {
                    $first = array_shift($list); ?>
                <div class="ev-banner">
                    <?php if ($first['image_path']): ?><img src="<?= e(url($first['image_path'])) ?>" alt="" loading="lazy"><?php endif; ?>
                    <div><p class="ev-when"><?= e(event_when($first)) ?></p><h3><?= e($first['title']) ?></h3><p><?= e($first['description']) ?></p>
                        <?php if ($first['button_label']): ?><a class="btn btn-primary" href="<?= e(site_link($first['button_link'])) ?>"<?= ext_attrs((string) $first['button_link']) ?>><?= e($first['button_label']) ?></a><?php endif; ?></div>
                </div>
                <?php } ?>
                <div class="ev-cards">
                    <?php foreach ($list as $ev): ?>
                    <article class="ev-card<?= !empty($ev['is_past']) ? ' is-past' : '' ?>">
                        <?php if ($ev['image_path']): ?><div class="ev-photo"><img src="<?= e(url($ev['image_path'])) ?>" alt="" loading="lazy"><span class="ev-badge"><strong><?= e(fmt_date($ev['starts_at'], 'j')) ?></strong><?= e(fmt_date($ev['starts_at'], 'M')) ?></span></div><?php endif; ?>
                        <div class="ev-body">
                            <?php if (!empty($ev['is_past'])): ?><span class="ev-past">Past event</span><?php endif; ?>
                            <h3><?= e($ev['title']) ?></h3>
                            <p class="ev-when"><?= e(event_when($ev)) ?><?= $ev['venue'] ? ' · ' . e($ev['venue']) : '' ?></p>
                            <p><?= e($ev['description']) ?></p>
                            <?php if ($ev['button_label']): ?><a class="btn btn-sm btn-primary" href="<?= e(site_link($ev['button_link'])) ?>"<?= ext_attrs((string) $ev['button_link']) ?>><?= e($ev['button_label']) ?></a><?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

function event_when(array $ev): string
{
    $s = strtotime($ev['starts_at']);
    $e = $ev['ends_at'] ? strtotime($ev['ends_at']) : null;
    if (!$e && date('H:i', $s) === '00:00') {
        return date('D, M j, Y', $s);   // a date without a time (for example news of a past event)
    }
    if (!$e) {
        return date('D, M j · g:i A', $s);
    }
    if (date('Y-m-d', $s) === date('Y-m-d', $e)) {
        return date('D, M j · g:i A', $s) . ' – ' . date('g:i A', $e);
    }
    return date('M j', $s) . ' – ' . date('M j', $e);
}

// ───────────── visit ─────────────
function section_visit(array $s, string $tpl, array $set): void
{
    $h = cafe_hours();
    ?>
    <section class="hs hs-visit tpl-<?= e($tpl) ?>" id="visit">
        <div class="hs-inner">
            <?php if ($tpl === 'compact'): ?>
                <div class="visit-strip">
                    <strong><?= e($s['heading'] ?: 'Visit Passion') ?></strong>
                    <span><?= icon('clock') ?><?= e($h['text']) ?></span>
                    <span><?= icon('pin') ?><?= e(setting('cafe_address')) ?></span>
                    <span><?= icon('phone') ?><?= e(setting('cafe_phone')) ?></span>
                </div>
            <?php else: ?>
            <div class="visit-grid">
                <div class="visit-text">
                    <?php section_head($s); ?>
                    <p class="open-now <?= $h['is_open'] ? 'is-open' : '' ?>"><?= $h['is_open'] ? 'Open now' : 'Closed now' ?> · <?= e($h['text']) ?></p>
                    <dl class="kv visit-kv">
                        <dt>Address</dt><dd><?= e(setting('cafe_address')) ?></dd>
                        <dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/\s+/', '', (string) setting('cafe_phone'))) ?>"><?= e(setting('cafe_phone')) ?></a></dd>
                        <dt>E-mail</dt><dd><a href="mailto:<?= e(setting('cafe_email')) ?>"><?= e(setting('cafe_email')) ?></a></dd>
                        <dt>Delivery</dt><dd>Free to any room inside La Rose Noire. <?= money_short(setting('delivery_fee_outside', 49)) ?> anywhere else in Pampanga (orders from <?= money_short(setting('delivery_min_outside', 250)) ?>).</dd>
                    </dl>
                    <a class="btn btn-primary" href="<?= e(order_link()) ?>">Order online</a>
                </div>
                <div class="visit-map">
                    <?php $bld = setting('cafe_building', 'LRN1');
                    $cafeRoom = null;
                    foreach (lrn_map() as $b) {
                        foreach ($b['code'] === $bld ? $b['rooms'] : [] as $r) {
                            if (stripos($r['name'], 'passion') !== false) {
                                $cafeRoom = $r['id'];
                            }
                        }
                    }
                    $bName = current(array_filter(lrn_map(), fn ($b) => $b['code'] === $bld))['name'] ?? 'La Rose Noire'; ?>
                    <?= lrn_map_svg(lrn_map(), ['highlight' => $bld, 'static' => true, 'pin' => ['building' => $bld, 'label' => 'Passion',
                        // the café is in the upper-left wing of LRN 1 (settings cafe_pin_x / cafe_pin_y: % of the building's box)
                        'x' => (float) setting('cafe_pin_x', 9), 'y' => (float) setting('cafe_pin_y', 42)]]) ?>
                    <p class="small muted">Passion is in <?= e($bName) ?> inside the La Rose Noire compound. Runners deliver to every room in both buildings.</p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

// ───────────── calendar ─────────────
/**
 * Open days, closed days and half days from Settings → Opening hours (cafe_day()). Month: this month and the
 * next two, switched with arrows (scripts/home.js). List: only the coming days that differ from the usual.
 */
function section_calendar(array $s, string $tpl, array $set): void
{
    $h = cafe_hours();
    $today = today();
    ?>
    <section class="hs hs-calendar tpl-<?= e($tpl) ?>" id="calendar">
        <div class="hs-inner">
            <?php section_head($s); ?>
            <p class="cal-usual"><?= icon('clock') ?><span>Usually open <?= e(lcfirst($h['text'])) ?></span></p>
            <?php if ($tpl === 'list'):
                $list = [];
                for ($i = 0; $i < 60 && count($list) < 8; $i++) {
                    $d = date('Y-m-d', strtotime("$today +$i days"));
                    $day = cafe_day($d);
                    if ($day['special']) {
                        $list[] = [$d, $day];
                    }
                } ?>
                <?php if (!$list): ?>
                    <p class="cal-none">No changes coming up: we're open our usual days and hours.</p>
                <?php else: ?>
                <ul class="cal-list">
                    <?php foreach ($list as [$d, $day]): $why = $day['note'] ?: $day['reason_label']; ?>
                    <li class="cal-li is-<?= e(strtolower($day['open'] ? ($day['type'] === 'HALF_DAY' ? 'half' : 'open') : 'closed')) ?>">
                        <span class="cal-date"><b><?= e(date('j', strtotime($d))) ?></b><small><?= e(date('M', strtotime($d))) ?></small></span>
                        <span class="cal-what"><strong><?= e(date('l', strtotime($d))) ?> · <?= e(cal_day_label($day)) ?></strong><?php if ($why): ?><small><?= e($why) ?></small><?php endif; ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            <?php else: ?>
            <div class="cal" data-cal>
                <?php for ($m = 0; $m < 3; $m++):
                    $first = date('Y-m-01', strtotime(date('Y-m-01', strtotime($today)) . " +$m month"));
                    $lead = (int) date('N', strtotime($first)) - 1;
                    $days = (int) date('t', strtotime($first)); ?>
                <div class="cal-month" data-cal-month="<?= $m ?>"<?= $m ? ' hidden' : '' ?>>
                    <div class="cal-head">
                        <button type="button" class="icon-btn" data-cal-go="<?= $m - 1 ?>" aria-label="Previous month"<?= $m === 0 ? ' disabled' : '' ?>><?= icon('chevron-left') ?></button>
                        <h3><?= e(date('F Y', strtotime($first))) ?></h3>
                        <button type="button" class="icon-btn" data-cal-go="<?= $m + 1 ?>" aria-label="Next month"<?= $m === 2 ? ' disabled' : '' ?>><?= icon('chevron-right') ?></button>
                    </div>
                    <div class="cal-grid" role="grid" aria-label="<?= e(date('F Y', strtotime($first))) ?>">
                        <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $wd): ?><span class="cal-wd" aria-hidden="true"><?= $wd ?></span><?php endforeach; ?>
                        <?php for ($i = 0; $i < $lead; $i++): ?><span class="cal-pad"></span><?php endfor; ?>
                        <?php for ($n = 1; $n <= $days; $n++):
                            $d = date('Y-m-', strtotime($first)) . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
                            $day = cafe_day($d);
                            $state = !$day['open'] ? 'closed' : ($day['type'] === 'HALF_DAY' ? 'half' : ($day['special'] ? 'extra' : 'open'));
                            $why = $day['note'] ?: $day['reason_label'];
                            $label = cal_day_label($day); ?>
                        <span class="cal-day is-<?= $state ?><?= $d === $today ? ' is-today' : '' ?><?= $d < $today ? ' is-past' : '' ?>" role="gridcell"
                              title="<?= e(date('l, F j', strtotime($d)) . ': ' . $label . ($why ? ' (' . $why . ')' : '')) ?>">
                            <b><?= $n ?></b>
                            <?php if ($day['special']): ?><small><?= e($day['open'] ? $label : 'Closed') ?></small><?php if ($why): ?><em><?= e($why) ?></em><?php endif; ?><?php endif; ?>
                        </span>
                        <?php endfor; ?>
                    </div>
                </div>
                <?php endfor; ?>
                <div class="cal-legend">
                    <span><i class="is-open"></i>Open</span><span><i class="is-half"></i>Half day</span><span><i class="is-extra"></i>Open on a day off</span><span><i class="is-closed"></i>Closed</span>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

/** "Open 7:00 AM – 12:00 PM" / "Closed" / "Day off" for a cafe_day(). */
function cal_day_label(array $day): string
{
    if (!$day['open']) {
        return $day['special'] ? 'Closed' : 'Closed (day off)';
    }
    return ($day['type'] === 'HALF_DAY' ? 'Half day, ' : '') . date('g:i A', strtotime($day['from'])) . ' – ' . date('g:i A', strtotime($day['to']));
}

/** "Open now · until 10:00 PM" or "Closed · opens tomorrow at 7:00 AM", for the top of the public pages. */
function open_status_pill(): string
{
    $h = cafe_hours();
    if ($h['is_open']) {
        $text = 'Open now · until ' . date('g:i A', strtotime($h['today_close'])) . ($h['today']['type'] === 'HALF_DAY' ? ' (half day)' : '');
    } else {
        $text = 'Closed' . ($h['next_open_text'] ? ' · opens ' . $h['next_open_text'] : '');
    }
    return '<a class="open-pill' . ($h['is_open'] ? ' is-open' : '') . '" href="' . e(url('index.php#' . (site_section_visible('CALENDAR') ? 'calendar' : 'visit'))) . '"'
        . ' title="' . e('Usually ' . $h['text'] . ($h['today_note'] ? '. Today: ' . $h['today_note'] : '')) . '"><i aria-hidden="true"></i>' . e($text) . '</a>';
}

function site_section_visible(string $type): bool
{
    foreach (site_sections() as $s) {
        if ($s['section_type'] === $type && (int) $s['is_visible']) {
            return true;
        }
    }
    return false;
}

// ───────────── reviews ─────────────
function section_reviews(array $s, string $tpl, array $set): void
{
    $types = section_types();
    $count = $types['REVIEWS']['templates'][$tpl]['count'] ?? 3;
    $reviews = home_reviews((int) ($set['min_rating'] ?? 4), $count);
    if (!$reviews) {
        return;
    }
    ?>
    <section class="hs hs-reviews tpl-<?= e($tpl) ?>" id="reviews">
        <div class="hs-inner">
            <?php section_head($s); ?>
            <div class="rev-grid rev-<?= e($tpl) ?>">
                <?php foreach ($reviews as $r): ?>
                <figure class="rev">
                    <?= stars_html((int) $r['rating']) ?>
                    <blockquote>“<?= e($r['comment']) ?>”</blockquote>
                    <figcaption><strong><?= e($r['name']) ?></strong> · <?= e($r['items']) ?></figcaption>
                </figure>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
}

// ───────────── gallery ─────────────
function section_gallery(array $s, string $tpl, array $set): void
{
    $photos = gallery_photos();
    if (!$photos) {
        return;
    }
    ?>
    <section class="hs hs-gallery tpl-<?= e($tpl) ?>" id="gallery">
        <div class="hs-inner">
            <?php section_head($s); ?>
            <div class="gal gal-<?= e($tpl) ?>">
                <?php foreach ($photos as $ph): ?>
                <figure><img src="<?= e(url($ph['image_path'])) ?>" alt="<?= e($ph['caption'] ?? '') ?>" loading="lazy"><?php if ($ph['caption']): ?><figcaption><?= e($ph['caption']) ?></figcaption><?php endif; ?></figure>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
}

