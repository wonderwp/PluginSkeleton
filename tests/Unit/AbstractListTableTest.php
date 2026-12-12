<?php

declare(strict_types=1);

namespace WonderWp\Component\PluginSkeleton\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\HttpFoundation\Request;
use WonderWp\Component\PluginSkeleton\ListTable\AbstractListTable;

final class AbstractListTableTest extends TestCase
{
    protected function setUp(): void
    {
        Request::resetInstance();
    }

    private function makeTable(array $args = ['plural' => 'items']): AbstractListTable
    {
        return new class ($args) extends AbstractListTable {
            protected function doPrepareItems(array $filters = [], array $orderBy = ['id' => 'DESC'])
            {
            }
        };
    }

    public function testColumnDefaultEscapesAStringValue(): void
    {
        $table = $this->makeTable();

        ob_start();
        $table->column_default(['name' => '<script>alert(1)</script>'], 'name');
        $output = ob_get_clean();

        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $output);
    }

    public function testColumnDefaultEscapesAnArrayValue(): void
    {
        $table = $this->makeTable();

        ob_start();
        $table->column_default(['data' => ['x' => '</td><img src=x onerror=alert(2)>']], 'data');
        $output = ob_get_clean();

        $this->assertStringNotContainsString('</td>', $output);
        $this->assertStringNotContainsString('<img', $output);
    }

    public function testColumnDefaultFormatsADateTime(): void
    {
        $table = $this->makeTable();

        ob_start();
        $table->column_default(['when' => new \DateTime('2026-11-04 10:00')], 'when');
        $output = ob_get_clean();

        $this->assertSame('04/11/2026 10:00', $output);
    }

    public function testGetBulkNonceActionMatchesThePluralArg(): void
    {
        $table = $this->makeTable(['plural' => 'items']);

        $this->assertSame('bulk-items', $table->getBulkNonceAction());
    }

    public function testExtraTablenavReadsThePageFromTheQueryOnly(): void
    {
        // Request::get() is deprecated since symfony/http-foundation 7.4 and is removed in 8.0;
        // the "page" param must come from $request->query, never from the removed Request::get().
        Request::getInstance()->query->set('page', 'wwp-demo');

        $table = $this->makeTable();

        ob_start();
        $table->extra_tablenav('top', true);
        $output = ob_get_clean();

        $this->assertStringContainsString('wwp-demo', $output);
    }
}
