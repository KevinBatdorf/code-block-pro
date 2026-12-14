<?php

defined('ABSPATH') or die;

// Same rule as isSafeLink() in src/util/links.ts.
function code_block_pro_is_safe_link($link)
{
    // Before WordPress 6.6, get_attribute() leaves entities like &colon; encoded.
    $url = str_replace(["\t", "\n", "\r"], '', html_entity_decode($link, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if (!preg_match('/^[\x00-\x20]*([a-z][a-z0-9+.\-]*):/i', $url, $matches)) {
        return true;
    }
    return in_array(strtolower($matches[1]), array_diff(wp_allowed_protocols(), ['feed']), true);
}

// Posts saved by earlier versions can still hold a javascript: footer link.
add_filter('render_block_kevinbatdorf/code-block-pro', function ($content) {
    if (!is_string($content) || strpos($content, 'cbp-footer-link') === false || !class_exists('WP_HTML_Tag_Processor')) {
        return $content;
    }
    $tags = new WP_HTML_Tag_Processor($content);
    while ($tags->next_tag(['tag_name' => 'a', 'class_name' => 'cbp-footer-link'])) {
        $href = $tags->get_attribute('href');
        if (is_string($href) && !code_block_pro_is_safe_link($href)) {
            $tags->remove_attribute('href');
        }
    }
    return $tags->get_updated_html();
});
