<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\PreviewData;
use KramKit\AjaxCart\Model\Summary;
use KramKit\AjaxCart\Observer\AddedLine;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

class Purchase
{
    /**
     * @param PreviewData $previews
     * @param Selection $selection
     * @param OrderSpec $spec
     * @param AddedLine $tracker
     * @param ManagerInterface $messages
     * @param Summary $summary
     */
    public function __construct(
        private readonly PreviewData $previews,
        private readonly Selection $selection,
        private readonly OrderSpec $spec,
        private readonly AddedLine $tracker,
        private readonly ManagerInterface $messages,
        private readonly Summary $summary
    ) {
    }

    /**
     * Let the native controller validate, add and save. Match the actual item, including merges.
     *
     * @param Http $request
     * @param callable $proceed
     * @return array
     */
    public function submit(Http $request, callable $proceed): array
    {
        $post = $request->getPostValue();
        if (!$this->selection->matchesRequest($post, $request->getParams())) {
            return ['state' => 'rejected', 'message' => (string)__('Reopen the product and select the options again.')];
        }
        $preview = $this->previews->get((int)$post['product'], false, ($post['qty'] ?? null) === '1') ?? [];
        $order = $this->spec->prepare($preview, $post);
        // The header carries the displayed UTF-8 price encoded by encodeURIComponent.
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
        $seen = rawurldecode((string)$request->getHeader('X-KramKit-Price'));
        $expected = $order['amount'] === null ? $order['price'] : '@' . $order['amount'];
        if ($seen !== $expected) {
            return ['state' => 'price', 'price' => $order['price'], 'amount' => $order['amount']];
        }

        $oldMessage = $this->messages->getMessages()->getLastAddedMessage();
        $this->tracker->watch();
        try {
            $response = $proceed();
        } finally {
            $lines = $this->tracker->take();
        }
        if (!$lines) {
            $message = $this->messages->getMessages()->getLastAddedMessage();
            if ($message && $message !== $oldMessage && in_array(
                $message->getType(),
                [MessageInterface::TYPE_ERROR, MessageInterface::TYPE_NOTICE],
                true
            )) {
                return ['state' => 'rejected', 'message' => $this->summary->plain((string)$message->getText())];
            }
            return ['state' => 'unknown'];
        }
        if (!$response instanceof Response || !$response->getHeader('X-KramKit-Added')
            || count($lines) !== count($order['expected'])
        ) {
            return ['state' => 'unknown'];
        }
        $confirmed = [];
        foreach ($lines as $line) {
            $product = (int)$line->getProductId();
            if (!$line->getId() || $line->getHasError() || !isset($order['expected'][$product])
                || (float)$line->getQty() < $order['expected'][$product]
                || !$this->spec->matches($preview['purchase'], $post, $line)
            ) {
                return ['state' => 'unknown'];
            }
            unset($order['expected'][$product]);
            $confirmed[] = [
                'line' => (int)$line->getId(),
                'product' => $product,
                'qty' => (float)$line->getQty(),
                'variant' => $this->spec->fingerprint($line)
            ];
        }

        $native = json_decode((string)$response->getBody(), true);
        return [
            'state' => 'added',
            'confirmed' => $confirmed,
            'redirect' => $native['backUrl'] ?? null
        ] + $confirmed[0];
    }
}
