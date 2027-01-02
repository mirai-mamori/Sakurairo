<?php
/** Google Fonts URLs for the theme and user-configured mirrors. */
defined('ABSPATH') || exit;

function sakurairo_google_fonts_base($api) {
    $host = is_string($api) ? trim($api) : '';
    $host = preg_replace('~^(?:https?:)?//~i', '', rtrim($host, '/'));
    $base = 'https://' . $host;
    if (!preg_match('~^[a-z0-9.-]+(?::[0-9]+)?(?:/[a-z0-9._%-]+)*$~iD', $host)
        || !filter_var($base, FILTER_VALIDATE_URL)) {
        return 'https://fonts.googleapis.com';
    }
    return $base;
}

/** Translate CSS1 lists such as 400,700,400italic into ordered CSS2 tuples. */
function sakurairo_google_font_styles($styles) {
    if (preg_match('/^[a-zA-Z]{4}(?:,[a-zA-Z]{4})*@[0-9.,;-]+$/D', $styles)) {
        return $styles;
    }

    $tuples = [];
    $has_italic = false;
    foreach (explode(',', strtolower($styles)) as $style) {
        $style = strtr($style, ['regular' => '400', 'normal' => '400', 'bold' => '700']);
        if (!preg_match('/^([1-9]00)?(i|italic)?$/D', $style, $m) || $style === '') {
            return null;
        }
        $italic = isset($m[2]);
        $has_italic = $has_italic || $italic;
        $weight = !empty($m[1]) ? $m[1] : '400';
        $tuples[(int) $italic . ',' . $weight] = $weight;
    }
    ksort($tuples, SORT_STRING);
    return $has_italic ? 'ital,wght@' . implode(';', array_keys($tuples)) : 'wght@' . implode(';', $tuples);
}

function sakurairo_google_fonts_urls($base, $extra) {
    $defaults = ['Noto+Serif+SC', 'Noto+Sans+SC', 'Fira+Code'];
    $custom = [];
    foreach (explode('|', is_string($extra) ? $extra : '') as $entry) {
        [$name, $styles] = array_pad(explode(':', urldecode($entry), 2), 2, '');
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if (!preg_match('/^[a-z0-9][a-z0-9 .-]*$/iD', $name)) {
            continue;
        }
        $family = urlencode($name);
        if ($styles !== '') {
            $axes = sakurairo_google_font_styles(preg_replace('/\s+/', '', $styles));
            if ($axes === null) {
                continue;
            }
            $family .= ':' . $axes;
        }
        if (!in_array($family, $defaults, true)) {
            $custom[$family] = $family;
        }
    }

    // One unknown family can invalidate an entire CSS2 request. Keep the theme fonts available.
    $urls = [];
    foreach ([$defaults, $custom] as $families) {
        if ($families) {
            $urls[] = $base . '/css2?family=' . implode('&family=', $families) . '&display=swap';
        }
    }
    return $urls;
}
