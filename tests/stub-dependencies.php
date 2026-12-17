<?php

declare(strict_types=1);

namespace WonderWp\Component\DependencyInjection {
    if (!interface_exists(SingletonInterface::class, false)) {
        interface SingletonInterface
        {
            public static function getInstance();
        }
    }

    if (!trait_exists(SingletonTrait::class, false)) {
        trait SingletonTrait
        {
            protected static $instance;

            public static function getInstance()
            {
                if (null === static::$instance) {
                    static::$instance = static::buildInstance();
                }

                return static::$instance;
            }

            public static function buildInstance()
            {
                return new static();
            }

            public static function resetInstance(): void
            {
                static::$instance = null;
            }
        }
    }

    if (!class_exists(Container::class, false)) {
        class Container implements SingletonInterface, \ArrayAccess
        {
            use SingletonTrait;

            private array $values = [];

            public function offsetExists($offset): bool
            {
                return array_key_exists($offset, $this->values);
            }

            public function offsetGet($offset): mixed
            {
                return $this->values[$offset];
            }

            public function offsetSet($offset, $value): void
            {
                $this->values[$offset] = $value;
            }

            public function offsetUnset($offset): void
            {
                unset($this->values[$offset]);
            }
        }
    }
}

namespace WonderWp\Component\HttpFoundation {
    if (!class_exists(TestParameterBag::class, false)) {
        /** Minimal stand-in for Symfony's ParameterBag: all()/get()/set()/remove() only. */
        class TestParameterBag
        {
            private array $parameters;

            public function __construct(array $parameters = [])
            {
                $this->parameters = $parameters;
            }

            public function all(): array
            {
                return $this->parameters;
            }

            public function get(string $key, $default = null)
            {
                return $this->parameters[$key] ?? $default;
            }

            public function set(string $key, $value): void
            {
                $this->parameters[$key] = $value;
            }

            public function remove(string $key): void
            {
                unset($this->parameters[$key]);
            }
        }
    }

    if (!class_exists(Request::class, false)) {
        class Request
        {
            private static $instance;

            public TestParameterBag $query;
            public TestParameterBag $request;
            private string $realMethod = 'GET';

            public function __construct()
            {
                $this->query   = new TestParameterBag();
                $this->request = new TestParameterBag();
            }

            public static function getInstance()
            {
                if (null === self::$instance) {
                    self::$instance = new self();
                }

                return self::$instance;
            }

            public static function resetInstance(): void
            {
                self::$instance = null;
            }

            public function getRealMethod(): string
            {
                return $this->realMethod;
            }

            public function setRealMethod(string $method): void
            {
                $this->realMethod = $method;
            }

            // No get(): the fixed code reads ->query / ->request directly (SKEL-008). A remaining
            // call to the removed Request::get() API fatals here instead of passing silently.
        }
    }
}

namespace {
    // Unit tests simulate a WordPress-loaded process: they are a legitimate caller of init.php,
    // unlike a direct HTTP request to vendor/ (SKEL-011), which is tested separately, in a real
    // subprocess with no bootstrap loaded (see DirectFileAccessTest).
    if (!defined('ABSPATH')) {
        define('ABSPATH', sys_get_temp_dir() . '/wwp-test-abspath/');
    }

    if (!function_exists('do_action')) {
        function do_action($hook, ...$args)
        {
            $GLOBALS['wwp_test_do_action'][] = ['hook' => $hook, 'args' => $args];
        }
    }

    if (!function_exists('add_filter')) {
        function add_filter($tag, $callback, $priority = 10, $acceptedArgs = 1)
        {
            $GLOBALS['wwp_test_filters'][$tag][] = $callback;
        }
    }

    if (!function_exists('apply_filters')) {
        function apply_filters($tag, $value, ...$args)
        {
            foreach ($GLOBALS['wwp_test_filters'][$tag] ?? [] as $callback) {
                $value = $callback($value, ...$args);
            }

            return $value;
        }
    }

    if (!function_exists('current_user_can')) {
        function current_user_can($capability)
        {
            if (!array_key_exists('wwp_test_caps', $GLOBALS)) {
                return true;
            }

            return in_array($capability, $GLOBALS['wwp_test_caps'], true);
        }
    }

    if (!function_exists('wp_create_nonce')) {
        function wp_create_nonce($action)
        {
            return 'nonce-' . $action;
        }
    }

    if (!function_exists('wp_verify_nonce')) {
        function wp_verify_nonce($nonce, $action)
        {
            return $nonce === wp_create_nonce($action) ? 1 : false;
        }
    }

    if (!function_exists('wp_nonce_url')) {
        function wp_nonce_url($url, $action, $name = '_wpnonce')
        {
            $sep = (strpos($url, '?') === false) ? '?' : '&';

            return $url . $sep . $name . '=' . wp_create_nonce($action);
        }
    }

    if (!function_exists('wp_nonce_field')) {
        function wp_nonce_field($action, $name = '_wpnonce', $referer = true, $echo = true)
        {
            $field = '<input type="hidden" name="' . $name . '" value="' . wp_create_nonce($action) . '" />';
            if ($echo) {
                echo $field;
            }

            return $field;
        }
    }

    if (!function_exists('wp_die')) {
        function wp_die($message = '', $title = '', $args = [])
        {
            throw new \RuntimeException(is_string($message) ? $message : '', (int) ($args['response'] ?? 0));
        }
    }

    if (!function_exists('esc_html')) {
        function esc_html($text)
        {
            return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false);
        }
    }

    if (!function_exists('esc_attr')) {
        function esc_attr($text)
        {
            return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false);
        }
    }

    if (!function_exists('esc_url')) {
        function esc_url($url)
        {
            return htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8', false);
        }
    }

    if (!function_exists('esc_html__')) {
        function esc_html__($text, $domain = 'default')
        {
            return esc_html($text);
        }
    }

    if (!function_exists('esc_html_x')) {
        function esc_html_x($text, $context = '', $domain = 'default')
        {
            return esc_html($text);
        }
    }

    if (!function_exists('esc_attr__')) {
        function esc_attr__($text, $domain = 'default')
        {
            return esc_attr($text);
        }
    }

    if (!function_exists('__')) {
        function __($text, $domain = 'default')
        {
            return $text;
        }
    }

    if (!function_exists('wp_json_encode')) {
        function wp_json_encode($data, $options = 0, $depth = 512)
        {
            return json_encode($data, $options, $depth);
        }
    }

    if (!function_exists('wp_strip_all_tags')) {
        function wp_strip_all_tags($text)
        {
            return trim(strip_tags((string) $text));
        }
    }

    if (!function_exists('wp_kses_post')) {
        function wp_kses_post($text)
        {
            // Rough approximation of core's wp_kses_post(): strips <script> (and its content), keeps
            // other markup, which is enough to exercise the SKEL-005 fix in a Unit test.
            return (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', (string) $text);
        }
    }

    if (!function_exists('get_bloginfo')) {
        function get_bloginfo($show = '')
        {
            return $GLOBALS['wwp_test_bloginfo'][$show] ?? 'Test Site';
        }
    }

    if (!function_exists('sanitize_title')) {
        function sanitize_title($title)
        {
            $slug = strtolower((string) $title);
            $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);

            return trim($slug, '-');
        }
    }

    if (!function_exists('_deprecated_function')) {
        function _deprecated_function($function, $version, $replacement = '')
        {
            $GLOBALS['wwp_test_deprecations'][] = [$function, $version, $replacement];
        }
    }

    if (!function_exists('admin_url')) {
        function admin_url($path = '')
        {
            return 'https://example.test/wp-admin/' . ltrim($path, '/');
        }
    }

    if (!function_exists('urlencode_deep')) {
        function urlencode_deep($value)
        {
            if (is_array($value)) {
                return array_map('urlencode_deep', $value);
            }

            return urlencode((string) $value);
        }
    }

    if (!function_exists('add_query_arg')) {
        function add_query_arg($args, $url)
        {
            $sep = strpos($url, '?') === false ? '?' : '&';

            return $url . $sep . http_build_query($args);
        }
    }

    if (!function_exists('get_admin_page_title')) {
        function get_admin_page_title()
        {
            return 'Test Admin Page';
        }
    }

    if (!function_exists('get_stylesheet_directory')) {
        function get_stylesheet_directory()
        {
            return $GLOBALS['wwp_test_stylesheet_dir'] ?? (sys_get_temp_dir() . '/wwp-test-no-such-theme-' . getmypid());
        }
    }

    if (!class_exists('WP_List_Table')) {
        class WP_List_Table
        {
            protected $_args = [];
            public $items = [];

            public function __construct($args = [])
            {
                $this->_args = array_merge(['plural' => '', 'singular' => '', 'ajax' => false], $args);
            }

            public function get_pagenum()
            {
                return 1;
            }
        }
    }
}
