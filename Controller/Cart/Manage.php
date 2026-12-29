<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Controller\Cart;

use KramKit\AjaxCart\Model\Cart\Actions;
use KramKit\AjaxCart\Model\Cart\Edit;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;

class Manage implements HttpPostActionInterface
{
    /**
     * @param Http $request
     * @param Actions $actions
     * @param Edit $edit
     */
    public function __construct(
        private readonly Http $request,
        private readonly Actions $actions,
        private readonly Edit $edit
    ) {
    }

    /**
     * Route a private cart read or one versioned cart operation.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $input = $this->request->getPostValue();
        $action = $input['intent'] ?? null;
        if ($action === 'review') {
            return $this->actions->run(null, !$this->request->getHeader('X-KramKit-Operation'));
        }
        return $this->actions->run(fn (): array => $this->edit->apply(is_string($action) ? $action : '', $input), true);
    }
}
