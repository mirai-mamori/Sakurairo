<?php
/**
 * One entry in the search results list.
 *
 * @package Sakurairo
 */

$type = get_post_type();
$types = $args['types'] ?? sakurairo_search_types();
$title = trim(wp_strip_all_tags(get_the_title()));
if ($title === '') {
    $title = $type === 'shuoshuo' ? get_the_author() : __('Untitled', 'sakurairo');
}
$excerpt = wp_html_excerpt(wp_strip_all_tags(get_the_excerpt(), true), 200, '…');
$categories = $type === 'post' ? get_the_category() : [];
?>
<article id="post-<?php the_ID(); ?>" class="iro-hit">
    <a class="iro-hit__link" href="<?php the_permalink(); ?>" rel="bookmark">
        <div class="iro-hit__text">
            <div class="iro-hit__meta">
                <?php if (is_sticky() && iro_opt('sticky_pinned_content', true)) : ?>
                    <span class="iro-hit__pin">
                        <svg viewBox="0 0 16 16" aria-hidden="true" width="14" height="14" fill="currentColor">
                            <path d="m9.8 1 5.2 5.2-1 1-1.4-.2-3.3 3.3.2 2.4-1 1-2.6-2.6L1 15l3.9-4.9-2.6-2.6 1-1 2.4.2L9 3.4 8.8 2z"/>
                        </svg>
                        <?php esc_html_e('Sticky', 'sakurairo'); ?>
                    </span>
                <?php endif; ?>
                <span><?php echo esc_html($types[$type] ?? get_post_type_object($type)->labels->singular_name); ?></span>
                <?php if ($categories) : ?>
                    <span><?php echo esc_html($categories[0]->name); ?></span>
                <?php endif; ?>
                <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date()); ?></time>
            </div>
            <h2 class="iro-hit__title"><?php echo sakurairo_search_highlight($title); ?></h2>
            <?php if ($excerpt !== '') : ?>
                <p class="iro-hit__excerpt"><?php echo sakurairo_search_highlight($excerpt); ?></p>
            <?php endif; ?>
        </div>
        <?php if (has_post_thumbnail()) : ?>
            <?php the_post_thumbnail('medium', ['class' => 'iro-hit__image', 'alt' => '', 'loading' => 'lazy']); ?>
        <?php elseif ($type === 'shuoshuo') : ?>
            <img class="iro-hit__avatar" src="<?php echo esc_url(get_avatar_url(get_the_author_meta('ID'), ['size' => 112])); ?>"
                width="56" height="56" loading="lazy" alt="">
        <?php endif; ?>
    </a>
</article>
