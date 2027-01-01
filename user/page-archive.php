<?php
/*
  Template Name: Archive Template
*/
get_header();

$show_time = iro_opt('archive_show_time', true);
$show_category = iro_opt('archive_show_category', true);
$years = $show_time || $show_category ? sakurairo_get_archive_years() : [];
$categories = [];
$previews = [];

// 与弹窗共用按时间倒序排列的文章，避免每个分类发起一次查询。
if ($show_category && $years) {
    $categories = get_categories(['hide_empty' => true, 'hierarchical' => false, 'orderby' => 'count', 'order' => 'DESC']);
    foreach ($years as $months) {
        foreach ($months as $posts) {
            foreach ($posts as $item) {
                foreach ($item['categories'] ?? [] as $id) {
                    if (!isset($previews[$id][4])) {
                        $previews[$id][] = $item;
                    }
                }
            }
        }
    }
}

$post_count_label = static function ($count) {
    /* translators: %s: number of published posts in a year or category. */
    return sprintf(_n('%s post', '%s posts', $count, 'sakurairo'), number_format_i18n($count));
};
?>

<style>
.site-content {
    max-width: 900px;
}
.archive-page {
    --archive-text: #36363c;
    --archive-secondary: #62626d;
    --archive-bg: rgba(255,255,255,.88);
    --archive-panel: #fff;
    --archive-line: rgba(45,45,60,.12);
    --archive-muted: rgba(45,45,60,.055);
    --archive-accent: var(--theme-skin-matching, #bd5681);
    --archive-shadow: 0 4px 24px rgba(30,30,45,.065);
    color: var(--archive-text);
    margin: clamp(2rem, 6vw, 4.5rem) auto;
}
body.dark .archive-page {
    --archive-text: #eeeef0;
    --archive-secondary: #bdbdc6;
    --archive-bg: rgba(30,30,34,.92);
    --archive-panel: #222226;
    --archive-line: rgba(255,255,255,.12);
    --archive-muted: rgba(255,255,255,.065);
    --archive-shadow: 0 4px 24px rgba(0,0,0,.22);
    color-scheme: dark;
}
.archive-page .linkss-title {
    text-align: center;
    font-size: 1.875rem;
    font-weight: var(--global-font-weight);
    letter-spacing: 2px;
    margin: 0 0 2.5rem;
}
.archive-page .archive-heading {
    display: flex;
    align-items: center;
    gap: .6rem;
    margin: 0 0 1.25rem;
    font-weight: 650;
    font-size: 1.25rem;
    color: inherit;
}
.archive-heading::before,
.timeline-modal-month-title::before {
    content: '';
    visibility: visible;
    margin: 0;
    flex: none;
    width: .28rem;
    height: 1em;
    background: var(--archive-accent);
    border-radius: 1rem;
}
.archive-page .archive-section + .archive-section {
    margin-top: 3rem;
}
.timeline-root, .category-root {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 235px), 1fr));
    gap: clamp(1rem, 2.5vw, 1.75rem);
}
.category-root {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 310px), 1fr));
}
.archive-page a, .archive-page button {
    color: inherit;
    text-decoration: none;
}
body.dark .archive-page a:hover {
    color: var(--archive-text) !important;
}
.archive-page :is(a, button):focus-visible {
    outline: 3px solid var(--archive-text);
    outline-offset: 3px;
}
.archive-page .timeline-year-card, .archive-page .category-card {
    position: relative;
    display: flex;
    flex-direction: column;
    padding: 1.2rem;
    min-width: 0;
    gap: 1rem;
    border: 1px solid var(--archive-line);
    border-radius: 1.2rem;
    background: var(--archive-bg);
    box-shadow: var(--archive-shadow);
    transition: transform .22s ease, background .22s ease, border-color .22s ease;
}
.archive-page :is(.timeline-year-card, .category-card):is(:hover, :focus-within) {
    background: var(--archive-panel);
    border-color: var(--archive-accent);
    transform: translateY(-3px);
}
.timeline-year-header, .category-header, .timeline-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
}
.timeline-year-number, .archive-page .category-name, .archive-page .timeline-modal-title {
    font: 800 1.45rem/1.35 'Noto Serif SC', serif;
    overflow-wrap: anywhere;
    margin: 0;
    color: inherit;
}
.archive-page .category-name {
    font-size: 1.25rem;
}
.timeline-year-count, .category-count {
    color: var(--archive-secondary);
    font-size: .88rem;
    text-align: right;
    flex-shrink: 0;
}
.timeline-year-calendar {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: .75rem .35rem;
    justify-items: center;
}
.timeline-year-calendar-month {
    display: grid;
    place-items: center;
    width: 2.3rem;
    height: 2.3rem;
    border-radius: 50%;
    background: var(--archive-muted);
    font-size: .92rem;
    color: var(--archive-secondary);
    font-variant-numeric: tabular-nums;
}
.timeline-year-calendar-month.active {
    background: #913b61;
    background: color-mix(in srgb, var(--archive-accent) 65%, #301226);
    color: #fff;
    font-weight: 700;
}
body.dark .timeline-year-calendar-month.active {
    background: #ffc2d8;
    background: color-mix(in srgb, var(--archive-accent) 55%, #fff);
    color: #17171d;
}
.category-card .archive-category-trigger {
    position: absolute;
    inset: 0;
    border-radius: inherit;
    z-index: 1;
}
.category-description {
    color: var(--archive-secondary);
    font-size: .93rem;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
    overflow-wrap: anywhere;
}
.category-posts {
    padding-top: .65rem;
    border-top: 1px dashed var(--archive-line);
}
.category-post-item, .timeline-modal-post-item {
    display: flex;
    align-items: baseline;
    gap: .8rem;
    font-size: .95rem;
}
.category-post-title {
    flex: 1;
    position: relative;
    z-index: 2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    padding: .35rem 0;
}
.category-post-date, .timeline-modal-post-date {
    color: var(--archive-secondary);
    font-size: .8rem;
    flex-shrink: 0;
    font-variant-numeric: tabular-nums;
}
.archive-page .category-post-title:hover,
.archive-page .timeline-modal-post-item:hover .timeline-modal-post-title,
.archive-page .timeline-modal-fallback:hover,
.archive-page .archive-refresh a:hover {
    text-decoration: underline;
    text-decoration-color: var(--archive-accent);
    text-underline-offset: .2em;
}
.archive-page .timeline-modal-mask {
    padding: 0;
    color: var(--archive-text);
    background: rgba(16,13,23,.42);
    height: 100%;
    width: 100%;
    overscroll-behavior: contain;
}
.timeline-modal-mask:not([open]), .timeline-modal-stats-grid[hidden] {
    display: none;
}
.timeline-modal-mask[open] {
    display: grid;
    place-items: center;
}
.timeline-modal-mask::backdrop {
    background: transparent;
}
.timeline-modal {
    display: flex;
    flex-direction: column;
    width: min(92vw, 36rem);
    max-height: 84vh;
    max-height: 84dvh;
    overflow: hidden;
    border-radius: 1.2rem;
    background: var(--archive-panel);
    box-shadow: 0 14px 52px rgba(20,17,29,.22);
}
.timeline-modal-header {
    padding: 1rem 1.35rem;
    border-bottom: 1px solid var(--archive-line);
}
.archive-page .timeline-modal-close {
    display: grid;
    place-items: center;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    font: 1.65rem/1 sans-serif;
    color: inherit;
    background: var(--archive-muted);
    border: 0;
    border-radius: 50%;
    box-shadow: none;
    padding: 0;
}
.archive-page .timeline-modal-close:hover {
    background: var(--archive-line);
}
#timeline-modal-content {
    padding: 1.25rem;
    overflow-y: auto;
    overscroll-behavior: contain;
}
.timeline-modal-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0,1fr));
    gap: .5rem;
    margin: 0;
}
.timeline-modal-statbox {
    padding: .85rem .2rem;
    background: var(--archive-muted);
    text-align: center;
    border-radius: .8rem;
    overflow-wrap: anywhere;
}
.timeline-modal-statbox .stat-label {
    color: var(--archive-secondary);
    font-size: .83rem;
    font-weight: 500;
}
.timeline-modal-statbox .stat-value {
    margin: .15rem 0 0;
    font-size: 1.18rem;
    font-weight: 700;
}
.timeline-modal-month-title {
    display: flex;
    gap: .55rem;
    align-items: center;
    margin: 1.45rem 0 .55rem;
    font-size: 1rem;
    font-weight: 700;
    color: inherit;
}
.timeline-modal-post-item {
    padding: .65rem .5rem;
    border-bottom: 1px solid var(--archive-line);
}
.timeline-modal-post-item:hover {
    background: var(--archive-muted);
}
.timeline-modal-post-title {
    flex: 1;
    overflow-wrap: anywhere;
}
.timeline-modal-fallback, .archive-refresh, .archive-empty {
    display: block;
    text-align: center;
    margin: 1.25rem auto 0;
    font-size: .92rem;
}
.archive-page .timeline-modal-fallback {
    width: fit-content;
    border: 1px solid var(--archive-line);
    border-radius: 2rem;
    padding: .5rem 1rem;
}
.archive-page .archive-refresh {
    color: var(--archive-secondary);
    margin-top: 2rem;
}
@media (max-width: 550px) {
    .timeline-year-calendar {
        grid-template-columns: repeat(6, minmax(0, 1fr));
    }
    .timeline-year-calendar-month {
        width: min(100%, 2.3rem);
        height: auto;
        aspect-ratio: 1;
    }
    .timeline-modal-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .timeline-modal-statbox {
        padding: .6rem;
    }
}
@media (prefers-reduced-motion: reduce) {
    .archive-page :is(.timeline-year-card, .category-card, a, button) {
        transition: none;
    }
    .archive-page :is(.timeline-year-card, .category-card):is(:hover, :focus-within) {
        transform: none;
    }
}
</style>

<main class="archive-page" id="archive-page">
    <?php if (!iro_opt('patternimg') || !get_post_thumbnail_id(get_the_ID())) : ?>
        <h1 class="linkss-title"><?php the_title(); ?></h1>
    <?php endif; ?>

    <?php if ($show_time && $years) : ?>
        <section class="archive-section" aria-labelledby="archive-years">
            <h2 class="archive-heading" id="archive-years"><?php esc_html_e('By year', 'sakurairo'); ?></h2>
            <div class="timeline-root" id="timeline-root">
                <?php foreach ($years as $year => $months) : ?>
                    <a class="timeline-year-card" href="<?php echo esc_url(get_year_link($year)); ?>"
                       data-year="<?php echo esc_attr($year); ?>" data-archive-trigger="<?php echo esc_attr($year); ?>"
                       data-no-pjax aria-haspopup="dialog" aria-expanded="false" aria-controls="timeline-modal-mask">
                        <span class="timeline-year-header">
                            <span class="timeline-year-number"><?php echo esc_html($year); ?></span>
                            <span class="timeline-year-count"><?php echo esc_html($post_count_label(array_sum(array_map('count', $months)))); ?></span>
                        </span>
                        <span class="timeline-year-calendar" aria-hidden="true">
                            <?php for ($i = 1; $i <= 12; $i++) : ?>
                                <span class="timeline-year-calendar-month<?php echo empty($months[$i]) ? '' : ' active'; ?>"><?php echo $i; ?></span>
                            <?php endfor; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($categories) : ?>
        <section class="archive-section" aria-labelledby="archive-categories">
            <h2 class="archive-heading" id="archive-categories"><?php esc_html_e('By category', 'sakurairo'); ?></h2>
            <div class="category-root" id="category-root">
                <?php foreach ($categories as $category) :
                    $id = $category->term_id;
                    $link = get_category_link($id);
                    if (is_wp_error($link)) {
                        continue;
                    }
                    ?>
                    <section class="category-card" data-categoryid="<?php echo esc_attr($id); ?>">
                        <div class="category-header">
                            <h3 class="category-name" id="archive-category-<?php echo esc_attr($id); ?>"><?php echo esc_html($category->name); ?></h3>
                            <span class="category-count"><?php echo esc_html($post_count_label($category->count)); ?></span>
                        </div>
                        <a class="archive-category-trigger" href="<?php echo esc_url($link); ?>"
                           aria-labelledby="archive-category-<?php echo esc_attr($id); ?>" aria-haspopup="dialog" aria-expanded="false"
                           aria-controls="timeline-modal-mask" data-no-pjax data-archive-trigger="<?php echo esc_attr($category->name); ?>"></a>
                        <?php if ($category->description !== '') : ?>
                            <div class="category-description"><?php echo esc_html(wp_strip_all_tags($category->description)); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($previews[$id])) : ?>
                            <div class="category-posts">
                                <?php foreach ($previews[$id] as $item) :
                                    $date = substr($item['post_date'], 0, 10);
                                    ?>
                                    <div class="category-post-item">
                                        <a href="<?php echo esc_url($item['link']); ?>" class="category-post-title"><?php echo esc_html($item['post_title']); ?></a>
                                        <time class="category-post-date" datetime="<?php echo esc_attr($date); ?>"><?php echo esc_html($date); ?></time>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (($show_time && $years) || $categories) : ?>
        <dialog id="timeline-modal-mask" class="timeline-modal-mask" aria-labelledby="timeline-modal-title">
            <div class="timeline-modal">
                <header class="timeline-modal-header">
                    <h2 class="timeline-modal-title" id="timeline-modal-title"></h2>
                    <button type="button" class="timeline-modal-close" id="timeline-modal-close" aria-label="<?php esc_attr_e('Close', 'sakurairo'); ?>" autofocus>×</button>
                </header>
                <div id="timeline-modal-content" data-archiveapi="<?php echo esc_url(rest_url('sakura/v1/archive_info')); ?>"
                     data-loading="<?php esc_attr_e('Loading...', 'sakurairo'); ?>" data-empty="<?php esc_attr_e('No posts to display.', 'sakurairo'); ?>"
                     data-error="<?php esc_attr_e('Unable to load the archive.', 'sakurairo'); ?>">
                    <div role="status"></div>
                    <dl class="timeline-modal-stats-grid" hidden>
                        <?php
                        $stats = [
                            'posts' => _x('Posts', 'archive statistic', 'sakurairo'),
                            'views' => _x('Views', 'archive statistic', 'sakurairo'),
                            'words' => _x('Words', 'archive statistic', 'sakurairo'),
                            'comments' => _x('Comments', 'archive statistic', 'sakurairo'),
                        ];
                        foreach ($stats as $key => $label) : ?>
                            <div class="timeline-modal-statbox">
                                <dt class="stat-label"><?php echo esc_html($label); ?></dt>
                                <dd class="stat-value" data-stat="<?php echo esc_attr($key); ?>"></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                    <div class="timeline-modal-groups"></div>
                    <a class="timeline-modal-fallback"><?php esc_html_e('View all posts', 'sakurairo'); ?></a>
                </div>
            </div>
        </dialog>
    <?php elseif (!$show_time && !$show_category && trim(get_the_content()) !== '') : ?>
        <div class="entry-content"><?php the_content(); ?></div>
    <?php else : ?>
        <p class="archive-empty"><?php esc_html_e('No posts to display.', 'sakurairo'); ?></p>
    <?php endif; ?>

    <?php do_action('personal_archive_page_footer'); ?>
</main>

<?php get_footer(); ?>
