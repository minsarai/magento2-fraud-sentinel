<?php
/**
 * Gemini AI Client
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
 * Google Gemini API client for fraud analysis
 *
 * Sends fraud incident data to Gemini for natural language explanation.
 */
class GeminiClient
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
     * Analyze fraud data using Gemini AI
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

            $payload = json_encode([
                'contents' => [
                    ['parts' => [['text' => $prompt]]]
                ],
                'generationConfig' => [
                    'temperature' => 0.7,
                    'maxOutputTokens' => 500
                ]
            ]);

            if ($payload === false) {
                $this->logger->error('[GEMINI] Failed to JSON-encode prompt: ' . json_last_error_msg());
                return 'AI analysis failed: Could not encode request';
            }

            // Gemini REST API requires key as query parameter (not a header)
            $url = 'https://generativelanguage.googleapis.com/v1/models/gemini-2.0-flash:generateContent?key=' . $apiKey;
            $this->curl->post($url, $payload);

            $body = $this->curl->getBody();
            $response = json_decode($body, true);

            if (!is_array($response)) {
                $this->logger->error(sprintf(
                    '[GEMINI] Invalid JSON response (HTTP %d): %s',
                    $this->curl->getStatus(),
                    substr($body, 0, 300)
                ));
                return 'AI analysis failed: Invalid response from Gemini';
            }

            if (isset($response['candidates'][0]['content']['parts'][0]['text'])) {
                return $response['candidates'][0]['content']['parts'][0]['text'];
            }

            $errorMessage = $response['error']['message'] ?? 'Unknown error';
            $this->logger->error('[GEMINI] API error response: ' . $errorMessage);
            return 'AI analysis failed: ' . $errorMessage;

        } catch (\Exception $e) {
            $this->logger->error('[GEMINI] Exception during analyze: ' . $e->getMessage());
            return 'AI analysis error: ' . $e->getMessage();
        }
    }
}
