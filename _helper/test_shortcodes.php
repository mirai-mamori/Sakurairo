<?php
/**
 * Run with Sakurairo active on a disposable WordPress site.
 * wp eval-file wp-content/themes/Sakurairo/_helper/test_shortcodes.php
 */
if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

$shortcodes = [
    'task', 'warning', 'noway', 'buy', 'ghcard', 'showcard', 'conversations', 'collapse',
    'vbilibili', 'steamuser', 'checkbox', 'label', 'progressbar', 'timeline', 'hidden',
    'post_time', 'post_modified_time', 'noshortcode',
];
$blocks = [
    'notice', 'ghcard', 'showcard', 'conversation', 'collapse', 'vbilibili', 'steamuser',
    'checkbox', 'label', 'progressbar', 'timeline', 'hidden', 'post-time', 'post-modified-time', 'noshortcode',
];
$failures = [];
$check = static function ($ok, $description) use (&$failures) {
    if (!$ok) {
        $failures[] = $description;
    }
};

foreach ($shortcodes as $tag) {
    $check(shortcode_exists($tag), "Missing shortcode [$tag]");
}
$registry = WP_Block_Type_Registry::get_instance();
foreach ($blocks as $name) {
    $block = $registry->get_registered("sakurairo/$name");
    $check($block && $block->is_dynamic(), "Missing renderer for sakurairo/$name");
}
if ($failures) {
    WP_CLI::error(implode("\n", $failures));
}

// Keep HTTP offline and isolate the card's transient and stale-data fallback.
$repo = 'sakurairo-smoke/' . wp_generate_uuid4();
$key = 'ghcard_repo_' . md5($repo);
$calls = 0;
$mock = static function ($response, $args, $url) use ($repo, &$calls) {
    ++$calls;
    if ($url !== "https://api.github.com/repos/$repo" || $calls > 1) {
        return new WP_Error('offline', 'Offline smoke test');
    }
    return [
        'response' => ['code' => 200, 'message' => 'OK'],
        'body' => wp_json_encode(['full_name' => $repo, 'description' => 'Fixture description']),
    ];
};
$ttl = null;
$record_ttl = static function ($expiration) use (&$ttl) {
    $ttl = $expiration;
    return $expiration;
};
add_filter('pre_http_request', $mock, PHP_INT_MAX, 3);
add_filter("expiration_of_transient_$key", $record_ttl);
try {
    $card = '[ghcard path="https://github.com/' . $repo . '/"]';
    // Early 3.1 previews wrote transients without an expiry.
    set_transient($key, ['full_name' => $repo, 'description' => 'Old preview data']);
    $html = do_shortcode($card);
    $check(str_contains($html, 'Fixture description') && $ttl === 6 * HOUR_IN_SECONDS,
        'GitHub card must cache a successful response for six hours');
    $check(do_shortcode($card) === $html && $calls === 1, 'GitHub card must reuse the cached response');
    delete_transient($key);
    $check(str_contains(do_shortcode($card), 'ghcard--stale'), 'GitHub card must fall back to cached data when offline');

    $collapse = '[collapse title="Details"][label]Beta[/label][/collapse]';
    foreach ([
        'Classic' => $collapse,
        'Shortcode' => "<!-- wp:shortcode -->\n$collapse\n<!-- /wp:shortcode -->",
        'Paragraph' => "<!-- wp:paragraph --><p>$collapse</p><!-- /wp:paragraph -->",
    ] as $context => $input) {
        $html = apply_filters('the_content', $input);
        $check(substr_count($html, 'collapseButton') === 1 && str_contains($html, 'badge-info')
            && preg_match('~</button>\s*<div class="xContent"~', $html), "Broken collapse markup in $context");
    }

    $timeline = "[timeline]\n2025|First\n2026|Next\n\n2027|Last|[label]Beta[/label] [checkbox]Done[/checkbox]\n[/timeline]";
    $html = apply_filters('the_content', $timeline);
    $check(substr_count($html, 'class="timeline-node"') === 3 && str_contains($html, 'badge-info')
        && !preg_match('/&lt;\/?(?:p|br)\b/', $html), 'Timeline must ignore paragraph and line-break markup');

    $check(str_contains($html, '<input'), 'Checkbox input lost inside a timeline');
    $check(str_contains(do_shortcode('[task][checkbox]Done[/checkbox][/task]'), '<input'), 'Checkbox input lost inside a task');

    $html = do_shortcode('[progressbar progress="42.5"]<strong>Build</strong> [label]Beta[/label][/progressbar]');
    $check(str_contains($html, '<strong>Build</strong>') && str_contains($html, 'badge-info')
        && str_contains($html, number_format_i18n(42.5, 1) . '%'), 'Progress label markup or decimal percentage lost');

    $html = do_shortcode('[vbilibili]BV1xy345aB12 av1234[/vbilibili]');
    $check(preg_match('/bvid=BV1xy345aB12.*avid=1234/s', $html), 'Bilibili must retain the full BV ID and input order');

    $literal = '[warning]Example[/warning]';
    $html = apply_filters('the_content', '<!-- wp:sakurairo/noshortcode {"content":"' . $literal . '"} /-->');
    $check(str_contains(html_entity_decode($html), $literal)
        && do_shortcode('[noshortcode]' . $literal . '[/noshortcode]') === $literal, 'Literal shortcodes must remain unexpanded');
} finally {
    remove_filter('pre_http_request', $mock, PHP_INT_MAX);
    remove_filter("expiration_of_transient_$key", $record_ttl);
    delete_transient($key);
    delete_option('ghcard_repo_store_' . md5($repo));
}

if ($failures) {
    WP_CLI::error(implode("\n", $failures));
}
WP_CLI::success(sprintf('Rendering checks passed. Found %d shortcodes and %d dynamic blocks.', count($shortcodes), count($blocks)));
