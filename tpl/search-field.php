<?php
/** Shared query field for the search dialog, mobile menu and results page. */
defined('ABSPATH') || exit;

$variant = $args['variant'];
$input_id = [
    'dialog' => 'search-input',
    'menu' => 'mobile-search-input',
    'results' => 'iro-search-query',
][$variant];
?>
<div class="iro-search-field<?php if ($variant === 'dialog') echo ' search-input'; ?>">
    <label class="screen-reader-text" for="<?php echo esc_attr($input_id); ?>"><?php esc_html_e('Search', 'sakurairo'); ?></label>
    <svg class="search-icon" aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round">
        <circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>
    </svg>
    <input id="<?php echo esc_attr($input_id); ?>" class="<?php echo $variant === 'menu' ? 'search-input' : 'text-input'; ?>"
        name="s" type="search" enterkeyhint="search" required
        value="<?php echo esc_attr($args['query'] ?? ''); ?>"
        placeholder="<?php echo $variant === 'dialog' ? esc_attr__('Want to find something?', 'sakurairo') : esc_attr__('Search...', 'sakurairo'); ?>"
        <?php if ($variant === 'dialog') echo 'autocomplete="off" autofocus'; ?>>
    <button class="search-submit" type="submit" aria-label="<?php esc_attr_e('Submit Search', 'sakurairo'); ?>">
        <?php if ($variant === 'results') : ?>
            <?php esc_html_e('Search', 'sakurairo'); ?>
        <?php else : ?>
            <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 12h16m-7-7 7 7-7 7"/>
            </svg>
        <?php endif; ?>
    </button>
</div>
