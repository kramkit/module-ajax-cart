<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Config;

use Magento\Framework\Data\OptionSourceInterface;

class Palette implements OptionSourceInterface
{
    /**
     * Offer high-contrast storefront accents.
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'forest', 'label' => __('Forest')],
            ['value' => 'navy', 'label' => __('Navy')],
            ['value' => 'graphite', 'label' => __('Graphite')]
        ];
    }
}
