<?php

class FooterLinkTest extends WP_UnitTestCase
{
    private function footer($href)
    {
        return '<div class="wp-block-kevinbatdorf-code-block-pro"><span style="display:flex">'
            . '<a class="cbp-footer-link" href="' . $href . '" style="color:#f8f8f2">JavaScript</a>'
            . '</span></div>';
    }

    private function render($html)
    {
        return do_blocks('<!-- wp:kevinbatdorf/code-block-pro -->' . $html . '<!-- /wp:kevinbatdorf/code-block-pro -->');
    }

    /**
     * @dataProvider unsafeLinks
     */
    public function test_a_saved_footer_link_with_an_unsafe_scheme_is_served_without_its_href($href)
    {
        $html = $this->render($this->footer($href));

        $this->assertStringNotContainsString('href=', $html);
        $this->assertStringContainsString('>JavaScript</a>', $html);
    }

    public static function unsafeLinks()
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'mixed case after a space' => [' JavaScript:alert(1)'],
            'tab inside the scheme' => ["java\tscript:alert(1)"],
            'encoded first letter' => ['&#106;avascript:alert(1)'],
            'encoded colon' => ['javascript&colon;alert(1)'],
            'feed wrapping javascript' => ['feed:javascript:alert(1)'],
            'vbscript' => ['vbscript:msgbox(1)'],
            'data' => ['data:text/html;base64,PGI+aGk8L2I+'],
        ];
    }

    /**
     * @dataProvider safeLinks
     */
    public function test_other_saved_footer_links_are_served_exactly_as_stored($href)
    {
        $html = $this->footer($href);

        $this->assertSame($html, $this->render($html));
    }

    public static function safeLinks()
    {
        return [
            'https with a query' => ['https://example.com/a?b=1&amp;c=2'],
            'uppercase http' => ['HTTP://EXAMPLE.COM'],
            'mailto' => ['mailto:me@example.com'],
            'root-relative' => ['/docs/page'],
            'relative' => ['docs/page'],
            'anchor' => ['#top'],
            'colon after a slash' => ['/wiki/Special:Search'],
        ];
    }
}
