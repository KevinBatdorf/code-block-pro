<?php

/**
 * @var array<string, mixed> $attributes
 * @var string $content
 * @var WP_Block $block
 */

defined('ABSPATH') or die;

if (!isset($attributes['version'])) {
    wp_enqueue_script('kevinbatdorf-code-block-pro-view-script');
    wp_enqueue_style('kevinbatdorf-code-block-pro-style');
    // WordPress drops an attribute of the wrong type, but its value is still in the saved HTML.
    echo code_block_pro_legacy_html($content, (array) ($block->parsed_block['attrs'] ?? [])); // phpcs:ignore -- The saved HTML, as 1.x echoed it.
    return;
}

echo code_block_pro_render_block($attributes); // phpcs:ignore -- Built from escaped parts.
