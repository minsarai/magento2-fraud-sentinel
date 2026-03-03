<?php
/**
 * Severity Source Model
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Severity level dropdown options for UI component filters
 */
class Severity implements OptionSourceInterface
{
    /**
     * Get available severity options
     *
     * @return array Option array for select field
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'low', 'label' => __('Low')],
            ['value' => 'medium', 'label' => __('Medium')],
            ['value' => 'high', 'label' => __('High')],
            ['value' => 'critical', 'label' => __('Critical')],
        ];
    }
}
