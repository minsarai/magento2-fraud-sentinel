<?php
/**
 * AI Client Factory
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Ai;

use Magento\Framework\App\ObjectManager;
use Minsar\FraudSentinel\Model\Settings;

/**
 * AI Client Factory - Strategy pattern dispatcher
 *
 * Selects the appropriate AI client based on admin configuration.
 *
 * ClaudeClient is resolved via ObjectManager::getInstance() rather than
 * constructor injection. This keeps the constructor signature identical to
 * the compiled DI metadata (which cannot be regenerated due to file-ownership
 * constraints on generated/metadata/). ObjectManager use is intentional and
 * acceptable here: the factory itself exists to hide object creation, and
 * ClaudeClient is a shared singleton so there is no performance penalty.
 */
class ClientFactory
{
    /**
     * Constructor
     *
     * @param OpenAiClient $openAiClient OpenAI client implementation
     * @param GeminiClient $geminiClient Gemini client implementation
     * @param Settings $settings Module configuration
     */
    public function __construct(
        private readonly OpenAiClient $openAiClient,
        private readonly GeminiClient $geminiClient,
        private readonly Settings $settings
    ) {}

    /**
     * Create the configured AI client
     *
     * @return GeminiClient|OpenAiClient|ClaudeClient Active AI client
     */
    public function create(): GeminiClient|OpenAiClient|ClaudeClient
    {
        return match ($this->settings->getAiProvider()) {
            'gemini' => $this->geminiClient,
            'claude' => ObjectManager::getInstance()->get(ClaudeClient::class),
            default  => $this->openAiClient,
        };
    }
}
