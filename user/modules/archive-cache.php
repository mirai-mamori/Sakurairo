<?php
/**
 * 归档页的年份、分类和详情弹窗共用一份文章列表。
 */

if (!defined('ABSPATH')) {
    exit;
}

function sakurairo_get_archive_years() {
    $years = get_transient('time_archive');
    if ($years === false) {
        $years = get_archive_info();
        set_transient('time_archive', $years, DAY_IN_SECONDS);
    }
    return $years;
}

// 文章变动时只清缓存，等下次打开归档页再重建。
add_action('clean_post_cache', function ($id, $post) {
    if ($post->post_type === 'post') {
        delete_transient('time_archive');
    }
}, 10, 2);

function sakurairo_archive_category_changed($id, $term_ids, $taxonomy) {
    if ($taxonomy === 'category') {
        delete_transient('time_archive');
    }
}
add_action('added_term_relationship', 'sakurairo_archive_category_changed', 10, 3);
add_action('deleted_term_relationships', 'sakurairo_archive_category_changed', 10, 3);

add_action('template_redirect', function () {
    if (!isset($_GET['flush_archive']) || !current_user_can('manage_options')) {
        return;
    }
    check_admin_referer('sakurairo_flush_archive');
    delete_transient('time_archive');
    delete_transient('sakurairo_site_stats');
    wp_safe_redirect(remove_query_arg(['flush_archive', '_wpnonce']));
    exit;
}, 5);

add_action('personal_archive_page_footer', function () {
    if (!current_user_can('manage_options') ||
        (!iro_opt('archive_show_time', true) && !iro_opt('archive_show_category', true))) {
        return;
    }
    $url = wp_nonce_url(add_query_arg('flush_archive', '1'), 'sakurairo_flush_archive');
    ?>
    <div class="archive-refresh">
        <a data-no-pjax href="<?php echo esc_url($url); ?>">
            <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i>
            <?php esc_html_e('Refresh Archive', 'sakurairo'); ?>
        </a>
    </div>
    <?php
});
