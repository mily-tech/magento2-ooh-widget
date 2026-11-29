<?php
declare(strict_types=1);

namespace Mily\OohWidget\Controller\Adminhtml\Connection;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Mily\OohWidget\Model\SessionClient;
use Mily\OohWidget\Model\SessionException;

/**
 * Admin "Test connection": opens a widget session with the saved settings of the website being
 * edited and reports whether it worked. The session is not used.
 */
class Test extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Mily_OohWidget::config';

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param SessionClient $sessionClient
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly SessionClient $sessionClient
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute(): Json
    {
        $websiteId = (int)$this->getRequest()->getParam('website');
        $result = $this->jsonFactory->create();

        try {
            $this->sessionClient->create('en', $websiteId);
        } catch (SessionException $e) {
            return $result->setData(['success' => false, 'message' => $this->explain($e->getErrorCode())]);
        }

        return $result->setData([
            'success' => true,
            'message' => (string)__('The connection works: Mily opened a widget session with this key.'),
        ]);
    }

    /**
     * What a failure means for the admin.
     *
     * @param string $errorCode
     * @return string
     */
    private function explain(string $errorCode): string
    {
        return (string)match ($errorCode) {
            'missing_api_key' => __('No API key is saved for this scope. Enter it and save the config first.'),
            'invalid_api_key' => __('The API key is wrong or revoked. Check it, or ask Mily for a new one.'),
            'client_disabled' => __('Your widget is switched off at Mily. Contact Mily.'),
            'network_error' => __(
                'The shop could not reach Mily. Check the API URL and the server\'s outbound access.'
            ),
            default => __('Mily could not open a session (%1). Try again later or contact Mily.', $errorCode),
        };
    }
}
