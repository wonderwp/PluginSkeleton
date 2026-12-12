<?php

namespace WonderWp\Component\PluginSkeleton\Controller;

use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\HttpFoundation\Request;
use WonderWp\Component\PluginSkeleton\ManagerInterface;
use function WonderWp\Functions\get_plugin_file;
use WonderWp\Theme\Core\Service\ThemeQueryService;
use WonderWp\Component\PluginSkeleton\Exception\ViewNotFoundException;

abstract class AbstractPluginFrontendController
{
    /** @var Container */
    protected $container;
    /** @var ManagerInterface */
    protected $manager;
    /** @var Request */
    protected $request;

    /**
     * AbstractPluginFrontendController constructor.
     *
     * @param ManagerInterface $manager
     */
    public function __construct(ManagerInterface $manager)
    {
        $this->manager   = $manager;
        $this->container = Container::getInstance();
        $this->request   = Request::getInstance();
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    public function setRequest(Request $request): AbstractPluginFrontendController
    {
        $this->request = $request;
        return $this;
    }

    /**
     * @param array $attributes
     *
     * @return string
     */
    public function handleShortCode(array $attributes = [])
    {
        $requested  = isset($attributes['action']) && is_string($attributes['action']) ? $attributes['action'] : '';
        $actionName = $this->resolveShortcodeAction($requested) ?? 'default';
        $filtered   = apply_filters('frontendController.handleShortcode.actionName', $actionName, $this, $attributes);
        $method     = (is_string($filtered) ? $this->resolveShortcodeAction($filtered) : null) ?? 'default';

        return $this->{$method . 'Action'}($attributes);
    }

    /**
     * Shortcode attributes are written by any user able to edit a post (Contributors included).
     * Only public, non-static "<name>Action" methods are reachable, and getShortcodeActions() can
     * narrow them further (route-only actions, for instance).
     */
    protected function resolveShortcodeAction(string $action): ?string
    {
        if ($action === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_]*\z/', $action)) {
            return null;
        }
        if (!ShortcodeActionVisibility::isPubliclyCallable($this, $action . 'Action')) {
            return null;
        }
        $allowed = $this->getShortcodeActions();
        if ($allowed !== null && !in_array($action, $allowed, true)) {
            return null;
        }

        return $action;
    }

    /**
     * Actions a shortcode may call. Null (default): every public "<name>Action" method.
     * Return an explicit list to keep route-only actions out of shortcodes.
     *
     * @return string[]|null
     */
    protected function getShortcodeActions(): ?array
    {
        return null;
    }

    /**
     * @param array $attributes
     *
     * @return string
     */
    public function defaultAction(array $attributes = [])
    {
        return '';
    }

    /**
     * Render view as a full page.
     *
     * @param string $viewName
     * @param array $params
     *
     * @return \stdClass
     */
    protected function renderPage($viewName, $params, $templateName = null)
    {
        global $wp_query, $post;
        $post             = new \stdClass();
        $title            = $params['title'];

        $post->ID           = $params['post_id'] ?? 0;
        $post->post_title = $title;
        $post->post_name  = !empty($params['post_name']) ? $params['post_name'] : sanitize_title($title);
        $post->post_excerpt = $params['excerpt'] ?? '';
        $post->post_content = $this->renderView($viewName, $params);
        $post->post_author = $params['post_author'] ?? 0;
        $post->post_parent = $params['post_parent'] ?? 0;
        $post->template   = $templateName;

        if (!empty($params['image'])) {
            $post->post_featured_image = $params['image'];
        }
        if(!empty($params['post_type'])){
            $post->post_type = $params['post_type'];
        }
        if (isset($params['metas'])) {
            $post->metas = $params['metas'];
        }

        $wp_query->is_home = false;

        if (!isset($post->metas)) {
            $post->metas = [];
        }

        $wp_query->posts          = [0 => $post];
        $wp_query->queried_object = $post;
        $wp_query->post_count     = 1;

        return apply_filters('wwp.fe_controller.renderPage', $post, $viewName, $params, $templateName);
    }

    /**
     * Renders public/views/<viewName>.php from the plugin root (or its theme override).
     *
     * Security contract: $viewName may come from a shortcode attribute ("vue"), i.e. from any user able
     * to edit a post. locateView() only returns a file confined, by real path, to the plugin's own
     * public/views/ directory (or its theme override); any other candidate yields "" here.
     * $params are extracted as variables, never overwriting $viewFile, $viewName, $params or $this.
     * Views must escape every value they print (esc_html, esc_attr, esc_url).
     *
     * @param string $viewName
     * @param array $params
     *
     * @return string
     */
    public function renderView($viewName, array $params = [])
    {
        $viewContent = '';

        $viewFile = $this->locateView($viewName);

        if ($viewFile !== '' && is_file($viewFile)) {
            ob_start();
            // Spread attributes
            extract($params, EXTR_SKIP);
            include $viewFile;

            $viewContent = ob_get_clean();
        } else {
            throw new ViewNotFoundException(sprintf('View not found in %s.', static::class));
        }

        return apply_filters('wwp.fe_controller.renderView', $viewContent, $viewName, $params);
    }

    public function locateView($viewName)
    {
        $pluginRoot = $this->manager->getConfig('path.root');

        $viewFile = '';

        if (!empty($pluginRoot)) {
            $candidate = get_plugin_file($pluginRoot, DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . $viewName . '.php');
            if (!file_exists($candidate)) {
                $candidate = $pluginRoot . '/public/views/' . $viewName . '.php';
            }

            if ($this->isWithinViewsRoot($candidate, $pluginRoot)) {
                $viewFile = $candidate;
            }
        }

        return $viewFile;
    }

    /**
     * Confines $candidate to the plugin's own public/views/ directory, or its theme override, by real
     * path: rejects "..", stream wrappers (php://...) and anything realpath() cannot resolve. No
     * character whitelist on $viewName: accents, spaces, etc. stay allowed in a view name.
     */
    private function isWithinViewsRoot(string $candidate, string $pluginRoot): bool
    {
        $real = realpath($candidate);
        if ($real === false) {
            return false;
        }

        $frags            = explode(DIRECTORY_SEPARATOR, trim($pluginRoot, DIRECTORY_SEPARATOR));
        $pluginFolderName = end($frags);

        $allowedRoots = [
            realpath($pluginRoot . '/public/views'),
            realpath(get_stylesheet_directory() . '/plugins/' . $pluginFolderName . '/public/views'),
        ];

        foreach ($allowedRoots as $root) {
            if ($root !== false && strncmp($real, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) === 0) {
                return true;
            }
        }

        return false;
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

    /**
     * @param array $attributes
     * @return null
     */
    public function voidAction(array $attributes = [])
    {
        return '';
    }
}
