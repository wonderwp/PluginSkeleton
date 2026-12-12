<?php

namespace WonderWp\Component\PluginSkeleton\Controller;

use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\HttpFoundation\Request;
use WonderWp\Component\Notification\AdminNotification;
use WonderWp\Component\PluginSkeleton\Exception\MethodNotFoundException;
use WonderWp\Component\PluginSkeleton\Exception\ServiceNotFoundException;
use WonderWp\Component\PluginSkeleton\ListTable\AbstractListTable;
use WonderWp\Component\PluginSkeleton\ManagerInterface;
use WonderWp\Component\Service\ServiceInterface;

abstract class AbstractPluginBackendController
{
    /** @var ManagerInterface */
    protected $manager;

    /**
     * AbstractPluginBackendController constructor.
     *
     * @param ManagerInterface $manager
     */
    public function __construct(ManagerInterface $manager)
    {
        $this->manager = $manager;
    }

    /**
     * @return string
     */
    public function getRoute()
    {
        // The admin route is always in the URL (links, the GET list form, and the action URL of POST
        // forms): Request::get() mixed query string and POST body, which blurred "GET = display" and
        // is deprecated since symfony/http-foundation 7.4 anyway.
        $query  = Request::getInstance()->query->all();
        $action = $query['action'] ?? null;

        if (is_string($action) && $action !== '' && $action !== '-1') {
            return $action;
        }

        $tabIndex = $query['tab'] ?? 1;
        $tabs     = $this->getTabs();
        if ((is_int($tabIndex) || is_string($tabIndex)) && isset($tabs[$tabIndex]) && is_array($tabs[$tabIndex]) && isset($tabs[$tabIndex]['action'])) {
            return $tabs[$tabIndex]['action'];
        }

        return $this->getDefaultRoute();
    }

    /**
     * @return string
     */
    public function getDefaultRoute()
    {
        return 'default';
    }

    /**
     * @return void
     */
    public function defaultAction()
    {
        $container = Container::getInstance();
        $prefix    = $this->manager->getConfig('prefix');

        $container
            ->offsetGet('wwp.views.baseAdmin')
            ->registerFrags($prefix)
            ->render([
                'title'   => get_admin_page_title(),
                'tabs'    => $this->getTabs(),
                'content' => "This is your admin controller <strong>defaultAction()</strong> method.<br />You should override it in <strong>" . get_called_class() . "</strong> to display your own admin content as explained in the <a href=\"http://wonderwp.net/Creating_a_plugin/Plugin_architecture/Admin_controller\" target='_blank'>Admin Controller documentation</a>",
            ])
        ;
    }

    /**
     * @return void
     */
    public function route()
    {
        try {
            $this->execRoute($this->getRoute());
        } catch (MethodNotFoundException $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf('[wonderwp] unknown admin action on %s', static::class));
            }
            wp_die(esc_html__('Unknown action.'), '', ['response' => 404]);
        }
    }

    /**
     * @param string $action
     *
     * @return void
     */
    public function execRoute($action)
    {
        $action = is_string($action) ? $action : '';
        $method = $this->resolveActionMethod($action);
        if ($method === null) {
            throw new MethodNotFoundException(sprintf('Unknown admin action on %s.', static::class));
        }
        if (!$this->isReadOnlyRequest($action) && !$this->verifyActionNonce($action)) {
            wp_die(esc_html__('The link you followed has expired.'), '', ['response' => 403]);

            return;
        }
        $capability = $this->getActionCapability($action);
        if ($capability !== null && !current_user_can($capability)) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.'), '', ['response' => 403]);

            return;
        }

        $this->{$method}();
    }

    /**
     * "<action>Action" must be a public, non-static method, matched with its exact case (PHP method
     * names are case-insensitive, which would otherwise let "?action=DELETE" bypass a deny list
     * written by a project for "delete").
     */
    protected function resolveActionMethod(string $action): ?string
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*\z/', $action) || !method_exists($this, $action . 'Action')) {
            return null;
        }
        $reflection = new \ReflectionMethod($this, $action . 'Action');
        if (!$reflection->isPublic() || $reflection->isStatic() || $reflection->getName() !== $action . 'Action') {
            return null;
        }

        return $reflection->getName();
    }

    /**
     * Capability required by an action, on top of the menu capability already checked by WordPress
     * before route() runs. Null (default): the menu capability is enough.
     */
    protected function getActionCapability(string $action): ?string
    {
        return null;
    }

    /**
     * Actions that only display something: reachable by a plain GET link without a nonce. Every
     * other action, and every POST, must carry a nonce: getActionUrl() for links, getActionNonceField()
     * for forms, or the list table "bulk-<plural>" nonce for bulk actions.
     *
     * @return string[]
     */
    protected function getReadOnlyActions(): array
    {
        $actions = ['default', 'list', $this->getDefaultRoute()];
        foreach ($this->getTabs() as $tab) {
            if (is_array($tab) && isset($tab['action']) && is_string($tab['action'])) {
                $actions[] = $tab['action'];
            }
        }

        return $actions;
    }

    protected function isReadOnlyRequest(string $action): bool
    {
        // getRealMethod(): an X-HTTP-Method-Override header must not turn a POST into a GET.
        return Request::getInstance()->getRealMethod() === 'GET' && in_array($action, $this->getReadOnlyActions(), true);
    }

    public function getActionNonceName(string $action): string
    {
        return 'wwp_admin_' . $this->manager->getConfig('prefix') . '_' . $action;
    }

    /** Admin URL of an action, nonce included, HTML-escaped (wp_nonce_url): print it as is in an href. */
    public function getActionUrl(string $action, array $args = []): string
    {
        $page = Request::getInstance()->query->all()['page'] ?? '';
        $url  = add_query_arg(urlencode_deep(array_merge(['page' => is_string($page) ? $page : '', 'action' => $action], $args)), admin_url('admin.php'));

        return wp_nonce_url($url, $this->getActionNonceName($action));
    }

    /** Hidden nonce field to print in every form that posts to this controller. */
    public function getActionNonceField(string $action): string
    {
        return wp_nonce_field($this->getActionNonceName($action), '_wpnonce', true, false);
    }

    protected function verifyActionNonce(string $action): bool
    {
        $request = Request::getInstance();
        $nonce   = $request->request->all()['_wpnonce'] ?? $request->query->all()['_wpnonce'] ?? null;
        if (!is_string($nonce) || $nonce === '') {
            return false;
        }

        $accepted = [$this->getActionNonceName($action)];
        try {
            $listTable = $this->getListTableInstance();
        } catch (ServiceNotFoundException $e) {
            $listTable = null;
        }
        if ($listTable instanceof AbstractListTable && array_key_exists($action, $listTable->get_bulk_actions())) {
            $accepted[] = $listTable->getBulkNonceAction();
        }

        foreach ($accepted as $nonceAction) {
            if (wp_verify_nonce($nonce, $nonceAction) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param AbstractListTable $listTableInstance
     */
    public function listAction(?AbstractListTable $listTableInstance = null)
    {
        $container = Container::getInstance();

        if (empty($listTableInstance)) {
            $listTableInstance = $this->manager->getService(ServiceInterface::LIST_TABLE_SERVICE_NAME);
        }

        $listTableInstance = $this->getListTableInstance($listTableInstance);

        $notifications = $this->flashesToNotifications();

        $prefix = $this->manager->getConfig('prefix');
        $container
            ->offsetGet('wwp.views.listAdmin')
            ->registerFrags($prefix)
            ->render([
                'title'             => get_admin_page_title(),
                'tabs'              => $this->getTabs(),
                'listTableInstance' => $listTableInstance,
                'notifications'     => $notifications,
            ])
        ;
    }

    /**
     * @param AbstractListTable|null $listTable
     *
     * @return AbstractListTable
     */
    protected function getListTableInstance(?AbstractListTable $listTable = null)
    {
        if ($listTable === null) {
            $listTable = $this->manager->getService(ServiceInterface::LIST_TABLE_SERVICE_NAME);
        }

        if (!$listTable instanceof AbstractListTable) {
            return null;
        }

        if (empty($listTable->getTextDomain()) && !empty($textDomain = $this->manager->getConfig('textDomain'))) {
            $listTable->setTextDomain($textDomain);
        }

        return $listTable;
    }

    /**
     * @return array
     */
    public function getTabs()
    {
        return [];
    }

    /**
     * @deprecated Never used by the framework: the real access control is the capability given to
     *             add_menu_page() (manager config "plugin.capability"), checked by WordPress itself
     *             before route() runs. Use getActionCapability() for a per-action check on top of it.
     * @return string
     */
    public function getMinCapability()
    {
        _deprecated_function(__METHOD__, '2.0.0', static::class . '::getActionCapability');

        return 'manage_options';
    }

    /**
     * @return string[]
     */
    public function flashesToNotifications()
    {
        try {
            $session = Request::getInstance()->getSession();

            if (!$session->isStarted()) {
                // PHP session already active: Symfony can load it without sending headers.
                if (session_status() === PHP_SESSION_ACTIVE) {
                    // fall through to getFlashBag()
                } elseif (headers_sent()) {
                    // Too late to start a native session (e.g. after admin styles echo).
                    return [];
                } else {
                    $session->start();
                }
            }

            $flashes = $session->getFlashBag()->all();
        } catch (\RuntimeException $e) {
            return [];
        }

        $notifications = [];

        foreach ($flashes as $type => $messages) {
            foreach ($messages as $message) {
                $notification    = new AdminNotification($type, $message);
                $notifications[] = $notification->getMarkup();
            }
        }

        return $notifications;
    }

    /**
     * @return ManagerInterface
     */
    public function getManager()
    {
        return $this->manager;
    }

    /**
     * @param ManagerInterface $manager
     */
    public function setManager($manager)
    {
        $this->manager = $manager;
    }
}
