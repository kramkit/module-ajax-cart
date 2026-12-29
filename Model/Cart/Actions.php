<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Model\Summary;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

class Actions
{
    /**
     * @param Http $request
     * @param Validator $keys
     * @param JsonFactory $json
     * @param Settings $settings
     * @param Snapshot $snapshot
     * @param Receipts $receipts
     * @param Result $result
     * @param Summary $summary
     * @param Sections $sections
     * @param Suggestions $suggestions
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Http $request,
        private readonly Validator $keys,
        private readonly JsonFactory $json,
        private readonly Settings $settings,
        private readonly Snapshot $snapshot,
        private readonly Receipts $receipts,
        private readonly Result $result,
        private readonly Summary $summary,
        private readonly Sections $sections,
        private readonly Suggestions $suggestions,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Read, recover or perform one explicitly identified operation. A read never retries a write.
     *
     * @param callable|null $change
     * @param bool $needsDrawer
     * @return Json
     */
    public function run(?callable $change = null, bool $needsDrawer = false): Json
    {
        if (!$this->settings->canAdd() || ($needsDrawer && !$this->settings->drawer())) {
            return $this->response(['state' => 'disabled'], 404);
        }
        if (!$this->request->isPost() || !$this->request->isXmlHttpRequest()
            || !is_string($this->request->getParam('form_key')) || !$this->keys->validate($this->request)
        ) {
            return $this->response(['state' => 'session'], 403);
        }

        $token = $this->request->getHeader('X-KramKit-Operation') ?: '';
        if (!is_string($token) || (($token !== '' || $change) && !preg_match('/^[0-9a-f]{32}$/D', $token))) {
            return $this->response(['state' => 'invalid'], 400);
        }
        try {
            $outcome = $this->receipts->recall($token);
            if ($change && !$outcome) {
                $this->receipts->remember($token, ['state' => 'unknown']);
                try {
                    $outcome = $change();
                } catch (NoSuchEntityException) {
                    $outcome = ['state' => 'conflict'];
                } catch (LocalizedException $error) {
                    $outcome = ['state' => 'rejected', 'message' => $this->summary->plain($error->getMessage())];
                }
                $this->receipts->remember($token, $outcome);
            }
            $outcome ??= ['state' => $token === '' ? 'ready' : 'unknown'];
            $quote = $this->snapshot->fresh();
            $this->sections->useQuote($quote);
            $data = $this->result->reconcile($outcome, $this->snapshot->read($quote));
            if ($this->request->getHeader('X-KramKit-Sections') === 'cart') {
                $data['sections'] = $this->sections->load();
            }
            if ($this->settings->drawer()) {
                $data['suggestions'] = $this->suggestions->choices($quote);
            }
            return $this->response($data);
        } catch (\Throwable $error) {
            $this->logger->error('Could not verify the shopping cart.', ['exception' => $error]);
            return $this->response(['state' => 'unknown'], 503);
        }
    }

    /**
     * Return a private JSON response that bypasses shared caches.
     *
     * @param array $data
     * @param int $status
     * @return Json
     */
    private function response(array $data, int $status = 200): Json
    {
        $json = $this->json->create();
        $json->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
        $json->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
        return $json->setHttpResponseCode($status)->setData($data);
    }
}
