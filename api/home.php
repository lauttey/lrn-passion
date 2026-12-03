<?php
/**
 * Admin home page builder: sections (add one of each type, design, text, show/hide, order, remove),
 * carousel slides, featured products, events and gallery photos. Nothing is deleted; removed things are archived.
 */
require __DIR__ . '/_api.php';

/** Move one row up or down among the live rows of a list and save the new order. */
function move_row(string $table, string $pk, string $col, int $id, int $dir, string $what): void
{
    $rows = sort_by(live_rows($table), $col);
    $ids = array_map(fn ($r) => (int) $r[$pk], $rows);
    $i = array_search($id, $ids, true);
    $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
    if ($i === false || $j < 0 || $j >= count($ids)) {
        fail('It can\'t move further.');
    }
    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
    reorder($table, $pk, $col, $ids, 'Home page', $what);
}

api_run(function (array $in) {
    $me = api_require_role('SUPERVISOR');
    $id = (int) ($in['id'] ?? 0);
    switch ($in['action'] ?? '') {
        case 'add_section':
            return add_section($me, (string) ($in['type'] ?? ''), (string) ($in['template'] ?? ''));
        case 'update_section':
            update_section($me, $id, array_intersect_key($in, array_flip(['template_code', 'heading', 'subheading', 'body', 'image_path', 'settings'])));
            return [];
        case 'visible':
            update_section($me, $id, ['is_visible' => !empty($in['on'])]);
            return [];
        case 'remove_section':
            return ['label' => delete_row('site_sections', $id)];
        case 'reorder_sections':   // drag and drop: every section in use, top to bottom
            $live = array_map(fn ($x) => (int) $x['section_id'], site_sections());
            $ids = array_values(array_map('intval', (array) ($in['ids'] ?? [])));
            if (count($ids) !== count($live) || array_diff($ids, $live)) {
                fail('The sections changed meanwhile. Reload the page and try again.');
            }
            reorder('site_sections', 'section_id', 'display_order', $ids, 'Home page', 'the home page sections');
            return [];
        case 'move_section':
            move_row('site_sections', 'section_id', 'display_order', $id, (int) ($in['dir'] ?? 0), 'the home page sections');
            return [];
        case 'save_slide':
            return save_slide($in);
        case 'archive_slide':
            return ['name' => delete_row('carousel_slides', $id)];
        case 'move_slide':
            move_row('carousel_slides', 'slide_id', 'display_order', $id, (int) ($in['dir'] ?? 0), 'the carousel slides');
            return [];
        case 'feature_add':
            set_featured((int) ($in['product_id'] ?? 0), true);
            return [];
        case 'feature_update':
            set_featured((int) ($in['product_id'] ?? 0), true, (string) ($in['tagline'] ?? ''), (string) ($in['image'] ?? ''));
            return [];
        case 'feature_remove':
            set_featured((int) ($in['product_id'] ?? 0), false);
            return [];
        case 'move_feature':
            move_row('featured_items', 'featured_id', 'display_order', $id, (int) ($in['dir'] ?? 0), 'the featured products');
            return [];
        case 'save_event':
            return save_event($in);
        case 'archive_event':
            return ['name' => delete_row('site_events', $id)];
        case 'add_photo':
            add_gallery_photo((string) ($in['path'] ?? ''), (string) ($in['caption'] ?? ''));
            return [];
        case 'archive_photo':
            delete_row('gallery_photos', $id);
            return [];
        case 'move_photo':
            move_row('gallery_photos', 'photo_id', 'display_order', $id, (int) ($in['dir'] ?? 0), 'the gallery photos');
            return [];
    }
    fail('Unknown action.');
});
