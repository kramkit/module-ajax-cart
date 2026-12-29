<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Controller\Product;

use KramKit\AjaxCart\Model\PreviewData;
use KramKit\AjaxCart\Model\Settings;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

class Preview implements HttpGetActionInterface
{
    /**
     * @param RequestInterface $request
     * @param JsonFactory $results
     * @param Settings $settings
     * @param PreviewData $preview
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $results,
        private readonly Settings $settings,
        private readonly PreviewData $preview,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Return a private preview or an indistinguishable response for unavailable products.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->results->create();
        $result->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
        $result->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
        $id = $this->request->getParam('id');
        if ($this->settings->enabled() && is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/D', $id)) {
            try {
                $editing = $this->request->getParam('edit') === '1';
                $data = $this->preview->get((int)$id, !$editing);
                if ($editing && empty($data['purchase']['choices']['variants'])) {
                    $data = null;
                }
                if ($data !== null) {
                    return $result->setData($data);
                }
            } catch (NoSuchEntityException) {
                return $result->setHttpResponseCode(404)->setData(['available' => false]);
            } catch (\Exception $exception) {
                $this->logger->error('Unable to build a product preview.', ['exception' => $exception]);
                return $result->setHttpResponseCode(503)->setData(['available' => false]);
            }
        }

        return $result->setHttpResponseCode(404)->setData(['available' => false]);
    }
}
