<?php

namespace WonderWp\Component\PluginSkeleton\Controller;

/**
 * get_class_methods() called from a function outside the class hierarchy only returns its public
 * methods (a PHP scoping rule tied to the caller, not to Reflection): that is what this helper
 * exploits, so it must stay a class with no parent/child relationship to
 * AbstractPluginFrontendController. Used instead of ReflectionMethod because the shortcode
 * dispatcher runs on every front-end page render, unlike the admin dispatcher (SKEL-002/SKEL-006)
 * which only runs once per admin request.
 */
final class ShortcodeActionVisibility
{
    /** @var array<class-string, array<string, true>> */
    private static array $publicMethodsByClass = [];

    public static function isPubliclyCallable(object $controller, string $method): bool
    {
        $class = get_class($controller);
        if (!isset(self::$publicMethodsByClass[$class])) {
            self::$publicMethodsByClass[$class] = array_fill_keys(get_class_methods($class), true);
        }

        return isset(self::$publicMethodsByClass[$class][$method]);
    }
}
