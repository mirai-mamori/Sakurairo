<?php
/**
 * Search results use the main WordPress query, including its page count.
 *
 * @package Sakurairo
 */

defined('ABSPATH') || exit;

function sakurairo_search_types() {
    $types = ['post' => __('Post', 'sakurairo')];
    if (iro_opt('search_for_shuoshuo', true)) {
        $types['shuoshuo'] = _x('Shuoshuo', 'post type general name', 'sakurairo');
    }
    if (iro_opt('search_for_pages', true)
        && (!iro_opt('only_admin_can_search_pages', true) || current_user_can('manage_options'))) {
        $types['page'] = __('Page', 'sakurairo');
    }
    return $types;
}

// Reuse the same index only when the visible content and search settings match.
function sakurairo_search_scope() {
    return md5(wp_json_encode([
        array_keys(sakurairo_search_types()),
        wp_parse_id_list(iro_opt('custom_exclude_search_results', '')),
        (bool) iro_opt('live_search_comment'),
        get_locale(),
    ]));
}

add_action('pre_get_posts', function (WP_Query $query) {
    if (is_admin() || !$query->is_main_query() || !$query->is_search() || $query->is_feed()) {
        return;
    }

    $allowed = array_keys(sakurairo_search_types());
    $selected = [];
    if (iro_opt('search_filter') && isset($_GET['content_type'])) {
        // Accept both the old comma-separated links and checkbox form submissions.
        $requested = wp_unslash($_GET['content_type']);
        $requested = is_array($requested) ? array_filter($requested, 'is_string') : explode(',', $requested);
        $selected = array_values(array_intersect($allowed, $requested));
    }

    $excluded = wp_parse_id_list(iro_opt('custom_exclude_search_results', ''));
    $query->set('post__not_in', array_unique(array_merge((array) $query->get('post__not_in', []), $excluded)));
    $query->set('post_type', $selected ?: $allowed);
    $query->set('post_status', 'publish');
    $query->set('posts_per_page', 10);
    $query->set('ignore_sticky_posts', true);
}, 30);

// Keep WordPress relevance ordering within each group and break ties across pages.
add_filter('posts_orderby', function ($orderby, WP_Query $query) {
    if (is_admin() || !$query->is_main_query() || !$query->is_search() || $query->is_feed()) {
        return $orderby;
    }
    global $wpdb;
    $order = [];
    if (iro_opt('sticky_pinned_content', true)) {
        $pinned = wp_parse_id_list(get_option('sticky_posts', []));
        if ($pinned) {
            $order[] = $wpdb->posts . '.ID IN (' . implode(',', $pinned) . ') DESC';
        }
    }
    $order[] = $orderby;
    $order[] = $wpdb->posts . '.ID DESC';
    return implode(', ', array_filter($order));
}, 10, 2);

function sakurairo_search_counts(WP_Query $query, array $types) {
    // The main query already counts the selected types. Derive one of their counts
    // from that total, requesting just one ID for each of the remaining types.
    $selected = (array) $query->get('post_type');
    $known = reset($selected);
    $counts = [];
    $args = wp_array_slice_assoc($query->query_vars, [
        's', 'sentence', 'exact', 'search_columns', 'post_status', 'post__not_in',
        'post__in', 'tax_query', 'meta_query', 'author',
    ]);
    foreach ($types as $type) {
        if ($type === $known) {
            continue;
        }
        $counter = new WP_Query($args + [
            'post_type' => $type,
            'posts_per_page' => 1,
            'fields' => 'ids',
            'orderby' => 'none',
            'ignore_sticky_posts' => true,
        ]);
        $counts[$type] = (int) $counter->found_posts;
    }
    $counted = array_sum(array_intersect_key($counts, array_flip($selected)));
    $counts[$known] = max(0, (int) $query->found_posts - $counted);
    return $counts;
}

/** Highlight plain text only, keeping user-supplied terms out of the markup. */
function sakurairo_search_highlight($text) {
    $terms = array_filter((array) get_query_var('search_terms', []), static function ($term) {
        return $term !== '' && !str_starts_with($term, '-');
    });
    if (!$terms) {
        return esc_html($text);
    }
    $terms = array_map(static fn($term) => preg_quote($term, '~'), $terms);
    $parts = preg_split('~(' . implode('|', $terms) . ')~iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!$parts) {
        return esc_html($text);
    }
    $html = '';
    foreach ($parts as $index => $part) {
        $html .= $index % 2 ? '<mark>' . esc_html($part) . '</mark>' : esc_html($part);
    }
    return $html;
}
