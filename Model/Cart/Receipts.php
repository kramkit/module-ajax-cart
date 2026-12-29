<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use Magento\Checkout\Model\Session;

class Receipts
{
    private const KEY = 'kramkit_quickview_receipts';
    private const LIMIT = 12;

    /**
     * @param Session $session
     */
    public function __construct(private readonly Session $session)
    {
    }

    /**
     * Keep a bounded set of short-lived operation outcomes within this checkout session.
     *
     * @param string $token
     * @param array $outcome
     * @return void
     */
    public function remember(string $token, array $outcome): void
    {
        $quote = $this->session->getQuote();
        $history = (array)$this->session->getData(self::KEY);
        $history[$token] = [
            'store' => (int)$quote->getStoreId(),
            'customer' => (int)$quote->getCustomerId(),
            'quote' => (int)$quote->getId(),
            'expires' => time() + 900,
            'outcome' => $outcome
        ];
        $this->session->setData(self::KEY, array_slice($history, -self::LIMIT, null, true));
    }

    /**
     * Read a result only in its original checkout context.
     *
     * @param string $token
     * @return array|null
     */
    public function recall(string $token): ?array
    {
        $record = $this->session->getData(self::KEY)[$token] ?? null;
        if (!$record || $record['expires'] < time()) {
            return null;
        }
        $quote = $this->session->getQuote();
        if ($record['store'] !== (int)$quote->getStoreId() || $record['customer'] !== (int)$quote->getCustomerId()
            || $record['quote'] !== (int)$quote->getId()
        ) {
            return ['state' => 'unknown'];
        }
        return $record['outcome'];
    }
}
