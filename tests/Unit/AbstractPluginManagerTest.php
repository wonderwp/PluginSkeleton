<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\PluginSkeleton\AbstractPluginManager;

final class AbstractPluginManagerTest extends TestCase
{
    private function makeManager(Container $container): AbstractPluginManager
    {
        return new class ('Demo Plugin', '1.0', $container) extends AbstractPluginManager {
            public function __construct($pluginName, $pluginVersion, Container $container)
            {
                $this->pluginName = $pluginName;
                $this->version    = $pluginVersion;
                $this->container  = $container;
                $this->register($container);
            }
        };
    }

    public function testWithoutTheTemplatesKeyNoFragPathIsDeclared(): void
    {
        $container = new Container();
        $this->makeManager($container);

        $this->assertFalse($container->offsetExists('demo-plugin.wwp.path.templates.frags.list'));
    }

    public function testWithTheTemplatesKeyFragPathsAreDeclaredWithoutADoubleSlash(): void
    {
        $container = new Container();
        $container->offsetSet('wwp.path.templates.frags', '/x/frags/');

        $this->makeManager($container);

        $this->assertSame('/x/frags/t_list.php', $container->offsetGet('demo-plugin.wwp.path.templates.frags.list'));
    }
}
