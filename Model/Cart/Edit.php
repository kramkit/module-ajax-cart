<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\Settings;
use Magento\Checkout\Model\Cart;
use Magento\Checkout\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\QuoteIdMutex;

class Edit
{
    /**
     * @param Settings $settings
     * @param Session $session
     * @param Cart $cart
     * @param QuoteIdMutex $mutex
     * @param Snapshot $snapshot
     * @param LineQuantity $quantities
     * @param VariantEdit $variants
     * @param GroupAdd $group
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly Session $session,
        private readonly Cart $cart,
        private readonly QuoteIdMutex $mutex,
        private readonly Snapshot $snapshot,
        private readonly LineQuantity $quantities,
        private readonly VariantEdit $variants,
        private readonly GroupAdd $group
    ) {
    }

    /**
     * The lock key comes from the authenticated checkout session, never from the request.
     *
     * @param string $action
     * @param array $input
     * @return array
     */
    public function apply(string $action, array $input): array
    {
        $id = (int)$this->session->getQuote()->getId();
        $coupon = $this->settings->coupons() && in_array($action, ['apply', 'clear'], true);
        $edit = in_array($action, ['update', 'remove', 'variant'], true) && is_string($input['item'] ?? null)
            && preg_match('/^[1-9][0-9]{0,9}$/D', $input['item']);
        if (!$id || (!$edit && !$coupon && $action !== 'group')) {
            return ['state' => 'conflict'];
        }
        return $this->mutex->execute([$id], fn (): array => $this->change($action, $input));
    }

    /**
     * Reload after locking so another tab's quantity or removed line cannot be overwritten.
     *
     * @param string $action
     * @param array $input
     * @return array
     */
    private function change(string $action, array $input): array
    {
        $quote = $this->snapshot->fresh();
        $current = $this->snapshot->read($quote);
        if (!$current['items'] || $current['version'] !== ($input['version'] ?? null)) {
            return ['state' => 'conflict'];
        }

        $this->session->replaceQuote($quote);
        $this->cart->setQuote($quote);
        if ($action === 'apply' || $action === 'clear') {
            return $this->coupon($action, $input['code'] ?? '');
        }
        if ($action === 'group') {
            return $this->group->apply($quote, $input);
        }
        $itemId = (int)$input['item'];
        $line = array_column($current['items'], null, 'id')[$itemId] ?? null;
        if (!$line) {
            return ['state' => 'conflict'];
        }
        if ($action === 'variant') {
            return !empty($line['selection'])
                ? $this->variants->apply($quote, $line, $input)
                : ['state' => 'conflict'];
        }
        if ($action === 'remove') {
            $this->cart->removeItem($itemId)->save();
            return ['state' => 'removed', 'line' => $itemId];
        }

        $qty = $input['qty'] ?? null;
        if (!$line['editable'] || !is_string($qty) || !preg_match('/^[1-9][0-9]{0,8}$/D', $qty)) {
            throw new LocalizedException(__('Enter a positive whole number or choose Remove.'));
        }
        $this->quantities->validate($line['quantity'], (int)$qty);
        $this->cart->updateItems([$itemId => ['qty' => (int)$qty]]);
        $item = $quote->getItemById($itemId);
        if (!$item || $item->getHasError() || (float)$item->getQty() !== (float)$qty) {
            throw new LocalizedException(__('Check the available quantity and pack size.'));
        }
        $this->cart->save();
        return [
            'state' => 'updated',
            'line' => $itemId,
            'product' => $line['product'],
            'variant' => $line['variant'],
            'qty' => (int)$qty
        ];
    }

    /**
     * Reject invalid coupons inside the quote transaction, preserving any prior promotion.
     *
     * @param string $action
     * @param mixed $input
     * @return array
     */
    private function coupon(string $action, mixed $input): array
    {
        $code = $action === 'clear' ? '' : (is_string($input) ? trim($input) : '');
        if ($action === 'apply' && ($code === '' || mb_strlen($code) > 255)) {
            throw new LocalizedException(__('Enter a valid coupon code.'));
        }
        $quote = $this->cart->getQuote();
        $quote->getShippingAddress()->setCollectShippingRates(true);
        $quote->setCouponCode($code)->setTotalsCollectedFlag(false);
        $this->cart->save();
        if ((string)$quote->getCouponCode() !== $code) {
            throw new LocalizedException(__('This coupon does not apply to the current cart.'));
        }
        return ['state' => $code === '' ? 'cleared' : 'applied', 'couponHash' => hash('sha256', $code)];
    }
}
