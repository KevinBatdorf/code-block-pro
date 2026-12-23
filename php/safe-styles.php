<?php

defined('ABSPATH') or die;

// These land in a style attribute, where an extra declaration could load a file from another site.
function code_block_pro_is_safe_style($value)
{
    return is_string($value)
        && preg_match('/^[\w\s.,%()+*\/"\'!\x{80}-\x{10FFFF}-]*$/u', $value)
        && stripos($value, 'url(') === false;
}

// A shortcode or a URL on its own line here would load a file from another site.
function code_block_pro_is_safe_label($value)
{
    // A bracket later in the post can close a shortcode left open here.
    return is_string($value) && preg_match('/[\r\n]|' . get_shortcode_regex() . '/', $value . ']') === 0;
}

function code_block_pro_safe_settings($settings)
{
    $checks = [
        'previousFontSize' => 'code_block_pro_is_safe_style',
        'previousLineHeight' => 'code_block_pro_is_safe_style',
        'previousFontFamily' => 'code_block_pro_is_safe_style',
        'previousTabSize' => 'is_numeric',
        'previousCopyButtonString' => 'code_block_pro_is_safe_label',
        'previousCopyButtonStringCopied' => 'code_block_pro_is_safe_label',
        'previousSeeMoreString' => 'code_block_pro_is_safe_label',
        'previousSeeMoreCollapseString' => 'code_block_pro_is_safe_label',
    ];
    foreach ($checks as $name => $is_safe) {
        if (isset($settings[$name]) && !$is_safe($settings[$name])) {
            unset($settings[$name]);
        }
    }
    // An empty array reaches the editor as a JSON list, which loses every default saved after it.
    return $settings ?: false;
}

// Posts saved by earlier versions can still hold an unsafe value.
add_filter('render_block_kevinbatdorf/code-block-pro', function ($content, $block) {
    $unsafe = array_filter(['fontSize', 'lineHeight', 'fontFamily', 'tabSize'], function ($name) use ($block) {
        $value = $block['attrs'][$name] ?? '';
        return !is_numeric($value) && !code_block_pro_is_safe_style($value);
    });
    if (!$unsafe || !is_string($content)) {
        return $content;
    }
    // WordPress 6.0 and 6.1 have no WP_HTML_Tag_Processor.
    return preg_replace_callback('/<div[^>]*+>/', function ($div) {
        if (strpos($div[0], 'wp-block-kevinbatdorf-code-block-pro') === false) {
            return $div[0];
        }
        return preg_replace('/ (style|data-code-block-pro-font-family)=("[^"]*+"|\'[^\']*+\')/', '', $div[0]);
    }, $content);
}, 10, 2);
