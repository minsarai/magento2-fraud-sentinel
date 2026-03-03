<?php
/**
 * Status Options Source
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Ui\Component\Listing\Column;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Incident status dropdown options for UI component filters
 */
class StatusOptions implements OptionSourceInterface
{
    /**
     * Get available status options
     *
     * @return array Option array for select field
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'open', 'label' => __('Open')],
            ['value' => 'investigating', 'label' => __('Investigating')],
            ['value' => 'resolved', 'label' => __('Resolved')],
            ['value' => 'false_positive', 'label' => __('False Positive')],
        ];
    }
}
