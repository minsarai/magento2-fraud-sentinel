<?php
/**
 * OpenAI Client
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
 * OpenAI API client for fraud analysis
 *
 * Sends fraud incident data to OpenAI for natural language explanation.
 */
class OpenAiClient
{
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
     * Analyze fraud data using OpenAI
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
            // Apply configured timeout (convert ms to seconds, minimum 5s)
            $timeoutSeconds = (int)max(5, (int)ceil($this->settings->getAiTimeout() / 1000));
            $this->curl->setTimeout($timeoutSeconds);
            $this->curl->addHeader('Content-Type', 'application/json');
            $this->curl->addHeader('Authorization', 'Bearer ' . $apiKey);

            $payload = json_encode([
                'model' => 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => 'You are a fraud analysis expert for e-commerce. Analyze the provided data and explain the fraud pattern clearly.'],
                    ['role' => 'user', 'content' => $prompt]
                ],
                'max_tokens' => 500,
                'temperature' => 0.7
            ]);

            if ($payload === false) {
                $this->logger->error('[OPENAI] Failed to JSON-encode prompt: ' . json_last_error_msg());
                return 'AI analysis failed: Could not encode request';
            }

            $this->curl->post('https://api.openai.com/v1/chat/completions', $payload);

            $body = $this->curl->getBody();
            $response = json_decode($body, true);

            if (!is_array($response)) {
                $this->logger->error(sprintf(
                    '[OPENAI] Invalid JSON response (HTTP %d): %s',
                    $this->curl->getStatus(),
                    substr($body, 0, 300)
                ));
                return 'AI analysis failed: Invalid response from OpenAI';
            }

            if (isset($response['choices'][0]['message']['content'])) {
                return $response['choices'][0]['message']['content'];
            }

            $errorMessage = $response['error']['message'] ?? 'Unknown error';
            $this->logger->error('[OPENAI] API error response: ' . $errorMessage);
            return 'AI analysis failed: ' . $errorMessage;

        } catch (\Exception $e) {
            $this->logger->error('[OPENAI] Exception during analyze: ' . $e->getMessage());
            return 'AI analysis error: ' . $e->getMessage();
        }
    }
}
