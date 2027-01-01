<?php
/**
 * Module: 说说（Shuoshuo）
 *
 * 范围（前端展示 + 后台编辑放在同一模块）：
 * - CPT 参数定制（隐藏默认菜单、精简 supports）
 * - 前台查询（归档不混说说；说说归档分页）
 * - 后台：快速发送 / 管理列表 / 行内保存
 * - 前台归档 AJAX 加载更多
 *
 * 前端时间轴模板：主题根目录 archive-shuoshuo.php（WordPress 模板层级要求放在根目录）
 */

if (!defined('ABSPATH')) {
    exit;
}

/** CPT：隐藏默认菜单，精简 supports（不与分类/评论绑定） */
add_filter('register_post_type_args', function ($args, $post_type) {
    if ($post_type !== 'shuoshuo') {
        return $args;
    }
    $args['show_in_menu'] = false;
    $args['supports'] = array('editor', 'author', 'thumbnail', 'custom-fields');
    $args['taxonomies'] = array();
    return $args;
}, 10, 2);

// 归档与“加载更多”必须使用相同的分页和排序，同一秒发布的说说按 ID 排序。
function personal_shuoshuo_archive_args() {
    return array(
        'post_type'      => array('shuoshuo'),
        'post_status'    => 'publish',
        'posts_per_page' => 10,
        'orderby'        => array('date' => 'DESC', 'ID' => 'DESC'),
    );
}

/**
 * 前台查询：
 * - 说说归档：只出说说，走 archive-shuoshuo.php 时间轴
 * - 普通归档/分类/作者页只出 post（不把说说混进时间线）
 *
 * priority 5 先记下原始 post_type；priority 20 在主题
 * customize_query_functions 之后恢复/覆盖，避免被改成 post+shuoshuo
 * 或误判成 post 归档导致说说一条都查不到。
 */
add_action('pre_get_posts', function ($query) {
    if (!$query->is_main_query() || is_admin()) {
        return;
    }
    $pt = $query->get('post_type');
    if ($pt === 'shuoshuo' || (is_array($pt) && in_array('shuoshuo', $pt, true) && count($pt) === 1)) {
        $query->set('personal_is_shuoshuo_archive', true);
    }
}, 5);

add_action('pre_get_posts', function ($query) {
    if (!$query->is_main_query() || is_admin()) {
        return;
    }

    if ($query->get('personal_is_shuoshuo_archive')) {
        if ($query->is_post_type_archive()) {
            foreach (personal_shuoshuo_archive_args() as $key => $value) {
                $query->set($key, $value);
            }
        } else {
            $query->set('post_type', array('shuoshuo'));
        }
        return;
    }

    // 其它自定义类型归档保持原样，不强制改成 post
    if ($query->is_post_type_archive()) {
        return;
    }

    // 普通归档/分类/作者页：只出文章
    if ($query->is_archive() || $query->is_category() || $query->is_author()) {
        $query->set('post_type', array('post'));
    }
}, 20);

// 桌面和移动端都使用说说快速发布页的权限和地址。
function sakurairo_shuoshuo_menu_link() {
    if (!iro_opt('nav_user_menu', true) || !iro_opt('nav_user_menu_shuoshuo', false) || !current_user_can('publish_posts')) {
        return;
    }
    ?>
    <a class="shuoshuo-quick-link" href="<?php echo esc_url(admin_url('admin.php?page=shuoshuo-quick')); ?>" target="_blank" rel="noopener" data-no-pjax><?php esc_html_e('New Shuoshuo', 'sakurairo'); ?></a>
    <?php
}

// ========== 后台：说说管理 ==========

add_action('admin_menu', function () {
    add_menu_page(
        esc_html_x('Shuoshuo', 'admin menu', 'sakurairo'),
        esc_html_x('Shuoshuo', 'admin menu', 'sakurairo'),
        'publish_posts',
        'shuoshuo-quick',
        'shuoshuo_quick_post_page',
        'dashicons-format-status',
        6
    );
    $quick = esc_html__('Quick Post', 'sakurairo');
    $manage = esc_html__('Manage Shuoshuo', 'sakurairo');
    add_submenu_page('shuoshuo-quick', $quick, $quick, 'publish_posts', 'shuoshuo-quick');
    add_submenu_page('shuoshuo-quick', $manage, $manage, 'publish_posts', 'shuoshuo-manage', 'shuoshuo_manage_page');
});

/**
 * 组装说说 WP 块格式内容（文字 + 图片 URL 列表）
 */
function personal_shuoshuo_build_content($text, array $images) {
    $content = '';
    $text = (string) $text;
    if (strlen(trim($text)) > 0) {
        $content .= '<!-- wp:paragraph -->' . "\n";
        $content .= '<p>' . nl2br(wp_kses_post($text)) . '</p>' . "\n";
        $content .= '<!-- /wp:paragraph -->' . "\n";
    }
    foreach ($images as $url) {
        $url = esc_url_raw($url);
        if ($url === '') {
            continue;
        }
        $content .= '<!-- wp:image {"sizeSlug":"large"} -->' . "\n";
        $content .= '<figure class="wp-block-image size-large"><img src="' . esc_url($url) . '" alt=""/></figure>' . "\n";
        $content .= '<!-- /wp:image -->' . "\n";
    }
    return $content;
}

/**
 * 从说说内容里拆出正文与图片 URL 列表
 *
 * text_html  — 前台时间轴正文（保留段落等 HTML，去掉图片）
 * text_plain — 后台预览用纯文本
 */
function personal_shuoshuo_parse_content($raw) {
    $img_urls = array();
    if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/', (string) $raw, $m)) {
        $img_urls = $m[1];
    }
    $text_html = preg_replace('/<!--.*?-->/s', '', (string) $raw);
    $text_html = preg_replace('/<figure[^>]*>.*?<\/figure>/s', '', $text_html);
    $text_html = preg_replace('/<img[^>]*>/', '', $text_html);
    $text_html = trim($text_html);
    return array(
        'text_html'  => $text_html,
        'text_plain' => trim(strip_tags($text_html)),
        'images'     => $img_urls,
    );
}

function personal_shuoshuo_count_label($count) {
    /* translators: %s: Number of Shuoshuo posts. */
    return sprintf(_n('%s Shuoshuo post', '%s Shuoshuo posts', $count, 'sakurairo'), number_format_i18n($count));
}

function shuoshuo_quick_post_page() {
    if (!current_user_can('publish_posts')) {
        wp_die(esc_html__('You do not have permission to do this.', 'sakurairo'));
    }

    $message = '';
    $error = '';

    if (isset($_POST['shuoshuo_submit']) && check_admin_referer('shuoshuo_quick_post')) {
        $text = isset($_POST['shuoshuo_content']) ? wp_kses_post(wp_unslash($_POST['shuoshuo_content'])) : '';
        $images = isset($_POST['shuoshuo_images']) ? array_map('esc_url_raw', array_filter((array) wp_unslash($_POST['shuoshuo_images']))) : array();
        $images = array_slice($images, 0, 9);

        if (empty(trim($text)) && empty($images)) {
            $error = __('Enter some text or add an image.', 'sakurairo');
        } else {
            $post_id = wp_insert_post(array(
                'post_type'    => 'shuoshuo',
                'post_content' => personal_shuoshuo_build_content($text, $images),
                'post_status'  => 'publish',
                'post_title'   => '',
            ));
            if ($post_id) {
                $message = __('Shuoshuo published.', 'sakurairo');
            } else {
                $error = __('Could not publish Shuoshuo. Please try again.', 'sakurairo');
            }
        }
    }
    ?>
    <div class="wrap">
        <h1>📝 <?php esc_html_e('Quick Post', 'sakurairo'); ?></h1>
        <?php if ($message): ?>
            <div class="notice notice-success"><p><?php echo esc_html($message); ?></p></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div>
        <?php endif; ?>
        <form method="post" style="max-width: 700px; margin-top: 20px;">
            <?php wp_nonce_field('shuoshuo_quick_post'); ?>
            <label style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e('Text', 'sakurairo'); ?></label>
            <textarea name="shuoshuo_content" rows="5" style="width:100%;font-size:15px;padding:10px;border:1px solid #ddd;border-radius:4px;" placeholder="<?php esc_attr_e('Write something...', 'sakurairo'); ?>"></textarea>

            <div style="margin-top:16px;">
                <label style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e('Image URLs (up to 9)', 'sakurairo'); ?></label>
                <div id="shuoshuo-image-fields"></div>
                <button type="button" id="shuoshuo-add-img" class="button" style="margin-top:8px;">＋ <?php esc_html_e('Add Image', 'sakurairo'); ?></button>
            </div>

            <p style="margin-top: 20px;">
                <input type="submit" name="shuoshuo_submit" class="button button-primary button-hero" value="<?php esc_attr_e('Publish Shuoshuo', 'sakurairo'); ?>" />
            </p>
        </form>
    </div>
    <script>
    (function() {
        var container = document.getElementById('shuoshuo-image-fields');
        var addBtn = document.getElementById('shuoshuo-add-img');

        function renumber() {
            var rows = container.children;
            for (var i = 0; i < rows.length; i++) {
                var label = rows[i].querySelector('.shuoshuo-img-idx');
                if (label) {
                    label.textContent = '#' + (i + 1);
                }
            }
        }

        addBtn.addEventListener('click', function() {
            if (container.children.length >= 9) {
                alert(<?php echo wp_json_encode(__('You can add up to 9 images.', 'sakurairo')); ?>);
                return;
            }
            var row = document.createElement('div');
            row.style.cssText = 'display:flex;gap:8px;align-items:center;margin-bottom:6px;';
            row.innerHTML =
                '<span class="shuoshuo-img-idx" style="color:#999;font-size:12px;min-width:20px;"></span>' +
                '<input type="url" name="shuoshuo_images[]" placeholder="https://example.com/image.jpg" style="flex:1;padding:6px 10px;border:1px solid #ddd;border-radius:4px;font-size:13px;">' +
                '<button type="button" class="button">✕</button>';
            row.querySelector('button').addEventListener('click', function() {
                row.remove();
                renumber();
            });
            container.appendChild(row);
            renumber();
        });
    })();
    </script>
    <?php
}

function shuoshuo_manage_page() {
    if (!current_user_can('publish_posts')) {
        wp_die(esc_html__('You do not have permission to do this.', 'sakurairo'));
    }

    if (isset($_POST['shuoshuo_bulk_delete']) && check_admin_referer('shuoshuo_manage')) {
        $ids = isset($_POST['ids']) ? array_map('intval', (array) wp_unslash($_POST['ids'])) : array();
        if (!empty($ids)) {
            $deleted = 0;
            foreach ($ids as $id) {
                $post = get_post($id);
                if (!$post || $post->post_type !== 'shuoshuo' || !current_user_can('delete_post', $id)) {
                    continue;
                }
                wp_delete_post($id, true);
                $deleted++;
            }
            /* translators: %s: Number of Shuoshuo posts deleted. */
            $message = sprintf(_n('Deleted %s Shuoshuo post.', 'Deleted %s Shuoshuo posts.', $deleted, 'sakurairo'), number_format_i18n($deleted));
            echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        }
    }

    $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
    $per_page = 20;
    $query = new WP_Query(array(
        'post_type'      => 'shuoshuo',
        'posts_per_page' => $per_page,
        'paged'          => $paged,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ));
    $total = $query->found_posts;
    $total_pages = $query->max_num_pages;
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Manage Shuoshuo', 'sakurairo'); ?> <a href="?page=shuoshuo-quick" class="page-title-action"><?php esc_html_e('Add New Shuoshuo', 'sakurairo'); ?></a></h1>
        <p style="color:#666;"><?php echo esc_html(personal_shuoshuo_count_label($total)); ?></p>
        <form method="post" id="shuoshuo-manage-form">
            <?php wp_nonce_field('shuoshuo_manage'); ?>
            <table class="wp-list-table widefat fixed striped" style="max-width: 900px;">
                <thead>
                    <tr>
                        <th style="width:40px;"><input type="checkbox" onclick="jQuery('.shuoshuo-cb').prop('checked',this.checked)"></th>
                        <th><?php esc_html_e('Content', 'sakurairo'); ?></th>
                        <th style="width:160px;"><?php esc_html_e('Published', 'sakurairo'); ?></th>
                        <th style="width:100px;"><?php esc_html_e('Actions', 'sakurairo'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($query->have_posts()): while ($query->have_posts()): $query->the_post(); ?>
                    <?php
                    $parsed = personal_shuoshuo_parse_content(get_the_content());
                    $text_only = $parsed['text_plain'];
                    $edit_imgs = $parsed['images'];
                    $preview = mb_strlen($text_only) > 100 ? mb_substr($text_only, 0, 100) . '...' : $text_only;
                    if (!empty($edit_imgs)) {
                        $preview .= ' [' . sprintf(__('Images: %d', 'sakurairo'), count($edit_imgs)) . ']';
                    }
                    ?>
                    <tr id="shuoshuo-row-<?php the_ID(); ?>">
                        <td><input type="checkbox" class="shuoshuo-cb" name="ids[]" value="<?php the_ID(); ?>"></td>
                        <td class="shuoshuo-cell-content"><span class="shuoshuo-preview"><?php echo esc_html($preview); ?></span></td>
                        <td class="shuoshuo-cell-date"><?php echo esc_html(get_the_date('Y-m-d H:i')); ?></td>
                        <td>
                            <a href="javascript:void(0)" class="shuoshuo-edit-btn" data-id="<?php the_ID(); ?>"><?php esc_html_e('Quick Edit', 'sakurairo'); ?></a> |
                            <a href="<?php echo esc_url(get_delete_post_link()); ?>" data-confirm="<?php esc_attr_e('Delete this Shuoshuo?', 'sakurairo'); ?>" onclick="return confirm(this.dataset.confirm)"><?php esc_html_e('Delete', 'sakurairo'); ?></a>
                        </td>
                    </tr>
                    <tr id="shuoshuo-edit-<?php the_ID(); ?>" class="shuoshuo-edit-row" style="display:none;">
                        <td colspan="4" style="padding:12px 16px;background:#f9f9f9;">
                            <div style="max-width:700px;">
                                <label style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e('Text', 'sakurairo'); ?></label>
                                <textarea class="shuoshuo-edit-text" rows="3" style="width:100%;font-size:13px;padding:8px;border:1px solid #ddd;border-radius:4px;"><?php echo esc_textarea($text_only); ?></textarea>
                                <div style="margin-top:10px;">
                                    <label style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e('Image URLs', 'sakurairo'); ?></label>
                                    <div class="shuoshuo-edit-img-list">
                                        <?php $img_idx = 0; foreach ($edit_imgs as $url): $img_idx++; ?>
                                        <div style="display:flex;gap:6px;align-items:center;margin-bottom:4px;">
                                            <span class="shuoshuo-img-idx" style="color:#999;font-size:12px;min-width:24px;">#<?php echo (int) $img_idx; ?></span>
                                            <input type="url" class="shuoshuo-edit-img-url" value="<?php echo esc_attr($url); ?>" style="flex:1;padding:5px 8px;border:1px solid #ddd;border-radius:4px;font-size:12px;">
                                            <button type="button" class="button shuoshuo-remove-img">✕</button>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="button" class="button shuoshuo-add-img-btn" data-id="<?php the_ID(); ?>" data-count="<?php echo count($edit_imgs); ?>" style="margin-top:4px;font-size:12px;">＋ <?php esc_html_e('Add Image', 'sakurairo'); ?></button>
                                </div>
                                <div style="display:flex;gap:12px;align-items:center;margin-top:12px;flex-wrap:wrap;">
                                    <div>
                                        <label style="font-weight:600;"><?php esc_html_e('Published', 'sakurairo'); ?></label>
                                        <input type="datetime-local" class="shuoshuo-edit-date" value="<?php echo esc_attr(get_the_date('Y-m-d\TH:i')); ?>" style="padding:6px 8px;border:1px solid #ddd;border-radius:4px;">
                                    </div>
                                    <div style="display:flex;gap:8px;align-items:flex-end;margin-left:auto;">
                                        <button type="button" class="button button-primary shuoshuo-save-btn" data-id="<?php the_ID(); ?>"><?php esc_html_e('Save', 'sakurairo'); ?></button>
                                        <button type="button" class="button shuoshuo-cancel-btn" data-id="<?php the_ID(); ?>"><?php esc_html_e('Cancel', 'sakurairo'); ?></button>
                                        <span class="shuoshuo-save-status" id="shuoshuo-status-<?php the_ID(); ?>" style="font-size:12px;color:#46b450;margin-left:8px;"></span>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; else: ?>
                    <tr><td colspan="4" style="text-align:center;padding:30px;"><?php esc_html_e('No shuoshuo found.', 'sakurairo'); ?> <a href="?page=shuoshuo-quick"><?php esc_html_e('Add New Shuoshuo', 'sakurairo'); ?></a></td></tr>
                <?php endif; wp_reset_postdata(); ?>
                </tbody>
            </table>
            <p style="margin-top:15px;">
                <input type="submit" name="shuoshuo_bulk_delete" class="button" value="<?php esc_attr_e('Delete Selected', 'sakurairo'); ?>" data-confirm="<?php esc_attr_e('Delete the selected Shuoshuo posts?', 'sakurairo'); ?>" onclick="return confirm(this.dataset.confirm)">
            </p>
        </form>
        <?php if ($total_pages > 1): ?>
        <div class="tablenav bottom" style="max-width:900px;">
            <div class="tablenav-pages">
                <?php
                echo paginate_links(array(
                    'base'      => add_query_arg('paged', '%#%'),
                    'format'    => '',
                    'current'   => $paged,
                    'total'     => $total_pages,
                    'prev_text' => '«',
                    'next_text' => '»',
                ));
                ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <script>
    jQuery(function($) {
        $(document).on('click', '.shuoshuo-edit-btn', function() {
            var id = $(this).data('id');
            $('#shuoshuo-row-' + id).hide();
            $('#shuoshuo-edit-' + id).show();
        });
        $(document).on('click', '.shuoshuo-cancel-btn', function() {
            var id = $(this).data('id');
            $('#shuoshuo-edit-' + id).hide();
            $('#shuoshuo-row-' + id).show();
        });
        $(document).on('click', '.shuoshuo-add-img-btn', function() {
            var list = $(this).siblings('.shuoshuo-edit-img-list');
            var cnt = list.find('input').length;
            if (cnt >= 9) { alert(<?php echo wp_json_encode(__('You can add up to 9 images.', 'sakurairo')); ?>); return; }
            var num = cnt + 1;
            list.append('<div style="display:flex;gap:6px;align-items:center;margin-bottom:4px;">' +
                '<span class="shuoshuo-img-idx" style="color:#999;font-size:12px;min-width:24px;">#' + num + '</span>' +
                '<input type="url" class="shuoshuo-edit-img-url" placeholder="https://example.com/img.jpg" style="flex:1;padding:5px 8px;border:1px solid #ddd;border-radius:4px;font-size:12px;">' +
                '<button type="button" class="button shuoshuo-remove-img">✕</button></div>');
            list.find('.shuoshuo-img-idx').each(function(i) { $(this).text('#' + (i+1)); });
        });
        $(document).on('click', '.shuoshuo-remove-img', function() {
            var list = $(this).closest('.shuoshuo-edit-img-list');
            $(this).parent().remove();
            list.find('.shuoshuo-img-idx').each(function(i) { $(this).text('#' + (i+1)); });
        });
        $(document).on('click', '.shuoshuo-save-btn', function() {
            var id = $(this).data('id');
            var btn = $(this);
            var status = $('#shuoshuo-status-' + id);
            var text = $('#shuoshuo-edit-' + id + ' .shuoshuo-edit-text').val();
            var date = $('#shuoshuo-edit-' + id + ' .shuoshuo-edit-date').val();
            var imgs = [];
            $('#shuoshuo-edit-' + id + ' .shuoshuo-edit-img-url').each(function() {
                var v = $(this).val().trim();
                if (v) imgs.push(v);
            });

            var saveLabel = btn.text();
            btn.prop('disabled', true).text(<?php echo wp_json_encode(__('Saving...', 'sakurairo')); ?>);
            status.text('');

            $.post('<?php echo esc_js(admin_url('admin-ajax.php')); ?>', {
                action: 'shuoshuo_inline_save',
                id: id,
                text: text,
                images: imgs,
                date: date,
                _wpnonce: '<?php echo esc_js(wp_create_nonce('shuoshuo_inline_save')); ?>'
            }, function(res) {
                btn.prop('disabled', false).text(saveLabel);
                if (res.success) {
                    status.text('✓ ' + <?php echo wp_json_encode(__('Saved', 'sakurairo')); ?>).css('color', '#46b450');
                    setTimeout(function() {
                        var preview = text.trim();
                        if (preview.length > 100) preview = preview.substring(0, 100) + '...';
                        if (imgs.length) preview += ' [' + <?php echo wp_json_encode(__('Images: %d', 'sakurairo')); ?>.replace('%d', imgs.length) + ']';
                        $('#shuoshuo-row-' + id + ' .shuoshuo-preview').text(preview);
                        var d = new Date(date);
                        var m = d.getMonth() + 1, dy = d.getDate();
                        var h = d.getHours().toString().padStart(2, '0'), mi = d.getMinutes().toString().padStart(2, '0');
                        $('#shuoshuo-row-' + id + ' .shuoshuo-cell-date').text(d.getFullYear() + '-' + m + '-' + dy + ' ' + h + ':' + mi);
                        $('#shuoshuo-edit-' + id).hide();
                        $('#shuoshuo-row-' + id).show();
                    }, 600);
                } else {
                    status.text('✗ ' + <?php echo wp_json_encode(__('Save failed!', 'sakurairo')); ?>).css('color', '#dc3232');
                }
            }).fail(function() {
                btn.prop('disabled', false).text(saveLabel);
                status.text('✗ ' + <?php echo wp_json_encode(__('Network error', 'sakurairo')); ?>).css('color', '#dc3232');
            });
        });
    });
    </script>
    <?php
}

// ========== 前台：归档加载更多 ==========

function shuoshuo_load_more() {
    $paged = isset($_POST['paged']) ? max(1, intval($_POST['paged'])) : 1;
    $current_month = isset($_POST['current_month']) ? sanitize_text_field(wp_unslash($_POST['current_month'])) : '';

    $query = new WP_Query(personal_shuoshuo_archive_args() + array('paged' => $paged));
    $html = '';
    $last_month = $current_month;

    if ($query->have_posts()) {
        ob_start();
        while ($query->have_posts()) {
            $query->the_post();
            $this_year_month = get_the_date(_x('F Y', 'Shuoshuo archive month format', 'sakurairo'));
            $is_new_month = ($this_year_month !== $current_month);
            $current_month = $this_year_month;
            $last_month = $this_year_month;

            $parsed = personal_shuoshuo_parse_content(get_the_content());
            $text_content = $parsed['text_html'];
            $img_urls = $parsed['images'];

            if ($is_new_month) {
                echo '<div class="timeline-month-marker"><span class="timeline-month-label">' . esc_html($this_year_month) . '</span></div>';
            }
            ?>
            <div class="timeline-item" id="shuoshuo-<?php the_ID(); ?>">
                <div class="timeline-content">
                    <div class="timeline-meta">
                        <div class="timeline-avatar">
                            <img src="<?php echo esc_url(get_avatar_url(get_the_author_meta('ID'), array('size' => 36))); ?>" alt="" width="36" height="36">
                        </div>
                        <div>
                            <span class="timeline-author"><?php the_author(); ?></span>
                            <span class="timeline-date"><?php echo esc_html(get_the_time(_x('M j, H:i', 'Shuoshuo timestamp format', 'sakurairo'))); ?></span>
                        </div>
                    </div>
                    <?php if (!empty($text_content)): ?>
                    <div class="timeline-body">
                        <?php echo wp_kses_post($text_content); ?>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($img_urls)): ?>
                    <div class="timeline-images shuoshuo-img-grid-<?php echo (int) min(count($img_urls), 9); ?>">
                        <?php foreach ($img_urls as $url): ?>
                            <div class="timeline-img-item">
                                <img src="<?php echo esc_url($url); ?>" alt="" loading="lazy" onclick="shuoshuoLightbox(this.src)">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php
        }
        $html = ob_get_clean();
    }
    wp_reset_postdata();

    wp_send_json_success(array(
        'html'       => $html,
        'last_month' => $last_month,
    ));
}
add_action('wp_ajax_shuoshuo_load_more', 'shuoshuo_load_more');
add_action('wp_ajax_nopriv_shuoshuo_load_more', 'shuoshuo_load_more');

// ========== 后台：行内保存 ==========

function shuoshuo_inline_save() {
    if (!current_user_can('publish_posts')) {
        wp_send_json_error(__('You do not have permission to do this.', 'sakurairo'));
    }
    check_ajax_referer('shuoshuo_inline_save');

    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $post = get_post($id);
    if (!$post || $post->post_type !== 'shuoshuo' || !current_user_can('edit_post', $id)) {
        wp_send_json_error(__('You do not have permission to do this.', 'sakurairo'));
    }
    $text = isset($_POST['text']) ? wp_kses_post(wp_unslash($_POST['text'])) : '';
    $images = isset($_POST['images']) ? array_map('esc_url_raw', array_filter((array) wp_unslash($_POST['images']))) : array();
    $images = array_slice($images, 0, 9);
    $date = isset($_POST['date']) ? sanitize_text_field(wp_unslash($_POST['date'])) : '';

    $post_data = array(
        'ID'           => $id,
        'post_content' => personal_shuoshuo_build_content($text, $images),
    );
    if (!empty($date)) {
        $ts = strtotime($date);
        if ($ts !== false) {
            $post_data['post_date'] = date('Y-m-d H:i:s', $ts);
        }
    }

    $result = wp_update_post($post_data, true);
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }
    wp_send_json_success();
}
add_action('wp_ajax_shuoshuo_inline_save', 'shuoshuo_inline_save');
