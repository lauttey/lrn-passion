<?php
/**
 * <head> for every page.
 * Expects: $page_title, optional $page_css (array), $body_class, $page_data (array, becomes window.PAGE).
 */
$__user = current_user();
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e(!empty($page_title) ? $page_title . ' · ' . APP_SHORT_NAME : setting('cafe_name', APP_NAME)) ?></title>
    <meta name="description" content="Order breads, pastries and coffee from Passion, the La Rose Noire Foundation training café in Pampanga.">
    <meta name="theme-color" content="#1e0a12">
    <link rel="icon" href="<?= e(url('assets/images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('styles/tokens.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('styles/base.css')) ?>">
    <?php foreach ($page_css ?? [] as $css): ?>
    <link rel="stylesheet" href="<?= e(asset($css)) ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= e(asset('styles/motion.css')) ?>">
    <script>
        window.APP = <?= json_encode([
            'base' => base_url(), 'csrf' => csrf_token(), 'user' => $__user ? (int) $__user['user_id'] : null,
            'roles' => $__user ? user_role_codes((int) $__user['user_id']) : [], 'mapsKey' => GOOGLE_MAPS_API_KEY,
        ], JSON_UNESCAPED_SLASHES) ?>;
        window.PAGE = <?= json_encode($page_data ?? new stdClass(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
        (function () {
            try {
                var saved = localStorage.getItem("passion.nav");
                document.documentElement.dataset.nav = saved || (window.innerWidth < 1200 ? "collapsed" : "expanded");
            } catch (e) { document.documentElement.dataset.nav = "expanded"; }
        })();
    </script>
</head>
<body class="<?= e($body_class ?? '') ?>">
<a class="skip" href="#main">Skip to content</a>
