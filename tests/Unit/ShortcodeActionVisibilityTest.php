<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\PluginSkeleton\Controller\ShortcodeActionVisibility;

final class ShortcodeActionVisibilityTest extends TestCase
{
    public function testOnlyPublicMethodsAreCallable(): void
    {
        $controller = new class {
            public function publicAction()
            {
            }

            protected function internalAction()
            {
            }

            private function secretAction()
            {
            }
        };

        $this->assertTrue(ShortcodeActionVisibility::isPubliclyCallable($controller, 'publicAction'));
        $this->assertFalse(ShortcodeActionVisibility::isPubliclyCallable($controller, 'internalAction'));
        $this->assertFalse(ShortcodeActionVisibility::isPubliclyCallable($controller, 'secretAction'));
        $this->assertFalse(ShortcodeActionVisibility::isPubliclyCallable($controller, 'doesNotExistAction'));
    }

    public function testResultIsCachedPerClassAndStillExcludesNonPublicMethods(): void
    {
        $controller = new class {
            public function anAction()
            {
            }

            protected function hiddenAction()
            {
            }
        };

        // Call twice: the second call must hit the static cache and still answer correctly.
        ShortcodeActionVisibility::isPubliclyCallable($controller, 'anAction');
        $this->assertFalse(ShortcodeActionVisibility::isPubliclyCallable($controller, 'hiddenAction'));
        $this->assertTrue(ShortcodeActionVisibility::isPubliclyCallable($controller, 'anAction'));
    }
}
