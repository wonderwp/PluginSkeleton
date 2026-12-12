<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\HttpFoundation\Request;
use WonderWp\Component\PluginSkeleton\Controller\AbstractPluginBackendController;
use WonderWp\Component\PluginSkeleton\ListTable\AbstractListTable;
use WonderWp\Component\PluginSkeleton\Tests\Fixtures\TestableManager;
use WonderWp\Component\Service\ServiceInterface;

final class AdminDispatchTest extends TestCase
{
    protected function setUp(): void
    {
        Container::resetInstance();
        Request::resetInstance();
        $GLOBALS['wwp_test_filters']       = [];
        $GLOBALS['wwp_test_deprecations']  = [];
        unset($GLOBALS['wwp_test_caps']);
    }

    private function makeManager(): TestableManager
    {
        $manager = new TestableManager(new Container());
        $manager->setConfig('prefix', 'demo');

        return $manager;
    }

    private function makeController(TestableManager $manager, array $tabs = []): AbstractPluginBackendController
    {
        return new class ($manager, $tabs) extends AbstractPluginBackendController {
            public array $ran = [];
            private array $tabsFixture;

            public function __construct($manager, array $tabsFixture)
            {
                parent::__construct($manager);
                $this->tabsFixture = $tabsFixture;
            }

            public function getTabs()
            {
                return $this->tabsFixture;
            }

            public function defaultAction()
            {
                $this->ran[] = 'default';
            }

            public function deleteAction()
            {
                $this->ran[] = 'delete';
            }

            public function purgeAction()
            {
                $this->ran[] = 'purge';
            }

            public function overviewAction()
            {
                $this->ran[] = 'overview';
            }
        };
    }

    public function testUnknownActionGives404AndRunsNothing(): void
    {
        $controller = $this->makeController($this->makeManager());
        Request::getInstance()->query->set('action', 'doesNotExist');

        try {
            $controller->route();
            $this->fail('Expected a 404.');
        } catch (\RuntimeException $e) {
            $this->assertSame(404, $e->getCode());
        }
        $this->assertSame([], $controller->ran);
    }

    public function testGetDeleteWithoutNonceIsRejected(): void
    {
        $controller = $this->makeController($this->makeManager());
        Request::getInstance()->query->set('action', 'delete');

        try {
            $controller->route();
            $this->fail('Expected a 403.');
        } catch (\RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }
        $this->assertSame([], $controller->ran);
    }

    public function testGetDeleteWithTheBulkNonceIsAccepted(): void
    {
        $manager = $this->makeManager();
        $manager->addService(ServiceInterface::LIST_TABLE_SERVICE_NAME, new class (['plural' => 'items']) extends AbstractListTable {
            protected function doPrepareItems(array $filters = [], array $orderBy = ['id' => 'DESC'])
            {
            }
        });
        $controller = $this->makeController($manager);

        $request = Request::getInstance();
        $request->query->set('action', 'delete');
        $request->query->set('_wpnonce', wp_create_nonce('bulk-items'));

        $controller->route();

        $this->assertSame(['delete'], $controller->ran);
    }

    public function testGetPurgeWithItsOwnNonceIsAcceptedButAnotherActionsNonceIsRejected(): void
    {
        $manager   = $this->makeManager();
        $controller = $this->makeController($manager);

        $request = Request::getInstance();
        $request->query->set('action', 'purge');
        $request->query->set('_wpnonce', wp_create_nonce('wwp_admin_demo_purge'));
        $controller->route();
        $this->assertSame(['purge'], $controller->ran);

        // Fresh controller/request: nonce of a different action must not validate "purge".
        Container::resetInstance();
        Request::resetInstance();
        $controller = $this->makeController($this->makeManager());
        $request    = Request::getInstance();
        $request->query->set('action', 'purge');
        $request->query->set('_wpnonce', wp_create_nonce('wwp_admin_demo_delete'));

        try {
            $controller->route();
            $this->fail('Expected a 403.');
        } catch (\RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }
        $this->assertSame([], $controller->ran);
    }

    public function testDefaultRouteRunsWithoutANonce(): void
    {
        $controller = $this->makeController($this->makeManager());

        $controller->route(); // no "action" in the request at all -> default route

        $this->assertSame(['default'], $controller->ran);
    }

    public function testTabRouteRunsWithoutANonce(): void
    {
        $controller = $this->makeController($this->makeManager(), [1 => ['action' => 'overview', 'label' => 'Overview']]);
        Request::getInstance()->query->set('tab', 1);

        $controller->route();

        $this->assertSame(['overview'], $controller->ran);
    }

    public function testPostToAReadOnlyActionIsRejectedWithoutANonce(): void
    {
        $manager    = $this->makeManager();
        $controller = $this->makeController($manager, [1 => ['action' => 'overview', 'label' => 'Overview']]);

        $request = Request::getInstance();
        $request->query->set('action', 'overview');
        $request->setRealMethod('POST');

        try {
            $controller->route();
            $this->fail('Expected a 403.');
        } catch (\RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }
        $this->assertSame([], $controller->ran);
    }

    public function testProtectedActionMethodGives404EvenWithACorrectNonce(): void
    {
        $manager    = $this->makeManager();
        $controller = new class ($manager) extends AbstractPluginBackendController {
            public array $ran = [];

            protected function purgeAction()
            {
                $this->ran[] = 'purge';
            }
        };

        $request = Request::getInstance();
        $request->query->set('action', 'purge');
        $request->query->set('_wpnonce', wp_create_nonce('wwp_admin_demo_purge'));

        try {
            $controller->route();
            $this->fail('Expected a 404.');
        } catch (\RuntimeException $e) {
            $this->assertSame(404, $e->getCode());
        }
        $this->assertSame([], $controller->ran);
    }

    public function testActionNameIsCaseSensitive(): void
    {
        $controller = $this->makeController($this->makeManager());
        Request::getInstance()->query->set('action', 'DELETE');

        try {
            $controller->route();
            $this->fail('Expected a 404.');
        } catch (\RuntimeException $e) {
            $this->assertSame(404, $e->getCode());
        }
        $this->assertSame([], $controller->ran);
    }

    public function testActionCapabilityIsCheckedAfterTheNonce(): void
    {
        $manager    = $this->makeManager();
        $controller = new class ($manager) extends AbstractPluginBackendController {
            public array $ran = [];

            public function purgeAction()
            {
                $this->ran[] = 'purge';
            }

            protected function getActionCapability(string $action): ?string
            {
                return $action === 'purge' ? 'manage_options' : null;
            }
        };

        $request = Request::getInstance();
        $request->query->set('action', 'purge');
        $request->query->set('_wpnonce', wp_create_nonce('wwp_admin_demo_purge'));
        $GLOBALS['wwp_test_caps'] = [];

        try {
            $controller->route();
            $this->fail('Expected a 403.');
        } catch (\RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }
        $this->assertSame([], $controller->ran);
    }

    public function testGetMinCapabilityIsDeprecated(): void
    {
        $controller = $this->makeController($this->makeManager());
        $this->assertSame('manage_options', $controller->getMinCapability());
        $this->assertNotEmpty($GLOBALS['wwp_test_deprecations']);
    }

    public function testActionComingOnlyFromThePostBodyIsNotRouted(): void
    {
        // Request::get() mixed query + body: removed. The action must come from the URL.
        $controller = $this->makeController($this->makeManager());
        $request    = Request::getInstance();
        $request->request->set('action', 'delete');

        $this->assertSame('default', $controller->getRoute());
    }

    public function testArrayTabDoesNotCauseAFatalError(): void
    {
        $controller = $this->makeController($this->makeManager(), [1 => ['action' => 'overview']]);
        Request::getInstance()->query->set('tab', ['x']);

        $this->assertSame('default', $controller->getRoute());
    }
}
