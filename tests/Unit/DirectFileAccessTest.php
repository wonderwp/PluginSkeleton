<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * SKEL-011: requesting a package .php file directly over HTTP (vendor/ served by the web server)
 * must not run any code or leak the server path. A plain CLI "php <file>" run, with no WordPress
 * and no ABSPATH defined, is the closest a Unit test can get to that without a real web server.
 */
final class DirectFileAccessTest extends TestCase
{
    public function testInitPhpProducesNoOutputAndNoFatalErrorWithoutAbspath(): void
    {
        $file = dirname(__DIR__, 2) . '/init.php';

        exec('php ' . escapeshellarg($file) . ' 2>&1', $output, $exitCode);

        $this->assertSame(0, $exitCode);
        $this->assertSame([], $output);
    }
}
