<?php
/**
 * Disposable staging site only. Run with the theme active.
 * wp --user=1 eval-file _helper/test_archive_upgrade.php
 */
if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

$check = static function ($ok, $label) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
};
$marker = 'sakurairo_archive_cache_schema';
$legacy = 'user/page-timearchive.php';
$archive = 'user/page-archive.php';
$page = wp_insert_post(['post_type' => 'page', 'post_title' => 'Legacy archive fixture', 'post_status' => 'publish']);
$check($page && current_user_can('edit_post', $page), 'Run with --user=<administrator ID>');
try {
    $templates = wp_get_theme()->get_page_templates(get_post($page));
    $check(isset($templates[$archive]) && !isset($templates[$legacy]), 'Offer one archive template on new pages');
    update_post_meta($page, '_wp_page_template', $legacy);
    $templates = wp_get_theme()->get_page_templates(get_post($page));
    $check(isset($templates[$legacy]) && locate_template($legacy), 'Existing pages can still render the legacy template');
    $edit = new WP_REST_Request('POST', '/wp/v2/pages/' . $page);
    $edit->set_param('template', $legacy);
    $edit->set_param('title', 'Updated archive fixture');
    $check(rest_do_request($edit)->get_status() === 200 && get_page_template_slug($page) === $legacy, 'Saving a legacy page retains its template');

    // A running 3.0 site can cache either WP_Post objects or rows without category IDs.
    foreach ([get_post($page), ['guid' => '/old/', 'meta' => ['views' => '2.35k']]] as $row) {
        delete_option($marker);
        set_transient('time_archive', [2024 => [1 => [$row]]], DAY_IN_SECONDS);
        set_transient('sakurairo_site_stats', ['visitor_count' => 2], HOUR_IN_SECONDS);
        sakurairo_upgrade_archive_cache();
        $check(get_transient('time_archive') === false && get_transient('sakurairo_site_stats') === false, 'Clear both legacy caches');
        $years = sakurairo_get_archive_years();
        $stats = get_site_stats();
        sakurairo_upgrade_archive_cache();
        $check(get_transient('time_archive') === $years && get_transient('sakurairo_site_stats')['visitor_count'] === $stats['visitor_count'], 'Keep rebuilt caches on subsequent requests');
    }

    $edit->set_param('template', $archive);
    $check(rest_do_request($edit)->get_status() === 200 && get_page_template_slug($page) === $archive, 'Existing pages can switch to the new archive template');
} finally {
    wp_delete_post($page, true);
    delete_transient('time_archive');
    delete_transient('sakurairo_site_stats');
}
WP_CLI::success('Archive upgrade and editor checks passed.');
