<?php
/**
 * Search results.
 *
 * @package Sakurairo
 */

get_header();

global $wp_query;
$search = get_search_query(false);
$types = sakurairo_search_types();
$selected = (array) $wp_query->get('post_type');
$filtered = count($selected) < count($types);
$total = (int) $wp_query->found_posts;
$all_url = get_search_link($search);
?>
<div id="primary" class="content-area iro-search">
    <main id="main" class="site-main" role="main">
        <?php if (!iro_opt('patternimg') || !get_random_bg_url()) : ?>
            <h1 class="iro-search__title"><?php esc_html_e('Search results', 'sakurairo'); ?></h1>
        <?php endif; ?>

        <form class="iro-search__form" method="get" action="<?php echo esc_url(home_url('/')); ?>" role="search">
            <label class="screen-reader-text" for="iro-search-query"><?php esc_html_e('Search', 'sakurairo'); ?></label>
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                <circle cx="10.25" cy="10.25" r="7.25"/><path d="m16 16 5 5"/>
            </svg>
            <input id="iro-search-query" name="s" type="search" value="<?php echo esc_attr($search); ?>"
                placeholder="<?php esc_attr_e('Search...', 'sakurairo'); ?>" required>
            <?php if ($filtered) : ?>
                <input type="hidden" name="content_type" value="<?php echo esc_attr(implode(',', $selected)); ?>">
            <?php endif; ?>
            <button type="submit"><?php esc_html_e('Search', 'sakurairo'); ?></button>
        </form>

        <div class="iro-search__bar">
            <?php if (iro_opt('search_filter') && count($types) > 1) :
                $counts = sakurairo_search_counts($wp_query, array_keys($types));
                ?>
                <nav class="iro-search__types" aria-label="<?php esc_attr_e('Filter results', 'sakurairo'); ?>">
                    <a href="<?php echo esc_url($all_url); ?>" <?php if (!$filtered) echo 'aria-current="page"'; ?>>
                        <?php esc_html_e('All', 'sakurairo'); ?>
                        <span><?php echo esc_html(number_format_i18n(array_sum($counts))); ?></span>
                    </a>
                    <?php foreach ($types as $type => $label) :
                        $active = $filtered && in_array($type, $selected, true);
                        $next = $active ? array_diff($selected, [$type]) : array_merge($filtered ? $selected : [], [$type]);
                        $url = !$next || count($next) === count($types)
                            ? $all_url
                            : add_query_arg('content_type', implode(',', $next), $all_url);
                        ?>
                        <a href="<?php echo esc_url($url); ?>" <?php if ($active) echo 'aria-current="true"'; ?>>
                            <?php echo esc_html($label); ?>
                            <span><?php echo esc_html(number_format_i18n($counts[$type])); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <p class="iro-search__count">
                <?php
                /* translators: %s: Number of matching search results. */
                printf(esc_html(_n('%s result', '%s results', $total, 'sakurairo')), esc_html(number_format_i18n($total)));
                ?>
            </p>
        </div>

        <?php if (have_posts()) : ?>
            <div class="iro-search__list">
                <?php while (have_posts()) :
                    the_post();
                    get_template_part('tpl/content', 'search', ['types' => $types]);
                endwhile; ?>
            </div>
            <?php if ($wp_query->max_num_pages > 1) : ?>
                <nav class="iro-search__pages" aria-label="<?php esc_attr_e('Search results navigation', 'sakurairo'); ?>">
                    <?php
                    echo paginate_links([
                        'mid_size' => 1,
                        'prev_text' => '<span class="screen-reader-text">' . esc_html__('Previous page') . '</span><span aria-hidden="true">←</span>',
                        'next_text' => '<span class="screen-reader-text">' . esc_html__('Next page') . '</span><span aria-hidden="true">→</span>',
                    ]);
                    ?>
                </nav>
            <?php endif; ?>
        <?php else : ?>
            <div class="iro-search__empty">
                <svg width="72" height="58" viewBox="0 0 72 58" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <circle cx="31" cy="25" r="18"/><path d="M44 38 58 52M9 23l-4-1m8-11-4-4m43 8 5-3"/>
                    <path fill="currentColor" stroke="none" d="M23 32c-5-6-1-15 4-16l2 4 3-4c6 7 0 16-9 16zm9 0c2-7 7-8 10-7l-1 3 3 1c-2 5-7 6-12 3z"/>
                </svg>
                <h2><?php esc_html_e('No results found', 'sakurairo'); ?></h2>
                <p><?php esc_html_e('Try another keyword or a shorter phrase.', 'sakurairo'); ?></p>
                <?php if ($filtered) : ?>
                    <a href="<?php echo esc_url($all_url); ?>"><?php esc_html_e('Search all types', 'sakurairo'); ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
</div>
<?php get_footer(); ?>
