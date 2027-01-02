<?php
/** Run with php -n _helper/test_google_fonts.php. Does not contact any font service. */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__);
require dirname(__DIR__) . '/inc/google-fonts.php';

function check_fonts($actual, $expected) {
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected font URL(s): ' . var_export($actual, true));
    }
}

$origin = 'https://fonts.googleapis.com';
$mirror = 'https://fonts.example.org:8443/proxy';
$defaults = '/css2?family=Noto+Serif+SC&family=Noto+Sans+SC&family=Fira+Code&display=swap';
foreach ([null, [], '', 'ftp://bad.example', 'bad.example/?x', 'user@bad.example', 'bad.example#host'] as $invalid) {
    check_fonts(sakurairo_google_fonts_base($invalid), $origin);
}
foreach (['fonts.example.org:8443/proxy', '//fonts.example.org:8443/proxy/', $mirror] as $host) {
    check_fonts(sakurairo_google_fonts_base($host), $mirror);
}
foreach ([null, [], '', '|| Fira + Code |', 'Bad&text=foo|Font:700?query|Font:odd|<tag>'] as $ignored) {
    check_fonts(sakurairo_google_fonts_urls($origin, $ignored), [$origin . $defaults]);
}
$extra = '| ZCOOL + XiaoWei |Ma Shan Zheng|Ma+Shan+Zheng';
$expected = $mirror . '/css2?family=ZCOOL+XiaoWei&family=Ma+Shan+Zheng&display=swap';
check_fonts(sakurairo_google_fonts_urls($mirror, $extra), [$mirror . $defaults, $expected]);
check_fonts(sakurairo_google_fonts_urls($origin, 'Open+Sans:700,400,700|Lato:italic,700i,regular|Roboto:wght@100..900'), [
    $origin . $defaults,
    $origin . '/css2?family=Open+Sans:wght@400;700&family=Lato:ital,wght@0,400;1,400;1,700&family=Roboto:wght@100..900&display=swap',
]);

// Render the template once with the mirror configured and check both rel attributes.
function iro_opt($name, $default = null) {
    global $extra, $mirror;
    return ['choice_of_nav_style' => 'sakura', 'core_library_basepath' => true,
        'gfonts_api' => $mirror, 'gfonts_add_name' => $extra][$name] ?? $default;
}
function is_customize_preview() { return false; }
function get_theme_file_uri($file) { return get_template_directory_uri() . '/' . $file; }
function get_template_directory_uri() { return 'https://example.org/theme'; }
function esc_url($url) { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
function language_attributes() {}
function bloginfo($name) {}
function wp_head() {}
function body_class() {}
function get_template_part($name) {}
function get_the_ID() { return 1; }
function get_post_meta(...$args) { return 'only'; }
function the_headPattern() {}

ob_start();
require dirname(__DIR__) . '/header.php';
$html = ob_get_clean();
foreach ([$mirror . $defaults, $expected] as $url) {
    check_fonts(substr_count($html, 'rel="preload" as="style" href="' . esc_url($url) . '"'), 1);
    check_fonts(substr_count($html, 'rel="stylesheet" href="' . esc_url($url) . '"'), 1);
}
check_fonts(substr_count($html, 'rel="preconnect" href="' . $mirror . '"'), 1);
echo "Google Fonts URL and header checks passed.\n";
