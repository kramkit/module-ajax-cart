<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote\Item;

class AddedLine implements ObserverInterface
{
    /** @var bool */
    private bool $watching = false;

    /** @var Item[] */
    private array $lines = [];

    /**
     * Capture one whole native product operation, including grouped products.
     *
     * @return void
     */
    public function watch(): void
    {
        $this->lines = [];
        $this->watching = true;
    }

    /**
     * Collect parent items by object identity until Magento assigns persistent IDs.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        if (!$this->watching) {
            return;
        }
        foreach ($observer->getEvent()->getItems() as $item) {
            if (!$item->getParentItem()) {
                $this->lines[spl_object_id($item)] = $item;
            }
        }
    }

    /**
     * Stop tracking even when the underlying controller failed.
     *
     * @return array
     */
    public function take(): array
    {
        $items = $this->lines;
        $this->lines = [];
        $this->watching = false;
        return array_values($items);
    }
}
