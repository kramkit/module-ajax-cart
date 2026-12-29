<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\VariantQuantity;
use Magento\CatalogInventory\Model\StockRegistryPreloader;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote\Item;

class LineQuantity
{
    /**
     * @param StockRegistryPreloader $stock
     * @param Quantity $quantity
     * @param VariantQuantity $variants
     */
    public function __construct(
        private readonly StockRegistryPreloader $stock,
        private readonly Quantity $quantity,
        private readonly VariantQuantity $variants
    ) {
    }

    /**
     * Reuse stock items on the fresh quote and fetch any missing parents or selected children in one batch.
     *
     * @param Item[] $items
     * @return array<int, array{min: int, max: int, step: int}>
     */
    public function forItems(array $items): array
    {
        $lines = [];
        $products = [];
        foreach ($items as $item) {
            $type = $item->getProductType();
            $parent = (int)$item->getProductId();
            if (!$parent || !$this->hasWholeUnits($item)
                || !in_array($type, ['simple', 'virtual', Configurable::TYPE_CODE], true)
            ) {
                continue;
            }

            $child = null;
            if ($type === Configurable::TYPE_CODE) {
                $children = array_values(array_filter(
                    $item->getChildren() ?? [],
                    static fn (Item $candidate): bool => !$candidate->isDeleted()
                ));
                if (count($children) !== 1 || !$this->hasWholeUnits($children[0])) {
                    continue;
                }
                $child = (int)$children[0]->getProductId();
                if (!$child) {
                    continue;
                }
                $products[$child] = $children[0];
            }
            $products[$parent] = $item;
            $lines[(int)$item->getId()] = [$parent, $child];
        }
        if (!$products) {
            return [];
        }

        $stockRules = [];
        $missing = [];
        foreach ($products as $productId => $item) {
            // Reading the attached product avoids triggering a separate product load per line.
            $stockItem = $item->getData('product')?->getExtensionAttributes()?->getStockItem();
            if ($stockItem && (int)$stockItem->getProductId() === $productId) {
                $stockRules[$productId] = $this->quantity->limits($stockItem);
            } else {
                $missing[] = $productId;
            }
        }
        if ($missing) {
            foreach ($this->stock->preloadStockItems($missing) as $stockItem) {
                $stockRules[(int)$stockItem->getProductId()] = $this->quantity->limits($stockItem);
            }
        }

        $rules = [];
        foreach ($lines as $id => [$parent, $child]) {
            $limits = $stockRules[$parent] ?? null;
            if ($limits && $child !== null) {
                $limits = isset($stockRules[$child]) ? $this->variants->intersect($limits, $stockRules[$child]) : null;
            }
            if ($limits) {
                $rules[$id] = $limits;
            }
        }
        return $rules;
    }

    /**
     * Validate the submitted whole-unit amount against the current cart rules.
     *
     * @param array{min:int,max:int,step:int} $limits
     * @param int $amount
     * @return void
     * @throws LocalizedException
     */
    public function validate(array $limits, int $amount): void
    {
        if ($amount < $limits['min']) {
            throw new LocalizedException(__('Order at least %1 units.', $limits['min']));
        }
        if ($amount > $limits['max']) {
            throw new LocalizedException(__('Order at most %1 units.', $limits['max']));
        }
        if ($amount % $limits['step'] !== 0) {
            throw new LocalizedException(__('Order in multiples of %1.', $limits['step']));
        }
    }

    /**
     * An existing fractional line or a product allowing decimals requires the full cart.
     *
     * @param Item $item
     * @return bool
     */
    private function hasWholeUnits(Item $item): bool
    {
        $amount = (float)$item->getQty();
        return !$item->getIsQtyDecimal() && floor($amount) === $amount;
    }
}
