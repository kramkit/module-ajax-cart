<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Config;

use Magento\Framework\Data\OptionSourceInterface;

class AfterAdd implements OptionSourceInterface
{
    /**
     * List the available confirmation modes for an individual placement.
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'default', 'label' => __('Use the store setting')],
            ['value' => 'inline', 'label' => __('Confirm in Quick View')],
            ['value' => 'minicart', 'label' => __('Open the theme minicart')],
            ['value' => 'drawer', 'label' => __('Open the cart drawer')]
        ];
    }
}
