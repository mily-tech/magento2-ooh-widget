<?php
declare(strict_types=1);

namespace Mily\OohWidget\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * The "Test connection" button on the module's settings page.
 */
class TestConnection extends Field
{
    /** @var string */
    protected $_template = 'Mily_OohWidget::system/config/test-connection.phtml';

    /**
     * Renders the button without the scope checkbox.
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();

        return parent::render($element);
    }

    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        return $this->_toHtml();
    }

    /**
     * The test URL, for the website being edited.
     *
     * @return string
     */
    public function getTestUrl(): string
    {
        return $this->getUrl(
            'mily_ooh/connection/test',
            ['website' => (int)$this->getRequest()->getParam('website')]
        );
    }
}
