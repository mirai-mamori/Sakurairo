<?php
// Sakurairo古腾堡编辑器支持

if (! defined('ABSPATH')) {
    exit;
}

// 在客户端注册区块前提供分类，也适用于站点编辑器。
add_filter('block_categories_all', function ($categories) {
    if (!in_array('sakurairo', array_column($categories, 'slug'), true)) {
        array_splice($categories, 1, 0, [['slug' => 'sakurairo', 'title' => 'Sakurairo']]);
    }
    return $categories;
});

function iro_block_base_url()
{
    // 主题环境
    if (defined('IRO_VERSION')) {
        return get_theme_file_uri('/inc/blocks/');
    }

    // 插件环境
    return plugin_dir_url(__FILE__);
}

function iro_block_base_path()
{
    if (defined('IRO_VERSION')) {
        return get_theme_file_path('/inc/blocks/');
    }

    return plugin_dir_path(__FILE__);
}


add_action('enqueue_block_assets', 'sakurairo_editor_styles');
function sakurairo_editor_styles()
{
    // Include styles in the editor iframe, but never on the published site.
    if (!is_admin()) {
        return;
    }
    $fontawesome = 'https://s4.zstatic.net/ajax/libs/font-awesome/6.7.2/css/all.min.css';
    if (defined('IRO_VERSION')) {
        $fontawesome = iro_opt('fontawesome_source', $fontawesome);
    }
    wp_enqueue_style('fontawesome-icons', $fontawesome, array(), null);
    $asset = include iro_block_base_path() . 'build/index.asset.php';
    wp_enqueue_style('iro-block-editor', iro_block_base_url() . 'build/style-index.css', array(), $asset['version']);
}

add_action('enqueue_block_editor_assets', 'iro_load_editor_block');
function iro_load_editor_block()
{
    $asset_file = include(iro_block_base_path() . 'build/index.asset.php');
    // 加载编辑器脚本
    wp_enqueue_script(
        'iroBlockEditor',
        iro_block_base_url() . 'build/index.js',
        $asset_file['dependencies'],
        $asset_file['version']
    );
    $data = [
        'siteTitle' => get_bloginfo('name'),
        'language' => get_user_locale(),
        'user' => wp_get_current_user()->user_login,
        'apiVersion' => version_compare(get_bloginfo('version'), '6.3', '>=') ? 3 : 2,
    ];
    wp_add_inline_script(
        'iroBlockEditor',
        'window.iroBlockEditor = ' . wp_json_encode($data, JSON_HEX_TAG) . ';',
        'before'
    );
}

// 为代码块添加hljs语言标记language-支持
add_filter('render_block', function ($block_content, $block) {
    if ($block['blockName'] === 'core/code' && ! empty($block['attrs']['language'])) {
        $block_content = preg_replace(
            '/<code(.*?)>/',
            '<code$1 class="language-' . esc_attr($block['attrs']['language']) . '">',
            $block_content
        );
    }
    return $block_content;
}, 10, 2);
