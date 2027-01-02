<?php
/** The shared artwork has its own release series, separate from the theme patch version. */
defined('ABSPATH') || exit;

const IRO_VISION_URL = 'https://s.nmxc.ltd/sakurairo_vision/@3.1/';

function sakurairo_vision_base() {
    $base = iro_opt('vision_resource_basepath');
    return is_string($base) && trim($base) !== '' ? trailingslashit(trim($base)) : IRO_VISION_URL;
}

/** Upgrade only exact, shipped defaults. Never rewrite a custom mirror's @version. */
function sakurairo_upgrade_vision_options() {
    if (get_option('sakurairo_vision_defaults') === IRO_VISION_URL) {
        return;
    }

    $current = get_option('iro_options');
    if (is_array($current)) {
        $next = $current;
        $assets = [
            'favicon_link'          => 'basic/favicon.ico',
            'login_logo_img'        => 'series/login_logo.webp',
            'load_in_svg'           => 'basic/puff-load.svg',
            'load_out_svg'          => 'basic/puff-load.svg',
            'load_nextpage_svg'     => 'basic/puff-load.svg',
            'page_lazyload_spinner' => 'basic/puff-load.svg',
            'admin_background'      => 'series/admin_background.webp',
        ];
        foreach (['2.4', '2.5', '2.6', '2.7', '3.0'] as $version) {
            $old = "https://s.nmxc.ltd/sakurairo_vision/@{$version}/";
            if (in_array($current['vision_resource_basepath'] ?? '', [$old, rtrim($old, '/')], true)) {
                $next['vision_resource_basepath'] = IRO_VISION_URL;
            }
            foreach ($assets as $key => $file) {
                if (($current[$key] ?? '') === $old . $file) {
                    $next[$key] = match ($key) {
                        'favicon_link'   => get_theme_file_uri('assets/3.1/favicon.ico'),
                        'login_logo_img' => get_theme_file_uri('assets/3.1/mark.webp'),
                        default          => IRO_VISION_URL . $file,
                    };
                }
            }
            for ($i = 1; $i <= 4; ++$i) {
                $key = 'img' . ($i + 1);
                $file = "background/bg{$i}.png";
                if (($current['reception_background'][$key] ?? '') === $old . $file) {
                    $next['reception_background'][$key] = IRO_VISION_URL . $file;
                }
            }
            foreach ((array) ($current['exhibition'] ?? []) as $index => $item) {
                foreach (['series/exhibition2.webp', 'series/exhibition3.webp'] as $file) {
                    if (($item['img'] ?? '') === $old . $file) {
                        $next['exhibition'][$index]['img'] = IRO_VISION_URL . $file;
                    }
                }
            }
        }
        if ($next !== $current && !update_option('iro_options', $next)) {
            return;
        }
    }
    update_option('sakurairo_vision_defaults', IRO_VISION_URL);
}
