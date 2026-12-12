<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\PluginSkeleton\Controller\AbstractPluginFrontendController;
use WonderWp\Component\PluginSkeleton\Tests\Fixtures\TestableManager;

final class FrontendControllerShortcodeTest extends TestCase
{
    private AbstractPluginFrontendController $controller;

    protected function setUp(): void
    {
        Container::resetInstance();
        $GLOBALS['wwp_test_filters'] = [];

        $manager = new TestableManager(new Container());

        $this->controller = new class ($manager) extends AbstractPluginFrontendController {
            public function listAction(array $attributes = [])
            {
                return 'LIST';
            }

            protected function internalAction(array $attributes = [])
            {
                return 'PROTECTED-RAN';
            }

            private function secretAction(array $attributes = [])
            {
                return 'PRIVATE-RAN';
            }

            public function routeOnlyAction(string $slug)
            {
                return 'ROUTE-' . $slug;
            }
        };
    }

    public function testKnownPublicActionIsCalled(): void
    {
        $this->assertSame('LIST', $this->controller->handleShortCode(['action' => 'list']));
    }

    public function testProtectedMethodFallsBackToDefault(): void
    {
        $this->assertSame('', $this->controller->handleShortCode(['action' => 'internal']));
    }

    public function testPrivateMethodFallsBackToDefault(): void
    {
        $this->assertSame('', $this->controller->handleShortCode(['action' => 'secret']));
    }

    public function testUnknownActionFallsBackToDefault(): void
    {
        $this->assertSame('', $this->controller->handleShortCode(['action' => 'doesNotExist']));
    }

    public function testFilterReturningAnUnknownActionFallsBackToDefaultInsteadOfFatalError(): void
    {
        add_filter('frontendController.handleShortcode.actionName', function () {
            return 'doesNotExist';
        });

        $this->assertSame('', $this->controller->handleShortCode(['action' => 'list']));
    }

    public function testGetShortcodeActionsCanNarrowWhatAShortcodeMayCall(): void
    {
        $controller = new class ($this->controller->getManager()) extends AbstractPluginFrontendController {
            public function listAction(array $attributes = [])
            {
                return 'LIST';
            }

            public function routeOnlyAction(string $slug)
            {
                return 'ROUTE-' . $slug;
            }

            protected function getShortcodeActions(): ?array
            {
                return ['list'];
            }
        };

        $this->assertSame('LIST', $controller->handleShortCode(['action' => 'list']));
        $this->assertSame('', $controller->handleShortCode(['action' => 'routeOnly']));
    }
}
