<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Cart\GroupAdd;
use KramKit\AjaxCart\Model\Cart\OrderSpec;
use KramKit\AjaxCart\Model\Cart\Suggestions;
use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Model\UnitPrice;
use KramKit\AjaxCart\Observer\AddedLine;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Cart;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class GroupAddTest extends TestCase
{
    private const OFFERS = [71 => '€12.00', 72 => '€22.00', 73 => '€32.00'];

    public static function invalidOffers(): array
    {
        return [
            'quick add disabled' => [false, ['offers' => self::OFFERS]],
            'one selection' => [true, ['offers' => [71 => '€12.00']]],
            'four selections' => [true, ['offers' => self::OFFERS + [74 => '€42.00']]],
            'leading zeros' => [true, ['offers' => [71 => '€12.00', '071' => '€12.00']]],
            'invalid ID' => [true, ['offers' => [71 => '€12.00', -72 => '€22.00']]],
            'invalid price field' => [true, ['offers' => [71 => ['€12.00'], 72 => '€22.00']]],
            'invalid UTF-8' => [true, ['offers' => [71 => "\xFF", 72 => '€22.00']]],
            'quantity override' => [true, ['offers' => self::OFFERS, 'qty' => '2']],
            'option override' => [true, ['offers' => self::OFFERS, 'options' => ['1' => 'text']]]
        ];
    }

    #[DataProvider('invalidOffers')]
    public function testRejectsInvalidSelectionsBeforeLookingUpProducts(bool $enabled, array $input): void
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('quickAdd')->willReturn($enabled);
        $suggestions = $this->createMock(Suggestions::class);
        $suggestions->expects(self::never())->method('choices');
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->expects(self::never())->method('getById');

        $this->expectException(LocalizedException::class);
        $this->service($suggestions, $products, settings: $settings)->apply($this->quote(), $input);
    }

    public function testRejectsProductThatLostItsQuickOffer(): void
    {
        $suggestions = $this->createMock(Suggestions::class);
        $suggestions->expects(self::once())->method('choices')->willReturn([
            ['id' => 71, 'offer' => '€12.00'],
            ['id' => 72]
        ]);
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->expects(self::never())->method('getById');

        $this->expectException(LocalizedException::class);
        $this->service($suggestions, $products)->apply($this->quote(), ['offers' => [71 => '€12.00', 72 => '€22.00']]);
    }

    public function testReportsChangedOfferWithoutLoadingProducts(): void
    {
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->expects(self::never())->method('getById');
        $service = $this->service($this->suggestions(), $products);

        self::assertSame(
            ['state' => 'price'],
            $service->apply($this->quote(), ['offers' => [71 => '€11.00', 72 => '€22.00']])
        );
    }

    public function testReportsChangedNativePriceBeforeAdding(): void
    {
        $prices = $this->createStub(UnitPrice::class);
        $prices->method('mayDisplay')->willReturn(true);
        $prices->method('formatted')->willReturn('€12.01');
        $service = $this->service($this->suggestions(), $this->products(), prices: $prices);

        self::assertSame(
            ['state' => 'price'],
            $service->apply($this->quote(), ['offers' => [71 => '€12.00', 72 => '€22.00']])
        );
    }

    public function testAddsExactlyOneUnitPerProductWithOneSaveAndReturnsEveryReceipt(): void
    {
        $line71 = $this->line(71, 1);
        $line72 = $this->line(72, 3);
        $line73 = $this->line(73, 0);
        $lines = [71 => $line71, 72 => $line72, 73 => $line73];
        $quote = $this->quote([$line71, $line72]);
        $tracker = new AddedLine();
        $cart = $this->createMock(Cart::class);
        $requested = [73, 71, 72];
        $cart->expects(self::exactly(3))->method('addProduct')->willReturnCallback(
            function (Product $product, array $request) use ($cart, $tracker, $lines, &$requested) {
                self::assertSame(array_shift($requested), $product->getId());
                self::assertSame(['qty' => 1], $request);
                $line = $lines[$product->getId()];
                $line->setData('qty', $line->getQty() + 1);
                $this->record($tracker, $line);
                return $cart;
            }
        );
        $cart->expects(self::once())->method('save')->willReturnCallback(
            static function () use ($cart, $lines, &$requested) {
                self::assertSame([], $requested);
                foreach ($lines as $id => $line) {
                    $line->setId($id + 100);
                }
                return $cart;
            }
        );

        $service = $this->service($this->suggestions(), $this->products(), $cart, $tracker);
        $confirmed = [
            ['line' => 173, 'product' => 73, 'qty' => 1.0, 'variant' => 'plain'],
            ['line' => 171, 'product' => 71, 'qty' => 2.0, 'variant' => 'plain'],
            ['line' => 172, 'product' => 72, 'qty' => 4.0, 'variant' => 'plain']
        ];
        self::assertSame(
            ['state' => 'added', 'confirmed' => $confirmed] + $confirmed[0],
            $service->apply($quote, [
                'intent' => 'group',
                'form_key' => 'form-key',
                'version' => 'cart-version',
                'offers' => [73 => self::OFFERS[73]] + self::OFFERS
            ])
        );
    }

    public function testRejectsAnAdjustedQuantityBeforeSaving(): void
    {
        $tracker = new AddedLine();
        $cart = $this->createMock(Cart::class);
        $cart->expects(self::exactly(2))->method('addProduct')->willReturnCallback(
            function (Product $product) use ($cart, $tracker) {
                $id = $product->getId();
                $this->record($tracker, $this->line($id, $id === 72 ? 2 : 1));
                return $cart;
            }
        );
        $cart->expects(self::never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->service($this->suggestions(), $this->products(), $cart, $tracker)->apply(
            $this->quote(),
            ['offers' => [71 => '€12.00', 72 => '€22.00']]
        );
    }

    public function testSecondProductRejectionDoesNotSaveFirstProduct(): void
    {
        $tracker = new AddedLine();
        $cart = $this->createMock(Cart::class);
        $cart->expects(self::exactly(2))->method('addProduct')->willReturnCallback(
            function (Product $product) use ($cart, $tracker) {
                if ($product->getId() === 72) {
                    throw new LocalizedException(__('The selected quantity is unavailable.'));
                }
                $this->record($tracker, $this->line(71, 1));
                return $cart;
            }
        );
        $cart->expects(self::never())->method('save');

        try {
            $this->service($this->suggestions(), $this->products(), $cart, $tracker)->apply(
                $this->quote(),
                ['offers' => [71 => '€12.00', 72 => '€22.00']]
            );
            self::fail('The native rejection must propagate out of the quote transaction.');
        } catch (LocalizedException $error) {
            self::assertSame('The selected quantity is unavailable.', $error->getMessage());
            $this->record($tracker, $this->line(71, 1));
            self::assertSame([], $tracker->take());
        }
    }

    public function testPropagatesErrorsRaisedDuringSaveForRollback(): void
    {
        $tracker = new AddedLine();
        $cart = $this->createMock(Cart::class);
        $lines = [71 => $this->line(71, 1), 72 => $this->line(72, 1)];
        $cart->expects(self::exactly(2))->method('addProduct')->willReturnCallback(
            function (Product $product) use ($cart, $tracker, $lines) {
                $this->record($tracker, $lines[$product->getId()]);
                return $cart;
            }
        );
        $cart->expects(self::once())->method('save')->willReturnCallback(static function () use ($cart, $lines) {
            $lines[71]->setId(171);
            $lines[72]->setId(172)->setData('has_error', true);
            return $cart;
        });

        $this->expectException(LocalizedException::class);
        $this->service($this->suggestions(), $this->products(), $cart, $tracker)->apply(
            $this->quote(),
            ['offers' => [71 => '€12.00', 72 => '€22.00']]
        );
    }

    private function suggestions(): Suggestions
    {
        $suggestions = $this->createStub(Suggestions::class);
        $suggestions->method('choices')->willReturn([
            ['id' => 71, 'offer' => self::OFFERS[71]],
            ['id' => 72, 'offer' => self::OFFERS[72]],
            ['id' => 73, 'offer' => self::OFFERS[73]]
        ]);
        return $suggestions;
    }

    private function products(): ProductRepositoryInterface
    {
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturnCallback(function ($id, $editMode, $store) {
            self::assertFalse($editMode);
            self::assertSame(3, $store);
            $product = $this->createStub(Product::class);
            $product->method('getId')->willReturn($id);
            $product->method('getTypeId')->willReturn($id === 72 ? 'virtual' : 'simple');
            $product->method('getOptions')->willReturn([]);
            $product->method('isVisibleInCatalog')->willReturn(true);
            $product->method('isVisibleInSiteVisibility')->willReturn(true);
            return $product;
        });
        return $products;
    }

    private function quote(array $lines = []): Quote
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn(3);
        $quote->method('getAllVisibleItems')->willReturn($lines);
        return $quote;
    }

    private function line(int $id, int $quantity): Item
    {
        $line = (new ReflectionClass(Item::class))->newInstanceWithoutConstructor();
        $line->setData(['product_id' => $id, 'qty' => $quantity]);
        return $line;
    }

    private function record(AddedLine $tracker, Item $line): void
    {
        $tracker->execute(new Observer(['event' => new Event(['items' => [$line]])]));
    }

    private function service(
        Suggestions $suggestions,
        ProductRepositoryInterface $products,
        ?Cart $cart = null,
        ?AddedLine $tracker = null,
        ?UnitPrice $prices = null,
        ?Settings $settings = null
    ): GroupAdd {
        if ($settings === null) {
            $settings = $this->createStub(Settings::class);
            $settings->method('quickAdd')->willReturn(true);
        }
        if ($prices === null) {
            $prices = $this->createStub(UnitPrice::class);
            $prices->method('mayDisplay')->willReturn(true);
            $prices->method('formatted')->willReturnCallback(
                static fn (Product $product) => self::OFFERS[$product->getId()]
            );
        }
        if ($cart === null) {
            $cart = $this->createMock(Cart::class);
            $cart->expects(self::never())->method('addProduct');
            $cart->expects(self::never())->method('save');
        }
        $spec = $this->createStub(OrderSpec::class);
        $spec->method('fingerprint')->willReturn('plain');

        return new GroupAdd($settings, $suggestions, $products, $prices, $cart, $tracker ?? new AddedLine(), $spec);
    }
}
