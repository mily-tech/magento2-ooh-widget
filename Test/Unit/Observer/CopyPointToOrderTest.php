<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Mily\OohWidget\Model\PointValidator;
use Mily\OohWidget\Observer\CopyPointToOrder;
use PHPUnit\Framework\TestCase;

class CopyPointToOrderTest extends TestCase
{
    public function testCopiesThePointFromTheQuoteToTheOrder(): void
    {
        $quote = new DataObject(['mily_point_id' => 'BG-1', 'mily_point_carrier' => 'dexpress', 'other' => 'x']);
        $order = new DataObject();

        (new CopyPointToOrder(new PointValidator()))->execute(new Observer(['quote' => $quote, 'order' => $order]));

        $this->assertSame('BG-1', $order->getData('mily_point_id'));
        $this->assertSame('dexpress', $order->getData('mily_point_carrier'));
        $this->assertNull($order->getData('other'));
    }

    public function testLeavesAnOrderWithoutAPointAlone(): void
    {
        $order = new DataObject();

        (new CopyPointToOrder(new PointValidator()))->execute(
            new Observer(['quote' => new DataObject(), 'order' => $order])
        );

        $this->assertSame([], $order->getData());
    }
}
