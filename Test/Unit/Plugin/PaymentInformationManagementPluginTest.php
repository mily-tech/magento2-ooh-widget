<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Plugin;

use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\QuotePoint;
use Mily\OohWidget\Plugin\GuestPaymentInformationManagementPlugin;
use Mily\OohWidget\Plugin\PaymentInformationManagementPlugin;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The customer's and the guest's plugin: both hand the point sent with the order to QuotePoint.
 */
#[AllowMockObjectsWithoutExpectations]
class PaymentInformationManagementPluginTest extends TestCase
{
    /** @var QuotePoint&MockObject */
    private QuotePoint $quotePoint;

    protected function setUp(): void
    {
        $this->quotePoint = $this->createMock(QuotePoint::class);
    }

    private function payment(?Point $point): PaymentInterface
    {
        // The unit test framework generates extension interfaces without this module's attributes.
        $extension = new class ($point) {
            public function __construct(private readonly ?Point $point)
            {
            }

            public function getMilyOohPoint(): ?Point
            {
                return $this->point;
            }
        };
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getExtensionAttributes')->willReturn($extension);

        return $payment;
    }

    private function guestPlugin(): GuestPaymentInformationManagementPlugin
    {
        $maskedIds = $this->createMock(MaskedQuoteIdToQuoteIdInterface::class);
        $maskedIds->method('execute')->with('masked-7')->willReturn(7);

        return new GuestPaymentInformationManagementPlugin($this->quotePoint, $maskedIds);
    }

    public function testACustomersOrderBringsItsPoint(): void
    {
        $point = new Point(['id' => 'BG-2']);
        $this->quotePoint->expects($this->once())->method('apply')->with(7, $point);

        $result = (new PaymentInformationManagementPlugin($this->quotePoint))
            ->beforeSavePaymentInformationAndPlaceOrder(
                $this->createStub(PaymentInformationManagementInterface::class),
                '7',
                $this->payment($point)
            );

        $this->assertNull($result);
    }

    public function testAGuestsOrderBringsItsPoint(): void
    {
        $point = new Point(['id' => 'BG-2']);
        $this->quotePoint->expects($this->once())->method('apply')->with(7, $point);

        $result = $this->guestPlugin()->beforeSavePaymentInformationAndPlaceOrder(
            $this->createStub(GuestPaymentInformationManagementInterface::class),
            'masked-7',
            'shopper@example.com',
            $this->payment($point)
        );

        $this->assertNull($result);
    }

    public function testAGuestsOrderWithoutAPointLooksUpNoQuote(): void
    {
        $this->quotePoint->expects($this->never())->method('apply');
        $maskedIds = $this->createMock(MaskedQuoteIdToQuoteIdInterface::class);
        $maskedIds->expects($this->never())->method('execute');

        (new GuestPaymentInformationManagementPlugin($this->quotePoint, $maskedIds))
            ->beforeSavePaymentInformationAndPlaceOrder(
                $this->createStub(GuestPaymentInformationManagementInterface::class),
                'masked-7',
                'shopper@example.com',
                $this->payment(null)
            );
    }
}
