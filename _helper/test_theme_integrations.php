<?php
/**
 * Run on a disposable Sakurairo installation with wp --user=1 eval-file _helper/test_theme_integrations.php
 * Exercises WordPress actions, transients, term metadata and content filters.
 */
if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

require_once ABSPATH . 'wp-admin/includes/bookmark.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$checks = 0;
$check = static function ($ok, $description) use (&$checks) {
    ++$checks;
    if (!$ok) {
        throw new RuntimeException($description);
    }
};
$initial_user = get_current_user_id();
$settings = $GLOBALS['iro_options'];
$prefix = 'iro-test-' . wp_generate_password(10, false);
$links = $terms = $posts = $users = [];
$stats_key = 'sakurairo_site_stats';
try {
    $GLOBALS['iro_options'] = (array) $settings;
    $GLOBALS['iro_options']['statistics_api'] = 'builtin';
    $GLOBALS['iro_options']['nav_user_menu'] = true;
    unset($GLOBALS['iro_options']['nav_user_menu_shuoshuo']);
    $menu = static function () {
        ob_start();
        sakurairo_shuoshuo_menu_link();
        return ob_get_clean();
    };
    $check($menu() === '', 'Shortcut defaults to off');
    $GLOBALS['iro_options']['nav_user_menu_shuoshuo'] = true;
    foreach (['author' => true, 'subscriber' => false] as $role => $visible) {
        $user = wp_insert_user(['user_login' => "$prefix-$role", 'user_pass' => wp_generate_password(), 'role' => $role]);
        $check(!is_wp_error($user), "Create $role fixture");
        $users[] = $user;
        wp_set_current_user($user);
        $check(str_contains($menu(), admin_url('admin.php?page=shuoshuo-quick')) === $visible, "Shortcut for $role");
    }
    wp_set_current_user($initial_user);
    $GLOBALS['iro_options']['nav_user_menu'] = false;
    $check($menu() === '', 'Parent menu switch hides Quick Post');
    $GLOBALS['iro_options']['nav_user_menu'] = true;
    $check(str_contains($menu(), 'shuoshuo-quick'), 'Administrator shortcut');

    // Login and registration pages lack the frontend containers required by PJAX.
    wp_set_current_user(0);
    $GLOBALS['iro_options']['hide_login_portal'] = false;
    add_filter('pre_option_users_can_register', '__return_true');
    try {
        ob_start();
        header_user_menu();
        get_template_part('layouts/mo_toc_menu');
        $guest_menu = ob_get_clean();
    } finally {
        remove_filter('pre_option_users_can_register', '__return_true');
        wp_set_current_user($initial_user);
    }
    preg_match_all('/<a\b[^>]*>/i', $guest_menu, $anchors);
    $check(count($anchors[0]) === 4, 'Guest avatar, desktop and mobile login, and registration links');
    foreach ($anchors[0] as $anchor) {
        $check(str_contains($anchor, 'data-no-pjax'), 'Guest account links use full-page navigation');
    }

    foreach (['../page', '/contact/', '#section', '?s=abc', 'mailto:hello@example.org', 'tel:123',
              home_url('/test'), set_url_scheme(home_url('/test'), 'https')] as $href) {
        $link = '<a href="' . $href . '">Test</a>';
        $check(siren_auto_link_nofollow($link) === $link && rt_add_link_target($link) === $link, "Preserve $href");
    }
    $link = '<a href="https://external.invalid/" rel="sponsored" target="_self">Test</a>';
    foreach (['siren_auto_link_nofollow', 'rt_add_link_target'] as $filter) {
        $html = $filter($link);
        $check(substr_count($html, 'target=') === 1 && str_contains($html, 'target="_self"'), "$filter respects explicit target");
        $check(str_contains($html, 'sponsored nofollow') && $html === $filter($html), "$filter merges rel once");
    }
    $link = "<a href='//external.invalid/'>Test</a>";
    $check(!str_contains(siren_auto_link_nofollow($link), 'target='), 'Editor controls external target');
    $check(str_contains(rt_add_link_target($link), 'target="_blank"'), 'External comment opens in a new tab');
    $check(rt_add_link_target('<article>Example</article>') === '<article>Example</article>', 'Leave non-anchors alone');

    delete_transient($stats_key);
    $base = get_site_stats();
    foreach (['legacy', 'zero', 'high'] as $group) {
        $term = wp_insert_term("$prefix-$group", 'link_category');
        $check(!is_wp_error($term), "Create $group category");
        $terms[$group] = $term['term_id'];
        $link = wp_insert_link([
            'link_name' => "$group-link-$prefix", 'link_url' => "https://$group.invalid/",
            'link_category' => [$terms[$group]], 'link_visible' => 'Y',
        ], true);
        $check(!is_wp_error($link) && $link, "Create $group bookmark");
        $links[$group] = $link;
        $check(get_site_stats()['link_count'] === $base['link_count'] + count($links), 'Refresh stats after adding a link');
    }
    $unranked = get_link_items();
    $check(str_contains($unranked, "$prefix-legacy") && str_contains($unranked, "$prefix-zero"), 'Keep headings without priorities');
    update_term_meta($terms['zero'], 'term_priority', 0);
    update_term_meta($terms['high'], 'term_priority', 4);
    $html = get_link_items();
    foreach ($terms as $group => $term) {
        $check(str_contains($html, "$group-link-$prefix"), "Show $group bookmark");
    }
    $check(strpos($html, "$prefix-high") < strpos($html, "$prefix-zero") &&
        strpos($html, "$prefix-zero") < strpos($html, "$prefix-legacy"), 'Sort priorities including zero before unset');
    wp_update_link(['link_id' => $links['high'], 'link_visible' => 'N']);
    $check(get_site_stats()['link_count'] === $base['link_count'] + 2, 'Refresh after hiding a bookmark');
    wp_delete_link($links['legacy']);
    unset($links['legacy']);
    $check(get_site_stats()['link_count'] === $base['link_count'] + 1, 'Refresh after deleting a bookmark');
    $check(!str_contains(get_link_items(), "$prefix-high"), 'Hide categories without visible bookmarks');

    $id = wp_insert_post(['post_title' => $prefix, 'post_status' => 'publish', 'post_type' => 'post']);
    $check($id && get_site_stats()['post_count'] === $base['post_count'] + 1, 'Published post updates count');
    $posts[] = $id;
    update_post_meta($id, 'views', 2345);
    foreach (['type_1', 'type_2', 'type_3', 'type_4'] as $format) {
        $GLOBALS['iro_options']['statistics_format'] = $format;
        delete_transient($stats_key);
        $check(get_site_stats()['visitor_count'] === $base['visitor_count'] + 2345, "Sum raw views in $format");
    }
    $check(get_post_views($id) === '2.35k', 'Article cards retain the selected number format');
    $check(get_post_views($id, false) === 2345, 'Archive receives a numeric count');
    wp_set_current_user(0);
    $comment_id = wp_insert_comment(['comment_post_ID' => $id, 'comment_author' => 'Reader',
        'comment_approved' => 1, 'comment_content' => $prefix]);
    $check(get_site_stats()['comment_count'] === $base['comment_count'] + 1, 'Count approved guest comments');
    wp_set_current_user($initial_user);
    wp_set_comment_status($comment_id, 'hold');
    $check(get_site_stats()['comment_count'] === $base['comment_count'], 'Recount after moderation');
    wp_trash_post($id);
    $check(get_site_stats()['post_count'] === $base['post_count'], 'Recount after trashing a post');
    wp_untrash_post($id);
    wp_publish_post($id);
    $check(get_site_stats()['post_count'] === $base['post_count'] + 1, 'Recount on republication');
    wp_delete_post($id, true);
    $posts = [];
    $check(get_site_stats()['post_count'] === $base['post_count'], 'Recount after permanent deletion');
    foreach (['page', 'shuoshuo'] as $type) {
        $item = wp_insert_post(['post_type' => $type, 'post_title' => $prefix, 'post_status' => 'publish']);
        $posts[] = $item;
        $check($item && get_transient($stats_key) === false, "Refresh when publishing $type");
        update_post_meta($item, 'views', 12);
        $check(get_site_stats()['visitor_count'] === $base['visitor_count'] + 12, "Include $type views");
        wp_trash_post($item);
        $check(get_site_stats()['visitor_count'] === $base['visitor_count'], "Remove trashed $type from totals");
    }
} finally {
    wp_set_current_user($initial_user);
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    foreach ($links as $link) {
        wp_delete_link($link);
    }
    foreach ($terms as $term) {
        wp_delete_term($term, 'link_category');
    }
    foreach ($users as $user) {
        wp_delete_user($user);
    }
    $GLOBALS['iro_options'] = $settings;
    delete_transient($stats_key);
}
WP_CLI::success("$checks theme integration checks passed");
