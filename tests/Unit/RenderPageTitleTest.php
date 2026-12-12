<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class RenderPageTitleTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wwp_test_filters'] = [];
        require_once dirname(__DIR__, 2) . '/init.php';
    }

    public function testDocumentTitleIsEscaped(): void
    {
        $post             = new \stdClass();
        $post->post_title = '</title><script>alert(4)</script>';

        wwp_register_render_block_theme_post_content($post);
        $title = apply_filters('pre_get_document_title', 'ignored-default');

        $this->assertStringNotContainsString('<script>', $title);
        $this->assertStringNotContainsString('</title>', $title);
    }

    public function testPostTitleBlockIsEscaped(): void
    {
        $post             = new \stdClass();
        $post->post_title = '</h1><script>alert(5)</script>';

        wwp_register_render_block_theme_post_content($post);
        $html = apply_filters('pre_render_block', '', ['blockName' => 'core/post-title']);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('</h1><script', $html);
    }

    public function testPostExcerptIsFilteredThroughKses(): void
    {
        $post               = new \stdClass();
        $post->post_excerpt = '<p>fine</p><script>alert(6)</script>';

        wwp_register_render_block_theme_post_content($post);
        $html = apply_filters('pre_render_block', '', ['blockName' => 'core/post-excerpt']);

        $this->assertSame(wp_kses_post($post->post_excerpt), $html);
    }
}
