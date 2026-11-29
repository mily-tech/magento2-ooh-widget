<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Plugin;

use Magento\Framework\View\Element\AbstractBlock;
use Mily\OohWidget\Plugin\EmailItemsPlugin;
use PHPUnit\Framework\TestCase;

class EmailItemsPluginTest extends TestCase
{
    public function testAppendsThePointBlockToTheItems(): void
    {
        $items = $this->createMock(AbstractBlock::class);
        $items->expects($this->once())->method('getChildHtml')->with('mily_ooh_pickup_point')
            ->willReturn('<p>Pickup point</p>');

        $this->assertSame(
            '<table>items</table><p>Pickup point</p>',
            (new EmailItemsPlugin())->afterToHtml($items, '<table>items</table>')
        );
    }
}
