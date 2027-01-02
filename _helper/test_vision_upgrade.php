<?php
/** Test on a disposable installation with wp --user=1 eval-file _helper/test_vision_upgrade.php. */
if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

$before = get_option('iro_options');
$flag = get_option('sakurairo_vision_defaults');
$old = 'https://s.nmxc.ltd/sakurairo_vision/@3.0/';
$mirror = 'https://example.org/custom/@2.7/';
$checks = 0;
$expect = static function ($actual, $expected) use (&$checks) {
    ++$checks;
    if ($actual !== $expected) {
        throw new RuntimeException("Vision assertion $checks failed");
    }
};
try {
    $fixture = [
        'vision_resource_basepath' => $old,
        'favicon_link' => $old . 'basic/favicon.ico',
        'login_logo_img' => $old . 'series/login_logo.webp',
        'load_in_svg' => $old . 'basic/puff-load.svg',
        'load_out_svg' => $mirror . 'basic/puff-load.svg',
        'load_nextpage_svg' => '',
        'admin_background' => $old . 'series/admin_background.webp?custom',
        'reception_background' => ['img2' => $old . 'background/bg1.png', 'img3' => $mirror . 'background/bg2.png'],
        'exhibition' => [
            ['img' => $old . 'series/exhibition2.webp', 'title' => 'Test'],
            ['img' => $mirror . 'series/exhibition3.webp'],
        ],
        'custom' => $old . 'series/login_logo.webp',
    ];
    delete_option('sakurairo_vision_defaults');
    update_option('iro_options', $fixture);
    sakurairo_upgrade_vision_options();
    $expected = $fixture;
    $expected['vision_resource_basepath'] = IRO_VISION_URL;
    $expected['favicon_link'] = get_theme_file_uri('assets/3.1/favicon.ico');
    $expected['login_logo_img'] = get_theme_file_uri('assets/3.1/mark.webp');
    $expected['load_in_svg'] = IRO_VISION_URL . 'basic/puff-load.svg';
    $expected['reception_background']['img2'] = IRO_VISION_URL . 'background/bg1.png';
    $expected['exhibition'][0]['img'] = IRO_VISION_URL . 'series/exhibition2.webp';
    $expect(get_option('iro_options'), $expected);
    $expect(get_option('sakurairo_vision_defaults'), IRO_VISION_URL);

    // An explicit rollback after the first run must survive the next request.
    update_option('iro_options', $fixture);
    sakurairo_upgrade_vision_options();
    $expect(get_option('iro_options'), $fixture);

    foreach ([$mirror, '/wp-content/uploads/vision/', $old . 'pinned/'] as $base) {
        $custom = ['vision_resource_basepath' => $base, 'favicon_link' => $base . 'site.ico', 'login_logo_img' => ''];
        update_option('iro_options', $custom);
        delete_option('sakurairo_vision_defaults');
        sakurairo_upgrade_vision_options();
        $expect(get_option('iro_options'), $custom);
    }
    $cached = $GLOBALS['iro_options'];
    $GLOBALS['iro_options']['vision_resource_basepath'] = rtrim($mirror, '/');
    $expect(sakurairo_vision_base(), $mirror);
    $GLOBALS['iro_options']['vision_resource_basepath'] = '';
    $expect(sakurairo_vision_base(), IRO_VISION_URL);
} finally {
    if (isset($cached)) {
        $GLOBALS['iro_options'] = $cached;
    }
    update_option('iro_options', $before);
    if ($flag === false) {
        delete_option('sakurairo_vision_defaults');
    } else {
        update_option('sakurairo_vision_defaults', $flag);
    }
}
WP_CLI::success("$checks Vision upgrade checks passed.");
