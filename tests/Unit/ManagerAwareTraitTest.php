<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\PluginSkeleton\ManagerAwareTrait;
use WonderWp\Component\PluginSkeleton\Tests\Fixtures\TestableManager;

final class ManagerAwareTraitTest extends TestCase
{
    public function testGetManagerWithoutAManagerThrowsALogicException(): void
    {
        $object = new class {
            use ManagerAwareTrait;
        };

        $this->assertFalse($object->hasManager());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageMatches('/' . preg_quote(get_class($object), '/') . '/');
        $object->getManager();
    }

    public function testGetManagerAfterSetManagerReturnsTheSameInstance(): void
    {
        $object = new class {
            use ManagerAwareTrait;
        };

        $manager = new TestableManager(new Container());
        $object->setManager($manager);

        $this->assertTrue($object->hasManager());
        $this->assertSame($manager, $object->getManager());
    }
}
