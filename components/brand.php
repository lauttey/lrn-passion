<?php
/**
 * Passion wordmark. $brand_dark = true for use on the black-rose sidebar.
 */
$brand_href = $brand_href ?? url('index.php');
?>
<a class="brand<?= !empty($brand_dark) ? ' brand-dark' : '' ?>" href="<?= e($brand_href) ?>">
    <img class="brand-mark" src="<?= e(url('assets/images/logo-mark.svg')) ?>" alt="" width="34" height="34">
    <span class="brand-text">
        <span class="brand-name">Passion</span>
        <span class="brand-sub">La Rose Noire Foundation</span>
    </span>
</a>
