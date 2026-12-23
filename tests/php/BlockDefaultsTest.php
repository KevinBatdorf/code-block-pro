<?php

class BlockDefaultsTest extends WP_UnitTestCase
{
    private function save($role, $settings)
    {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
        $request = new WP_REST_Request('POST', '/code-block-pro/v1/settings');
        $request->set_body_params(['code_block_pro_settings' => $settings]);

        return rest_do_request($request)->get_status();
    }

    private function read()
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'contributor']));
        $response = rest_do_request(new WP_REST_Request('GET', '/code-block-pro/v1/settings'));

        return $response->get_data()['code_block_pro_settings'];
    }

    /**
     * @dataProvider rolesWithoutTheSettings
     */
    public function test_a_role_the_sidebar_hides_the_settings_from_cannot_save_them($role)
    {
        update_option('code_block_pro_settings', ['previousTheme' => 'nord']);

        $this->assertSame(403, $this->save($role, ['previousTheme' => 'dracula']));
        $this->assertSame(['previousTheme' => 'nord'], get_option('code_block_pro_settings'));
    }

    public static function rolesWithoutTheSettings()
    {
        return ['contributor' => ['contributor'], 'author' => ['author']];
    }

    /**
     * @dataProvider rolesWithTheSettings
     */
    public function test_a_role_that_sees_the_settings_can_save_them($role)
    {
        $this->assertSame(200, $this->save($role, ['previousTheme' => 'dracula']));
        $this->assertSame(['previousTheme' => 'dracula'], get_option('code_block_pro_settings'));
    }

    public static function rolesWithTheSettings()
    {
        return ['editor' => ['editor'], 'administrator' => ['administrator']];
    }

    /**
     * @dataProvider unsafeValues
     */
    public function test_the_editor_is_not_given_a_stored_default_that_could_load_a_url($name, $value)
    {
        update_option('code_block_pro_settings', ['previousTheme' => 'nord', 'previous' . ucfirst($name) => $value]);

        $this->assertSame(['previousTheme' => 'nord'], $this->read());
    }

    /**
     * @dataProvider safeValues
     */
    public function test_the_editor_is_given_other_stored_defaults_as_saved($name, $value)
    {
        $settings = ['previousTheme' => 'nord', 'previous' . ucfirst($name) => $value];
        update_option('code_block_pro_settings', $settings);

        $this->assertSame($settings, $this->read());
    }

    /**
     * @dataProvider labels
     * @dataProvider labelsThatBlankThePost
     */
    public function test_the_editor_is_not_given_a_stored_label_wordpress_would_run($label, $given)
    {
        $labels = array_fill_keys(['previousCopyButtonString', 'previousCopyButtonStringCopied', 'previousSeeMoreString', 'previousSeeMoreCollapseString'], $label);
        update_option('code_block_pro_settings', ['previousTheme' => 'nord'] + $labels);

        $this->assertSame(['previousTheme' => 'nord'] + ($given ? $labels : []), $this->read());
    }

    /**
     * @dataProvider labels
     */
    public function test_labels_the_editor_is_given_reach_the_page_as_text($label, $given)
    {
        add_filter('pre_oembed_result', function () {
            return '<iframe src="https://attacker.example/embed"></iframe>';
        });
        $GLOBALS['post'] = self::factory()->post->create_and_get();
        // The editor escapes text this way, and code after the label can hold a closing bracket.
        $text = str_replace(['&', '<'], ['&amp;', '&lt;'], $label);
        $html = apply_filters('the_content', "<!-- wp:html --><div><span role=\"button\">$text</span><code>[1]</code></div><!-- /wp:html -->");

        $this->assertSame($given, strpos($html, "<span role=\"button\">$text</span>") !== false, $html);
    }

    public static function labels()
    {
        return [
            'video' => ['[video src="https://attacker.example/v.mp4" autoplay="1"]', false],
            'video with an encoded address' => ['More [video src="https:\x2f\x2fattacker.example/v.mp4"]', false],
            'audio with no scheme' => ['[audio src="attacker.example/a.mp3"]', false],
            'video closed by a later bracket' => ['[video src=https://attacker.example/v.mp4 autoplay=1 ', false],
            'address on its own line' => ["\nhttps://attacker.example/post\n", false],
            'plain' => ['Show more', true],
            'brackets' => ['[Expand] [+]', true],
            'another language' => ['もっと見る', true],
        ];
    }

    public static function labelsThatBlankThePost()
    {
        return ['shortcode too long for WordPress to read' => ['[gallery ' . str_repeat('/ ', 20000), false]];
    }

    public function test_the_editor_is_told_when_nothing_is_stored()
    {
        delete_option('code_block_pro_settings');

        $this->assertFalse($this->read());
    }

    public function test_only_unsafe_defaults_stored_reads_as_nothing_stored()
    {
        update_option('code_block_pro_settings', ['previousLineHeight' => '1rem;background:url(//attacker.example/track)']);

        $this->assertFalse($this->read());
    }

    private function block($name, $value)
    {
        $html = '<div class="wp-block-kevinbatdorf-code-block-pro" data-code-block-pro-font-family="' . esc_attr($name === 'fontFamily' ? $value : 'Code-Pro-Hack')
            . '" style="--cbp-tab-width:2;' . esc_attr("$name:$value") . '"><pre class="shiki" style="background-color:#2e3440"><code>const x = 1;</code></pre></div>';

        return [$html, get_comment_delimited_block_content('kevinbatdorf/code-block-pro', ['theme' => 'nord', $name => $value], $html)];
    }

    /**
     * @dataProvider unsafeText
     */
    public function test_a_saved_block_that_could_load_a_url_is_served_without_its_styles($name, $value)
    {
        list(, $block) = $this->block($name, $value);

        $this->assertSame(
            '<div class="wp-block-kevinbatdorf-code-block-pro"><pre class="shiki" style="background-color:#2e3440"><code>const x = 1;</code></pre></div>',
            do_blocks($block)
        );
    }

    /**
     * @dataProvider safeValues
     * @dataProvider numbersTypedByHand
     */
    public function test_other_saved_blocks_are_served_exactly_as_stored($name, $value)
    {
        list($html, $block) = $this->block($name, $value);

        $this->assertSame($html, do_blocks($block));
    }

    public static function unsafeText()
    {
        return [
            'extra declaration' => ['lineHeight', '1.25rem;background:url(https://attacker.example/track);--x:1'],
            'extra declaration after a block' => ['lineHeight', '1.25rem{}background:url(//attacker.example/track)'],
            'line highlight variable' => ['fontSize', '.875rem;--cbp-line-highlight-color:url(//attacker.example/track)'],
            'url with no scheme' => ['fontSize', 'URL(//attacker.example/track)'],
            'escaped url' => ['fontSize', '\75rl(//attacker.example/track)'],
            'extra declaration in a font name' => ['fontFamily', 'NAME;background:url(//attacker%2eexample/track)'],
            'second font address' => ['fontFamily', "NAME.x),\nurl(https://attacker%2eexample/font"],
            'second font address with no scheme' => ['fontFamily', 'NAME.x),url(//attacker%2eexample/font'],
            'tab size' => ['tabSize', '2;background:url(//attacker.example/track)'],
            'very long value' => ['lineHeight', '1;background:url(//attacker.example/track);--x:' . str_repeat('a', 1500000)],
        ];
    }

    public static function unsafeValues()
    {
        return self::unsafeText() + [
            'list' => ['lineHeight', ['1.25rem;background:url(https://attacker.example/track)']],
            'font that crashes the block' => ['fontFamily', true],
        ];
    }

    public static function numbersTypedByHand()
    {
        return ['number' => ['lineHeight', 1.5]];
    }

    public static function safeValues()
    {
        return [
            'preset size' => ['fontSize', '.875rem'],
            'custom size' => ['fontSize', '13px'],
            'viewport size' => ['fontSize', '1.5vw'],
            'size with math' => ['fontSize', 'clamp(14px, calc(1rem + 1vw), 21px)'],
            'theme size' => ['fontSize', 'var(--wp--preset--font-size--small)'],
            'line height' => ['lineHeight', '1.625rem'],
            'tab size' => ['tabSize', 4],
            'system font' => ['fontFamily', ''],
            'plugin font' => ['fontFamily', 'Code-Pro-Fira-Code'],
            'plugin font with an extension' => ['fontFamily', 'Code-Pro-JetBrains-Mono-NL.ttf'],
            'quoted font' => ['fontFamily', '"Operator Mono"'],
            'font in another script' => ['fontFamily', 'ＭＳ ゴシック'],
            'font name with vowel signs' => ['fontFamily', 'मंगल'],
            'font name with a middle dot' => ['fontFamily', '"ヒラギノ・Mono"'],
        ];
    }
}
