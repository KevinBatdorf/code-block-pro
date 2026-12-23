<?php

class RenderTest extends WP_UnitTestCase
{
    public const NAME = 'kevinbatdorf/code-block-pro';
    public const SCRIPT = 'kevinbatdorf-code-block-pro-view-script';
    public const STYLE = 'kevinbatdorf-code-block-pro-style';

    public function tear_down()
    {
        wp_dequeue_script(self::SCRIPT);
        wp_dequeue_style(self::STYLE);
        parent::tear_down();
    }

    public static function fixtures()
    {
        $cases = [];
        foreach (glob(dirname(__DIR__) . '/fixtures/blocks/[0-9]*.html') as $file) {
            $cases[basename($file, '.html')] = [$file];
        }

        return $cases;
    }

    private function storedBlocks($file)
    {
        return array_values(array_filter(
            parse_blocks(file_get_contents($file)),
            function ($block) {
                return $block['blockName'] === self::NAME;
            }
        ));
    }

    private function storedBlock($slug)
    {
        return $this->storedBlocks(dirname(__DIR__) . "/fixtures/blocks/$slug.html")[0];
    }

    private function v2Block($code)
    {
        $attributes = serialize_block_attributes(['version' => 2, 'panes' => [['language' => 'html', 'code' => strtr($code, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;'])]]]);

        return parse_blocks('<!-- wp:' . self::NAME . ' ' . $attributes . ' /-->')[0];
    }

    public function test_the_block_renders_on_the_server()
    {
        $type = WP_Block_Type_Registry::get_instance()->get_registered(self::NAME);

        $this->assertNotNull($type);
        $this->assertTrue($type->is_dynamic());
    }

    public function test_the_block_loads_no_1x_asset_for_every_render()
    {
        $type = WP_Block_Type_Registry::get_instance()->get_registered(self::NAME);
        $handles = array_merge($type->style_handles, $type->view_style_handles, $type->script_handles, $type->view_script_handles);

        $this->assertNotContains(self::STYLE, $handles);
        $this->assertNotContains(self::SCRIPT, $handles);
    }

    public function test_the_1x_stylesheet_loads_up_front_where_block_stylesheets_do()
    {
        add_filter('should_load_block_assets_on_demand', '__return_false');

        wp_enqueue_registered_block_scripts_and_styles();

        $this->assertTrue(wp_style_is(self::STYLE, 'enqueued'));
    }

    public function test_the_1x_stylesheet_waits_for_a_1x_block_where_block_stylesheets_load_on_demand()
    {
        add_filter('should_load_block_assets_on_demand', '__return_true');

        wp_enqueue_registered_block_scripts_and_styles();

        $this->assertFalse(wp_style_is(self::STYLE, 'enqueued'));
    }

    /**
     * @dataProvider fixtures
     */
    public function test_a_stored_block_renders_its_saved_html_byte_for_byte($file)
    {
        $blocks = $this->storedBlocks($file);

        $this->assertNotEmpty($blocks);
        foreach ($blocks as $block) {
            $this->assertSame($block['innerHTML'], render_block($block));
        }
    }

    public function test_align_and_anchor_set_in_the_editor_reach_a_stored_blocks_saved_html()
    {
        $wrapper = function ($block, $attributes) {
            $block['attrs'] = $attributes + $block['attrs'];
            $tags = new WP_HTML_Tag_Processor(render_block($block));
            $tags->next_tag();

            return [$tags->get_attribute('class'), $tags->get_attribute('id')];
        };
        $wide = $this->storedBlock('32-align-wide');
        $bare = $this->storedBlock('01-bare');

        $this->assertSame(['wp-block-kevinbatdorf-code-block-pro alignfull', null], $wrapper($wide, ['align' => 'full']));
        $this->assertSame(['wp-block-kevinbatdorf-code-block-pro', null], $wrapper(array_merge($wide, ['attrs' => array_diff_key($wide['attrs'], ['align' => 1])]), []));
        $this->assertSame(['wp-block-kevinbatdorf-code-block-pro alignwide', 'setup'], $wrapper($bare, ['align' => 'wide', 'anchor' => 'setup']));
        // Only what the block supports, so a stored class can't be swapped for an arbitrary one.
        $this->assertSame(['wp-block-kevinbatdorf-code-block-pro', null], $wrapper($bare, ['align' => 'evil" onload="x']));
        $this->assertSame('wp-block-kevinbatdorf-code-block-pro', $wrapper($bare, ['anchor' => ''])[0]);

        // Unchanged settings leave the saved HTML byte for byte.
        $this->assertSame($wide['innerHTML'], render_block($wide));
    }

    /**
     * @dataProvider unsafeStyles
     */
    public function test_a_stored_block_that_could_load_a_url_is_served_without_its_styles($name, $value)
    {
        $html = render_block($this->storedWith($name, $value));

        $this->assertStringNotContainsString('attacker', $html);
        $this->assertStringContainsString('<code>const x = 1;</code>', $html);
    }

    public static function unsafeStyles()
    {
        return [
            'extra declaration' => ['lineHeight', '1.25rem;background:url(https://attacker.example/track);--x:1'],
            'line highlight variable' => ['fontSize', '.875rem;--cbp-line-highlight-color:url(//attacker.example/track)'],
            'escaped url' => ['fontSize', '1rem;background:\75rl(//attacker.example/track)'],
            'second font address' => ['fontFamily', "NAME.x),\nurl(https://attacker%2eexample/font"],
            'tab size' => ['tabSize', '2;background:url(//attacker.example/track)'],
            'list' => ['lineHeight', ['1.25rem;background:url(https://attacker.example/track)']],
        ];
    }

    /**
     * @dataProvider ordinaryStyles
     */
    public function test_a_stored_block_with_ordinary_styles_is_served_byte_for_byte($name, $value)
    {
        $block = $this->storedWith($name, $value);

        $this->assertSame($block['innerHTML'], render_block($block));
    }

    public static function ordinaryStyles()
    {
        return [
            'size with math' => ['fontSize', 'clamp(14px, calc(1rem + 1vw), 21px)'],
            'system font' => ['fontFamily', ''],
            'plugin font with an extension' => ['fontFamily', 'Code-Pro-JetBrains-Mono-NL.ttf'],
            'quoted font' => ['fontFamily', '"Operator Mono"'],
            'font in another script' => ['fontFamily', 'ＭＳ ゴシック'],
            'font name with vowel signs' => ['fontFamily', 'मंगल'],
            'font name with a middle dot' => ['fontFamily', '"ヒラギノ・Mono"'],
        ];
    }

    private function storedWith($name, $value)
    {
        $css = is_array($value) ? implode(',', $value) : $value;
        $html = '<div class="wp-block-kevinbatdorf-code-block-pro" data-code-block-pro-font-family="' . esc_attr($name === 'fontFamily' ? $css : 'Code-Pro-Hack')
            . '" style="' . esc_attr("$name:$css") . '"><pre class="shiki"><code>const x = 1;</code></pre></div>';

        return parse_blocks(get_comment_delimited_block_content(self::NAME, ['theme' => 'nord', $name => $value], $html))[0];
    }

    /**
     * @dataProvider footerLinks
     */
    public function test_a_stored_footer_link_keeps_its_address_only_when_it_is_safe($href, $kept)
    {
        $html = '<div class="wp-block-kevinbatdorf-code-block-pro"><a class="cbp-footer-link" href="' . $href . '">Docs</a></div>';
        $served = render_block(parse_blocks('<!-- wp:' . self::NAME . ' {"theme":"nord"} -->' . $html . '<!-- /wp:' . self::NAME . ' -->')[0]);

        $this->assertSame($kept, $served === $html);
        $this->assertSame($kept, str_contains($served, 'href='));
        $this->assertStringContainsString('>Docs</a>', $served);
    }

    public static function footerLinks()
    {
        return [
            'https with a query' => ['https://example.com/a?b=1&amp;c=2', true],
            'mailto' => ['mailto:me@example.com', true],
            'relative' => ['docs/page', true],
            'anchor' => ['#top', true],
            'colon after a slash' => ['/wiki/Special:Search', true],
            'javascript' => ['javascript:alert(1)', false],
            'mixed case after a space' => [' JavaScript:alert(1)', false],
            'tab inside the scheme' => ["java\tscript:alert(1)", false],
            'encoded first letter' => ['&#106;avascript:alert(1)', false],
            'encoded colon' => ['javascript&colon;alert(1)', false],
            'feed wrapping javascript' => ['feed:javascript:alert(1)', false],
            'data' => ['data:text/html;base64,PGI+aGk8L2I+', false],
        ];
    }

    public function test_a_stored_block_is_cleaned_when_other_markup_comes_before_it()
    {
        $value = '1rem;background:url(https://attacker.example/track)';
        $html = '<p>Note</p><div class="wp-block-kevinbatdorf-code-block-pro" style="line-height:' . $value . '"><a class="cbp-footer-link" href="javascript:alert(1)">Docs</a></div>';
        $served = do_blocks(get_comment_delimited_block_content(self::NAME, ['theme' => 'nord', 'lineHeight' => $value], $html));

        $this->assertSame('<p>Note</p><div class="wp-block-kevinbatdorf-code-block-pro" ><a class="cbp-footer-link" >Docs</a></div>', $served);
    }

    public function test_a_stored_block_with_broken_settings_is_served_as_saved()
    {
        $html = '<div class="wp-block-kevinbatdorf-code-block-pro"><pre class="shiki"><code>const x = 1;</code></pre></div>';

        $this->assertSame($html, do_blocks('<!-- wp:' . self::NAME . ' {"theme":} -->' . $html . '<!-- /wp:' . self::NAME . ' -->'));
    }

    public function test_a_stored_block_rendered_without_a_settings_key_is_served_as_saved()
    {
        $html = '<div class="wp-block-kevinbatdorf-code-block-pro"><pre class="shiki"><code>const x = 1;</code></pre></div>';

        $this->assertSame($html, render_block(['blockName' => self::NAME, 'innerBlocks' => [], 'innerHTML' => $html, 'innerContent' => [$html]]));
    }

    public function test_a_stored_block_loads_the_1x_front_end_from_its_1x_paths()
    {
        render_block($this->storedBlock('01-bare'));

        $this->assertTrue(wp_script_is(self::SCRIPT, 'enqueued'));
        $this->assertTrue(wp_style_is(self::STYLE, 'enqueued'));
        $this->assertStringEndsWith('/build/front/front.js', wp_scripts()->registered[self::SCRIPT]->src);
        $this->assertStringEndsWith('/build/style-index.css', wp_styles()->registered[self::STYLE]->src);
    }

    public function test_the_1x_front_script_is_told_where_the_plugin_is()
    {
        $after = implode("\n", wp_scripts()->get_data(self::SCRIPT, 'after') ?: []);
        $url = esc_url_raw(plugin_dir_url(dirname(__DIR__, 2) . '/code-block-pro.php'));

        $this->assertStringContainsString('window.codeBlockPro = ' . wp_json_encode(['pluginUrl' => $url]), $after);
    }

    public function test_rendering_a_stored_block_writes_nothing()
    {
        $writes = [];
        add_filter('query', function ($query) use (&$writes) {
            if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $query)) {
                $writes[] = $query;
            }

            return $query;
        });

        render_block($this->storedBlock('06-long-file'));

        $this->assertSame([], $writes);
    }

    public function test_a_2x_block_loads_none_of_the_1x_front_end()
    {
        render_block($this->v2Block('const a = 1;'));

        $this->assertFalse(wp_script_is(self::SCRIPT, 'enqueued'));
        $this->assertFalse(wp_style_is(self::STYLE, 'enqueued'));
    }

    public function test_a_2x_block_renders_its_code_as_inert_text()
    {
        $html = render_block($this->v2Block('<b>bold</b> &amp; [gallery]'));

        $this->assertSame('<b>bold</b> &amp; [gallery]', trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $this->assertSame($html, do_shortcode($html));
    }
}
