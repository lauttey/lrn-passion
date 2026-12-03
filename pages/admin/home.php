<?php
/**
 * Admin: Home page builder. Sections on the left (one of each type, in page order), a live preview on the right
 * at desktop, tablet or phone width. Each section has ready-made designs; carousel slides, featured products,
 * events and gallery photos are managed inside their section. The menu section only changes its design,
 * because the menu itself comes from the Menu page and Inventory.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_page('admin.home');

$types = section_types();
$all = site_sections(true);
$live = array_values(array_filter($all, fn ($s) => !is_removed($s)));
$removed = array_values(array_filter($all, fn ($s) => is_removed($s)));
$present = array_map(fn ($s) => $s['section_type'], $live);
$slides = carousel_slides();
$featured = featured_products();
$events = site_events(false);
$photos = gallery_photos();
$catalog = catalog();

$thumbs = [];
foreach ($types as $t => $def) {
    foreach (array_keys($def['templates']) as $code) {
        $thumbs[$t][$code] = template_thumb($t, $code);
    }
}

/** The design picker for a section. */
function template_picker(array $s, array $def): string
{
    $h = '<div class="tpl-grid">';
    foreach ($def['templates'] as $code => $t) {
        $h .= '<label class="tpl"><input type="radio" name="template_code" value="' . e($code) . '"' . ($code === $s['template_code'] ? ' checked' : '') . '>'
            . '<span class="tpl-card">' . template_thumb($s['section_type'], $code) . '<strong>' . e($t['label']) . '</strong><small>' . e($t['description']) . '</small></span></label>';
    }
    return $h . '</div>';
}

/** A photo field: preview, upload, or pick from the photos already on the site. */
function media_field(string $name, ?string $path, string $kind = 'image', string $label = 'Photo'): string
{
    return '<div class="field media-field" data-media data-kind="' . e($kind) . '"><span class="label">' . e($label) . '</span><div class="media-pick">'
        . '<span class="mini-thumb">' . ($path ? ($kind === 'video' ? '<video src="' . e(url($path)) . '" muted></video>' : '<img src="' . e(url($path)) . '" alt="">') : icon($kind === 'video' ? 'video' : 'image')) . '</span>'
        . '<div class="stack-sm"><input type="hidden" name="' . e($name) . '" value="' . e((string) $path) . '">'
        . '<div class="row-wrap"><label class="btn btn-sm">' . icon('upload') . 'Upload<input type="file" accept="' . ($kind === 'video' ? 'video/mp4,video/webm' : 'image/jpeg,image/png,image/webp,image/gif') . '" data-media-file hidden></label>'
        . '<button type="button" class="btn btn-sm btn-ghost" data-media-lib>' . icon('image') . 'Choose</button>'
        . ($path ? '<button type="button" class="btn btn-sm btn-ghost" data-media-clear>Remove</button>' : '') . '</div>'
        . '<small class="faint" data-media-name>' . e($path ? basename($path) : ($kind === 'video' ? 'MP4 or WebM, up to 40 MB' : 'JPG, PNG or WebP, up to 8 MB')) . '</small></div></div>'
        . '<div class="media-grid" data-media-grid hidden></div></div>';
}

/** One row of the How to order steps editor (also cloned by scripts/pages/home-builder.js for new steps). */
function step_row(array $st = []): string
{
    // the icon is picked by clicking the icon itself (no list of names)
    $cur = $st['icon'] ?? 'check';
    $opts = '';
    foreach (step_icons() as $k => $label) {
        $opts .= '<button type="button" class="icon-choice' . ($cur === $k ? ' is-on' : '') . '" data-icon-choice="' . e($k) . '" role="radio" aria-checked="' . ($cur === $k ? 'true' : 'false') . '"'
            . ' title="' . e($label) . '" aria-label="' . e($label) . '">' . icon($k) . '</button>';
    }
    return '<li class="step-edit" data-step>'
        . '<span class="step-edit-icon" data-step-preview>' . icon($st['icon'] ?? 'check') . '</span>'
        . '<div class="step-edit-fields">'
        . '<div class="row-wrap"><span class="step-edit-num" data-step-num></span>'
        . '<input class="input grow" data-step-title maxlength="60" value="' . e($st['title'] ?? '') . '" placeholder="e.g. Pick from the menu" aria-label="Step title"></div>'
        . '<textarea class="textarea" data-step-text rows="2" maxlength="200" placeholder="One or two short sentences" aria-label="What happens in this step">' . e($st['text'] ?? '') . '</textarea>'
        . '<div class="step-edit-iconpick"><span class="small muted">Icon</span><input type="hidden" data-step-icon value="' . e($cur) . '">'
        . '<div class="icon-choices" role="radiogroup" aria-label="Icon for this step">' . $opts . '</div></div></div>'
        . '<div class="step-edit-tools"><button type="button" class="icon-btn" data-step-move="-1" title="Move up">' . icon('chevron-up') . '</button>'
        . '<button type="button" class="icon-btn" data-step-move="1" title="Move down">' . icon('chevron-down') . '</button>'
        . '<button type="button" class="icon-btn is-delete" data-step-remove title="Remove this step" aria-label="Remove this step">' . icon('trash') . '</button></div></li>';
}

$labels = ['IMAGE' => 'Photo', 'VIDEO' => 'Video', 'PRODUCT' => 'Product'];

$active = 'admin.home';
$page_title = 'Manage Home Page';
$page_subtitle = count($live) . ' sections · changes show on the live page right away';
$page_actions = '<a class="btn" href="' . e(url('index.php')) . '" target="_blank" rel="noopener">' . icon('external') . '<span class="btn-label">Open the home page</span></a>';
$page_js = ['scripts/pages/home-builder.js'];
$page_data = [
    'types' => array_map(fn ($d) => ['label' => $d['label'], 'icon' => $d['icon'], 'desc' => $d['description'],
        'templates' => array_map(fn ($t) => ['label' => $t['label'], 'desc' => $t['description']], $d['templates'])], $types),
    'thumbs' => $thumbs,
    'present' => $present,
    'removed' => array_map(fn ($s) => $s['section_type'], $removed),
    'slides' => array_map(fn ($s) => ['slide_id' => (int) $s['slide_id'], 'slide_type' => $s['slide_type'], 'heading' => $s['heading'], 'body' => $s['body'],
        'media_path' => $s['media_path'], 'video_url' => $s['video_url'], 'product_id' => $s['product_id'] ? (int) $s['product_id'] : null,
        'animation' => $s['animation'], 'text_position' => $s['text_position'], 'overlay' => $s['overlay'], 'duration_seconds' => (int) $s['duration_seconds'],
        'is_visible' => (int) $s['is_visible'], 'buttons' => array_map(fn ($b) => ['label' => $b['label'], 'link_url' => $b['link_url'], 'button_style' => $b['button_style']], $s['buttons'])], $slides),
    'featured' => array_map(fn ($p) => ['product_id' => (int) $p['product_id'], 'name' => $p['product_name'], 'tagline' => $p['feature']['tagline'],
        'custom' => $p['feature']['custom_image_path'], 'image' => url(product_image($p, true))], $featured),
    'products' => array_values(array_map(fn ($p) => ['id' => (int) $p['product_id'], 'name' => $p['product_name'], 'cat' => $p['category_name']], $catalog)),
    'events' => array_map(fn ($ev) => ['event_id' => (int) $ev['event_id'], 'title' => $ev['title'], 'description' => $ev['description'], 'image_path' => $ev['image_path'],
        'starts_at' => $ev['starts_at'], 'ends_at' => $ev['ends_at'], 'venue' => $ev['venue'], 'button_label' => $ev['button_label'], 'button_link' => $ev['button_link'],
        'is_visible' => (int) $ev['is_visible']], $events),
    'base' => url(''),
    'stepIcons' => array_map(fn ($k) => icon($k), array_combine(array_keys(step_icons()), array_keys(step_icons()))),
];
$page_class = 'page-builder';
require ROOT_PATH . '/components/app-start.php';
?>
<div class="builder">
    <div class="builder-side">
        <div class="spread builder-head">
            <div><h2>Sections</h2><p class="small muted">Top to bottom, as they appear. Drag a section by its handle, or use the arrows. Each type can be on the page once.</p></div>
            <button type="button" class="btn btn-primary btn-sm" data-add-section<?= count($present) === count($types) ? ' disabled title="Every section type is on the page"' : '' ?>><?= icon('plus') ?>Add a section</button>
        </div>
        <div class="sec-list">
        <?php foreach ($live as $i => $s):
            $def = $types[$s['section_type']];
            $set = $s['settings'];
            $tplLabel = $def['templates'][$s['template_code']]['label'] ?? $s['template_code']; ?>
            <article class="sec-item<?= (int) $s['is_visible'] ? '' : ' is-hidden' ?>" data-sec="<?= (int) $s['section_id'] ?>" data-type="<?= e($s['section_type']) ?>">
                <div class="sec-item-head">
                    <button type="button" class="drag-handle" data-drag title="Drag to move the section up or down" aria-label="Drag to move the <?= e(strtolower($def['label'])) ?> section (or use the arrows)"><?= icon('grip') ?></button>
                    <?= template_thumb($s['section_type'], $s['template_code']) ?>
                    <div class="grow"><h3><?= e($def['label']) ?></h3><p><?= e($tplLabel) ?><?= (int) $s['is_visible'] ? '' : ' · hidden' ?></p></div>
                    <div class="sec-item-tools">
                        <button type="button" class="icon-btn" data-sec-move="-1" title="Move up"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
                        <button type="button" class="icon-btn" data-sec-move="1" title="Move down"<?= $i === count($live) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
                        <button type="button" class="icon-btn" data-sec-visible="<?= (int) $s['is_visible'] ? 0 : 1 ?>" title="<?= (int) $s['is_visible'] ? 'Hide from the page' : 'Show on the page' ?>"><?= icon((int) $s['is_visible'] ? 'eye' : 'eye-off') ?></button>
                        <button type="button" class="icon-btn" data-sec-open aria-expanded="false" title="Edit"><?= icon('edit') ?></button>
                        <?= remove_buttons('site_sections', (int) $s['section_id'], 'the ' . $def['label'] . ' section', ['compact' => true, 'note' => 'Its content is kept with it.']) ?>
                    </div>
                </div>
                <div class="sec-item-body" hidden>
                    <form class="sec-form stack" data-sec-form novalidate>
                        <div class="field"><span class="label">Design</span><?= template_picker($s, $def) ?></div>
                        <?php if ($s['section_type'] !== 'CAROUSEL'): ?>
                        <div class="form-grid">
                            <div class="field span-2"><label>Heading</label><input class="input" name="heading" maxlength="120" value="<?= e((string) $s['heading']) ?>"></div>
                            <div class="field span-2"><label>Line under the heading</label><input class="input" name="subheading" maxlength="255" value="<?= e((string) $s['subheading']) ?>"></div>
                        </div>
                        <?php endif; ?>
                        <?php if ($s['section_type'] === 'ABOUT'): ?>
                            <div class="field"><label>Story</label><textarea class="textarea" name="body" rows="5" maxlength="2000"><?= e((string) $s['body']) ?></textarea><span class="help">Each line becomes a paragraph.</span></div>
                            <?= media_field('image_path', $s['image_path'], 'image', 'Photo (Photo beside text and Centered designs)') ?>
                            <div class="field"><span class="label">Numbers (Story with numbers design)</span>
                                <div class="stats-edit">
                                <?php for ($k = 0; $k < 3; $k++): $st = $set['stats'][$k] ?? ['', '']; ?>
                                    <input class="input" data-stat-value="<?= $k ?>" maxlength="12" value="<?= e((string) $st[0]) ?>" placeholder="9" aria-label="Number <?= $k + 1 ?>">
                                    <input class="input" data-stat-label="<?= $k ?>" maxlength="40" value="<?= e((string) $st[1]) ?>" placeholder="scholars this batch" aria-label="What number <?= $k + 1 ?> counts">
                                <?php endfor; ?>
                                </div>
                            </div>
                        <?php elseif ($s['section_type'] === 'STEPS'): ?>
                            <div class="field"><span class="label">Steps <span class="faint">(2 to 6, in order)</span></span>
                                <ol class="steps-edit" data-steps><?php foreach ($set['steps'] ?? [] as $st): ?><?= step_row($st) ?><?php endforeach; ?></ol>
                                <template data-step-template><?= step_row() ?></template>
                                <button type="button" class="btn btn-sm" data-step-add style="margin-top:8px"><?= icon('plus') ?>Add a step</button>
                            </div>
                            <div class="field"><label>Button text</label><input class="input" name="button_label" maxlength="40" value="<?= e((string) ($set['button_label'] ?? '')) ?>" placeholder="Start your order" style="max-width:320px">
                                <span class="help">The button opens the menu for ordering (guests sign in first). Leave it empty to show no button.</span></div>
                        <?php elseif ($s['section_type'] === 'EVENTS'): ?>
                            <label class="check"><input type="checkbox" name="show_past" data-single<?= !empty($set['show_past']) ? ' checked' : '' ?>><span>Also show recent past events (news), after the upcoming ones</span></label>
                            <div class="field"><label>How many past events</label><select class="select" name="past_count" style="max-width:160px">
                                <?php foreach ([3, 4, 6, 8, 12] as $n): ?><option value="<?= $n ?>"<?= (int) ($set['past_count'] ?? 6) === $n ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
                            </select></div>
                        <?php elseif ($s['section_type'] === 'VISIT'): ?>
                            <p class="notice"><?= icon('info') ?><span>Hours, address, phone and the map pin come from <a href="<?= e(page_url('admin.settings')) ?>">Settings</a>.</span></p>
                        <?php elseif ($s['section_type'] === 'MENU'): ?>
                            <p class="notice"><?= icon('info') ?><span>Only the design changes here. Products, prices and photos come from <a href="<?= e(page_url('admin.menu')) ?>">Manage Menu</a>, and availability from Inventory.</span></p>
                        <?php elseif ($s['section_type'] === 'REVIEWS'): ?>
                            <div class="field"><label>Show reviews rated</label><select class="select" name="min_rating" style="max-width:240px">
                                <?php foreach ([5 => '5 stars only', 4 => '4 stars and up', 3 => '3 stars and up'] as $n => $l): ?><option value="<?= $n ?>"<?= (int) ($set['min_rating'] ?? 4) === $n ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                            </select><span class="help">Only customers who allowed it when rating are shown, by first name.</span></div>
                        <?php elseif ($s['section_type'] === 'CAROUSEL'): ?>
                            <label class="check"><input type="checkbox" name="autoplay" data-single<?= !isset($set['autoplay']) || $set['autoplay'] ? ' checked' : '' ?>><span>Play the slides on their own (each slide sets its own time)</span></label>
                        <?php endif; ?>
                        <div class="sec-form-foot">
                            <?= remove_buttons('site_sections', (int) $s['section_id'], 'the ' . $def['label'] . ' section', ['note' => 'Its content is kept with it.']) ?>
                            <span class="grow"></span>
                            <button type="submit" class="btn btn-primary btn-sm">Save <?= e(strtolower($def['label'])) ?></button>
                        </div>
                    </form>

                    <?php if ($s['section_type'] === 'CAROUSEL'): ?>
                    <div class="sub-list">
                        <div class="spread"><h4>Slides <span class="faint">· <?= count($slides) ?></span></h4><button type="button" class="btn btn-sm" data-slide-new><?= icon('plus') ?>Add a slide</button></div>
                        <div class="mini-list">
                        <?php foreach ($slides as $k => $sl):
                            $thumb = $sl['slide_type'] === 'PRODUCT' && $sl['product'] ? url(product_image($sl['product'])) : ($sl['media_path'] ? url($sl['media_path']) : null); ?>
                            <div class="mini-item<?= (int) $sl['is_visible'] ? '' : ' is-archived' ?>">
                                <span class="mini-thumb<?= $sl['slide_type'] === 'PRODUCT' ? ' contain' : '' ?>"><?php if ($thumb && $sl['slide_type'] === 'VIDEO' && $sl['media_path']): ?><video src="<?= e($thumb) ?>" muted></video><?php elseif ($thumb): ?><img src="<?= e($thumb) ?>" alt=""><?php else: ?><?= icon('video') ?><?php endif; ?></span>
                                <div class="grow"><strong><?= e($sl['heading'] ?: ($sl['product']['product_name'] ?? 'Slide ' . ($k + 1))) ?></strong>
                                    <small><?= e($labels[$sl['slide_type']]) ?> · <?= e(ucwords(strtolower(str_replace('_', ' ', $sl['animation'])))) ?> · <?= (int) $sl['duration_seconds'] ?> s · <?= count($sl['buttons']) ?> button<?= count($sl['buttons']) === 1 ? '' : 's' ?><?= (int) $sl['is_visible'] ? '' : ' · hidden' ?></small></div>
                                <button type="button" class="icon-btn" data-slide-move="<?= (int) $sl['slide_id'] ?>" data-dir="-1" title="Move up"<?= $k === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
                                <button type="button" class="icon-btn" data-slide-move="<?= (int) $sl['slide_id'] ?>" data-dir="1" title="Move down"<?= $k === count($slides) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
                                <button type="button" class="icon-btn" data-slide-edit="<?= (int) $sl['slide_id'] ?>" title="Edit the slide"><?= icon('edit') ?></button>
                                <?= remove_buttons('carousel_slides', (int) $sl['slide_id'], $sl['heading'] ? 'the slide “' . $sl['heading'] . '”' : 'this slide', ['compact' => true]) ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$slides): ?><p class="muted small">No slides yet. The carousel stays hidden until it has one.</p><?php endif; ?>
                        </div>
                    </div>
                    <?php elseif ($s['section_type'] === 'FEATURED'):
                        $count = $def['templates'][$s['template_code']]['count'] ?? 4; ?>
                    <div class="sub-list">
                        <div class="spread"><h4>Featured products <span class="faint">· the first <?= $count ?> show with this design</span></h4></div>
                        <div class="mini-list">
                        <?php foreach ($featured as $k => $p): ?>
                            <div class="mini-item<?= $k >= $count ? ' is-archived' : '' ?>">
                                <span class="mini-thumb<?= $p['feature']['custom_image_path'] ? '' : ' contain' ?>"><img src="<?= e(url(product_image($p, true))) ?>" alt=""></span>
                                <div class="grow"><strong><?= e($p['product_name']) ?></strong><small><?= e($p['feature']['tagline'] ?: 'No tagline') ?><?= $p['feature']['custom_image_path'] ? ' · own photo' : '' ?><?= $k >= $count ? ' · not shown' : '' ?></small></div>
                                <button type="button" class="icon-btn" data-feat-move="<?= (int) $p['feature']['featured_id'] ?>" data-dir="-1" title="Move up"<?= $k === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
                                <button type="button" class="icon-btn" data-feat-move="<?= (int) $p['feature']['featured_id'] ?>" data-dir="1" title="Move down"<?= $k === count($featured) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
                                <button type="button" class="icon-btn" data-feat-edit="<?= (int) $p['product_id'] ?>" title="Tagline and photo"><?= icon('edit') ?></button>
                                <button type="button" class="icon-btn is-delete" data-feat-remove="<?= (int) $p['product_id'] ?>" data-name="<?= e($p['product_name']) ?>" title="Stop featuring" aria-label="Stop featuring <?= e($p['product_name']) ?>"><?= icon('trash') ?></button>
                            </div>
                        <?php endforeach; ?>
                        </div>
                        <div class="inline-form" style="margin-top:10px">
                            <select class="select" data-feat-pick aria-label="Product to feature" style="flex:1;min-width:0"><option value="">Feature another product…</option>
                                <?php foreach ($catalog as $p): if (!empty($p['featured'])) { continue; } ?><option value="<?= (int) $p['product_id'] ?>"><?= e($p['product_name']) ?> · <?= e($p['category_name']) ?></option><?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-sm" data-feat-add><?= icon('plus') ?>Feature</button>
                        </div>
                        <p class="small faint" style="margin-top:6px">Featured products also lead the customer Menu page.</p>
                    </div>
                    <?php elseif ($s['section_type'] === 'EVENTS'): ?>
                    <div class="sub-list">
                        <div class="spread"><h4>Events <span class="faint">· past events hide themselves</span></h4><button type="button" class="btn btn-sm" data-event-new><?= icon('plus') ?>Add an event</button></div>
                        <div class="mini-list">
                        <?php foreach ($events as $ev): $past = ($ev['ends_at'] ?? $ev['starts_at']) < now(); ?>
                            <div class="mini-item<?= $past || !(int) $ev['is_visible'] ? ' is-archived' : '' ?>">
                                <span class="mini-thumb"><?php if ($ev['image_path']): ?><img src="<?= e(url($ev['image_path'])) ?>" alt=""><?php else: ?><?= icon('calendar') ?><?php endif; ?></span>
                                <div class="grow"><strong><?= e($ev['title']) ?></strong><small><?= e(fmt_date($ev['starts_at'], 'D, M j · g:i A')) ?><?= $ev['venue'] ? ' · ' . e($ev['venue']) : '' ?><?= $past ? ' · past' : ((int) $ev['is_visible'] ? '' : ' · hidden') ?></small></div>
                                <button type="button" class="icon-btn" data-event-edit="<?= (int) $ev['event_id'] ?>" title="Edit"><?= icon('edit') ?></button>
                                <?= remove_buttons('site_events', (int) $ev['event_id'], 'the event ' . $ev['title'], ['compact' => true]) ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$events): ?><p class="muted small">No events yet. The section stays hidden until one is coming up.</p><?php endif; ?>
                        </div>
                    </div>
                    <?php elseif ($s['section_type'] === 'GALLERY'): ?>
                    <div class="sub-list">
                        <div class="spread"><h4>Photos <span class="faint">· <?= count($photos) ?></span></h4></div>
                        <div class="photo-grid">
                        <?php foreach ($photos as $k => $ph): ?>
                            <figure class="photo-tile"><img src="<?= e(url($ph['image_path'])) ?>" alt="" loading="lazy"><figcaption><?= e($ph['caption'] ?: 'No caption') ?></figcaption>
                                <div class="photo-tools">
                                    <button type="button" class="icon-btn" data-photo-move="<?= (int) $ph['photo_id'] ?>" data-dir="-1" title="Move earlier"<?= $k === 0 ? ' disabled' : '' ?>><?= icon('chevron-left') ?></button>
                                    <button type="button" class="icon-btn" data-photo-move="<?= (int) $ph['photo_id'] ?>" data-dir="1" title="Move later"<?= $k === count($photos) - 1 ? ' disabled' : '' ?>><?= icon('chevron-right') ?></button>
                                    <?= remove_buttons('gallery_photos', (int) $ph['photo_id'], $ph['caption'] ? 'the photo “' . $ph['caption'] . '”' : 'this photo', ['compact' => true, 'note' => 'The file stays on the site.']) ?>
                                </div></figure>
                        <?php endforeach; ?>
                        </div>
                        <form class="add-photo" data-photo-form>
                            <?= media_field('path', null, 'image', 'Add a photo') ?>
                            <div class="inline-form"><input class="input" name="caption" maxlength="150" placeholder="Caption (optional)" style="flex:1"><button type="submit" class="btn btn-sm"><?= icon('plus') ?>Add to gallery</button></div>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
        <?php if (!$live): ?><?= empty_state('The home page is empty', 'Add a section to start. Visitors see a short message until then.', '', 'layout') ?><?php endif; ?>
        </div>
    </div>

    <div class="preview-pane">
        <div class="preview-bar">
            <div class="segmented" role="radiogroup" aria-label="Preview width">
                <label><input type="radio" name="pv" value="" checked><span>Desktop</span></label>
                <label><input type="radio" name="pv" value="w-tablet"><span>Tablet</span></label>
                <label><input type="radio" name="pv" value="w-phone"><span>Phone</span></label>
            </div>
            <span class="grow small muted" data-pv-note>Live preview</span>
            <button type="button" class="icon-btn" data-pv-reload title="Reload the preview"><?= icon('refresh') ?></button>
        </div>
        <div class="preview-stage"><iframe src="<?= e(url('index.php?preview=1')) ?>" title="Home page preview" data-preview loading="lazy"></iframe></div>
    </div>
</div>
<datalist id="link-targets">
    <option value="pages/customer/order.php">Menu page for ordering (sign in first for guests)</option>
    <option value="#featured">Featured section</option><option value="#menu">Menu section</option><option value="#about">About section</option>
    <option value="#events">Events section</option><option value="#visit">Visit section</option><option value="#how-to-order">How to order section</option>
</datalist>
<?php require ROOT_PATH . '/components/app-end.php'; ?>
