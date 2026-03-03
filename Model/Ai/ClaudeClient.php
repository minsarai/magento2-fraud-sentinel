<?php
/**
 * Claude AI Client
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Ai;

use Magento\Framework\HTTP\Client\Curl;
use Minsar\FraudSentinel\Model\Settings;
use Psr\Log\LoggerInterface;

/**
 * Anthropic Claude API client for fraud analysis
 *
 * Sends fraud incident data to Claude for natural language explanation.
 * Uses the Messages API (POST /v1/messages).
 */
class ClaudeClient
{
    private const API_URL     = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2023-06-01';
    private const MODEL       = 'claude-sonnet-4-6';

    /**
     * Constructor
     *
     * @param Curl $curl HTTP client
     * @param Settings $settings Module configuration
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly Curl $curl,
        private readonly Settings $settings,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Analyze fraud data using Claude AI
     *
     * @param string $prompt Analysis prompt with fraud context
     * @return string AI-generated analysis text
     */
    public function analyze(string $prompt): string
    {
        $apiKey = $this->settings->getAiApiKey();
        if (!$apiKey) {
            return 'AI analysis disabled: No API key configured';
        }

        try {
            $timeoutSeconds = (int)max(5, (int)ceil($this->settings->getAiTimeout() / 1000));
            $this->curl->setTimeout($timeoutSeconds);
            $this->curl->addHeader('Content-Type', 'application/json');
            $this->curl->addHeader('x-api-key', $apiKey);
            $this->curl->addHeader('anthropic-version', self::API_VERSION);

            $payload = json_encode([
                'model'      => self::MODEL,
                'max_tokens' => 500,
                'messages'   => [
                    ['role' => 'user', 'content' => $prompt]
                ]
            ]);

            if ($payload === false) {
                $this->logger->error('[CLAUDE] Failed to JSON-encode prompt: ' . json_last_error_msg());
                return 'AI analysis failed: Could not encode request';
            }

            $this->curl->post(self::API_URL, $payload);

            $body     = $this->curl->getBody();
            $response = json_decode($body, true);

            if (!is_array($response)) {
                $this->logger->error(sprintf(
                    '[CLAUDE] Invalid JSON response (HTTP %d): %s',
                    $this->curl->getStatus(),
                    substr($body, 0, 300)
                ));
                return 'AI analysis failed: Invalid response from Claude';
            }

            if (isset($response['content'][0]['text'])) {
                return $response['content'][0]['text'];
            }

            $errorMessage = $response['error']['message'] ?? 'Unknown error';
            $this->logger->error('[CLAUDE] API error response: ' . $errorMessage);
            return 'AI analysis failed: ' . $errorMessage;

        } catch (\Exception $e) {
            $this->logger->error('[CLAUDE] Exception during analyze: ' . $e->getMessage());
            return 'AI analysis error: ' . $e->getMessage();
        }
    }
}
