<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\PluginSkeleton\Controller\AbstractPluginFrontendController;
use WonderWp\Component\PluginSkeleton\Exception\ViewNotFoundException;
use WonderWp\Component\PluginSkeleton\Tests\Fixtures\TestableManager;

final class FrontendControllerViewTest extends TestCase
{
    private string $pluginRoot;
    private AbstractPluginFrontendController $controller;

    protected function setUp(): void
    {
        Container::resetInstance();
        $GLOBALS['wwp_test_filters'] = [];
        $GLOBALS['wwp_test_stylesheet_dir'] = sys_get_temp_dir() . '/wwp-test-no-such-theme-' . getmypid();

        $this->pluginRoot = sys_get_temp_dir() . '/wwp-view-test-' . uniqid('', true);
        mkdir($this->pluginRoot . '/public/views/cards', 0777, true);
        file_put_contents($this->pluginRoot . '/public/views/list.php', '<?php echo "LIST";');
        file_put_contents($this->pluginRoot . '/public/views/cards/compact.php', '<?php echo "COMPACT";');
        file_put_contents(sys_get_temp_dir() . '/wwp-view-test-outside.php', '<?php echo "OUTSIDE";');

        $manager = new TestableManager(new Container());
        $manager->setConfig('path.root', $this->pluginRoot);

        $this->controller = new class ($manager) extends AbstractPluginFrontendController {
        };
    }

    protected function tearDown(): void
    {
        foreach (array_reverse(glob($this->pluginRoot . '/public/views/*') ?: []) as $file) {
            @unlink($file);
        }
        @rmdir($this->pluginRoot . '/public/views/cards');
        @rmdir($this->pluginRoot . '/public/views');
        @rmdir($this->pluginRoot . '/public');
        @rmdir($this->pluginRoot);
        @unlink(sys_get_temp_dir() . '/wwp-view-test-outside.php');
    }

    public function testLocateViewRejectsTraversalOutOfTheViewsDirectory(): void
    {
        $this->assertSame('', $this->controller->locateView('../../../wwp-view-test-outside'));
    }

    public function testRenderViewRejectsTraversalOutOfTheViewsDirectory(): void
    {
        $this->expectException(ViewNotFoundException::class);
        $this->controller->renderView('../../../wwp-view-test-outside');
    }

    public function testRenderViewRejectedMessageDoesNotLeakThePath(): void
    {
        try {
            $this->controller->renderView('../../../wwp-view-test-outside');
            $this->fail('Expected ViewNotFoundException.');
        } catch (ViewNotFoundException $e) {
            $this->assertStringNotContainsString($this->pluginRoot, $e->getMessage());
            $this->assertStringNotContainsString('wwp-view-test-outside', $e->getMessage());
        }
    }

    public function testLocateViewRejectsAStreamWrapper(): void
    {
        $this->assertSame('', $this->controller->locateView('php://filter/resource=/etc/passwd'));
    }

    public function testRenderViewAcceptsAPlainViewName(): void
    {
        $this->assertSame('LIST', $this->controller->renderView('list'));
    }

    public function testRenderViewAcceptsASubdirectory(): void
    {
        $this->assertSame('COMPACT', $this->controller->renderView('cards/compact'));
    }

    public function testExtractDoesNotLetParamsOverwriteTheResolvedViewFile(): void
    {
        // Without EXTR_SKIP, a "viewFile" param would replace the local variable used by include.
        $this->assertSame('LIST', $this->controller->renderView('list', [
            'viewFile' => sys_get_temp_dir() . '/wwp-view-test-outside.php',
        ]));
    }
}
