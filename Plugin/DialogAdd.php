<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Plugin;

use KramKit\AjaxCart\Model\Cart\Actions;
use KramKit\AjaxCart\Model\Cart\Purchase;
use Magento\Checkout\Controller\Cart\Add;

class DialogAdd
{
    /**
     * @param Actions $actions
     * @param Purchase $purchase
     */
    public function __construct(private readonly Actions $actions, private readonly Purchase $purchase)
    {
    }

    /**
     * Leave native forms, integrations and cached first-generation launchers untouched.
     *
     * @param Add $subject
     * @param callable $proceed
     * @return mixed
     */
    public function aroundExecute(Add $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        if ($request->getPostValue('kk_quickview') !== '1'
            || (!$request->getHeader('X-KramKit-Operation') && !$request->getHeader('X-KramKit-Price'))
        ) {
            return $proceed();
        }
        return $this->actions->run(fn (): array => $this->purchase->submit($request, $proceed));
    }
}
