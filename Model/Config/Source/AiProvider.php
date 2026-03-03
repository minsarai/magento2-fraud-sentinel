<?php
/**
 * AI Provider Source Model
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * AI provider dropdown options for system configuration
 */
class AiProvider implements OptionSourceInterface
{
    /**
     * Get available AI provider options
     *
     * @return array Option array for select field
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'gemini', 'label' => __('Google Gemini Flash (Free)')],
            ['value' => 'openai', 'label' => __('OpenAI GPT-4o-mini')],
            ['value' => 'claude', 'label' => __('Anthropic Claude Sonnet (Best)')],
        ];
    }
}
