<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Block;

use Magento\Catalog\Block\Widget\Link;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject\IdentityInterface;

class ProductLink extends Link implements IdentityInterface
{
    /**
     * @var string
     */
    protected $_template = 'KramKit_AjaxCart::product-link.phtml';

    /**
     * Accept a product chooser value with an optional category context.
     *
     * @return int
     */
    public function productId(): int
    {
        $path = (string)$this->getData('id_path');
        return preg_match('#^product/([1-9][0-9]*)(?:/[1-9][0-9]*)?$#D', $path, $match) ? (int)$match[1] : 0;
    }

    /**
     * Invalidate the cached CMS page when the featured product changes.
     *
     * @return string[]
     */
    public function getIdentities(): array
    {
        $id = $this->productId();
        return $id ? [Product::CACHE_TAG . '_' . $id] : [];
    }

    /**
     * Skip incomplete widgets before Magento resolves the store's URL rewrite.
     *
     * @return string
     */
    protected function _toHtml()
    {
        return $this->productId() ? parent::_toHtml() : '';
    }
}
