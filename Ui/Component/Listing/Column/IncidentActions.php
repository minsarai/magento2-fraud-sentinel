<?php
/**
 * Incident Actions Column
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Ui\Component\Listing\Column;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/**
 * Actions column for incident listing grid
 */
class IncidentActions extends Column
{
    /**
     * Constructor
     *
     * @param ContextInterface $context UI component context
     * @param UiComponentFactory $uiComponentFactory UI component factory
     * @param UrlInterface $urlBuilder URL builder
     * @param array $components Component configuration
     * @param array $data Additional data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * Prepare data source with action links
     *
     * @param array $dataSource Grid data source
     * @return array Modified data source
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (isset($dataSource['data']['items'])) {
            foreach ($dataSource['data']['items'] as &$item) {
                $item[$this->getData('name')] = [
                    'view' => [
                        'href' => $this->urlBuilder->getUrl(
                            'fraudsentinel/incident/view',
                            ['id' => $item['incident_id']]
                        ),
                        'label' => __('View'),
                    ],
                ];
            }
        }

        return $dataSource;
    }
}
