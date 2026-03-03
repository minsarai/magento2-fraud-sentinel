<?php
/**
 * Settings - Configuration access
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Settings class
 *
 * Provides access to module configuration with encryption support.
 * Handles all system configuration values for Fraud Sentinel.
 */
class Settings
{
    /** @var string Configuration path for module enable/disable */
    private const XML_PATH_ENABLED = 'minsar_fraudsentinel/general/enabled';

    /** @var string Configuration path for logging enable/disable */
    private const XML_PATH_LOGGING = 'minsar_fraudsentinel/general/enable_logging';

    /** @var string Configuration path for data retention days */
    private const XML_PATH_RETENTION_DAYS = 'minsar_fraudsentinel/general/retention_days';

    /** @var string Configuration path for auto-hold threshold */
    private const XML_PATH_AUTO_HOLD = 'minsar_fraudsentinel/scoring/auto_hold_threshold';

    /** @var string Configuration path for auto-block threshold */
    private const XML_PATH_AUTO_BLOCK = 'minsar_fraudsentinel/scoring/auto_block_threshold';

    /** @var string Configuration path for alert threshold */
    private const XML_PATH_ALERT = 'minsar_fraudsentinel/scoring/alert_threshold';

    /** @var string Configuration path for COD extra weight */
    private const XML_PATH_COD_WEIGHT = 'minsar_fraudsentinel/scoring/cod_extra_weight';

    /** @var string Configuration path for AI enable/disable */
    private const XML_PATH_AI_ENABLED = 'minsar_fraudsentinel/ai/enabled';

    /** @var string Configuration path for AI provider selection */
    private const XML_PATH_AI_PROVIDER = 'minsar_fraudsentinel/ai/provider';

    /** @var string Configuration path for encrypted AI API key */
    private const XML_PATH_AI_KEY = 'minsar_fraudsentinel/ai/api_key';

    /** @var string Configuration path for AI API timeout */
    private const XML_PATH_AI_TIMEOUT = 'minsar_fraudsentinel/ai/timeout_ms';

    /**
     * Constructor
     *
     * @param ScopeConfigInterface $scopeConfig Magento configuration reader
     * @param EncryptorInterface $encryptor Encryption service for API keys
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {}

    /**
     * Check if module is enabled
     *
     * @return bool True if enabled
     */
    public function isEnabled(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::XML_PATH_ENABLED);
    }

    /**
     * Check if logging is enabled
     *
     * @return bool True if logging enabled
     */
    public function isLoggingEnabled(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::XML_PATH_LOGGING);
    }

    /**
     * Get data retention period in days
     *
     * @return int Retention days (default: 90)
     */
    public function getRetentionDays(): int
    {
        return (int)($this->scopeConfig->getValue(self::XML_PATH_RETENTION_DAYS) ?: 90);
    }

    /**
     * Get auto-hold threshold score
     *
     * Orders scoring above this value will be automatically held.
     *
     * @return int Threshold (default: 70)
     */
    public function getAutoHoldThreshold(): int
    {
        return (int)($this->scopeConfig->getValue(self::XML_PATH_AUTO_HOLD) ?: 70);
    }

    /**
     * Get auto-block threshold score
     *
     * Orders scoring above this value will be automatically blocked.
     *
     * @return int Threshold (default: 90)
     */
    public function getAutoBlockThreshold(): int
    {
        return (int)($this->scopeConfig->getValue(self::XML_PATH_AUTO_BLOCK) ?: 90);
    }

    /**
     * Get alert threshold score
     *
     * Orders scoring above this value will trigger an admin alert.
     *
     * @return int Threshold (default: 50)
     */
    public function getAlertThreshold(): int
    {
        return (int)($this->scopeConfig->getValue(self::XML_PATH_ALERT) ?: 50);
    }

    /**
     * Get COD extra weight points
     *
     * Additional risk points added for Cash on Delivery orders.
     *
     * @return int Extra points (default: 15)
     */
    public function getCodExtraWeight(): int
    {
        return (int)($this->scopeConfig->getValue(self::XML_PATH_COD_WEIGHT) ?: 15);
    }

    /**
     * Check if AI analysis is enabled
     *
     * @return bool True if AI enabled
     */
    public function isAiEnabled(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::XML_PATH_AI_ENABLED);
    }

    /**
     * Get AI provider name
     *
     * @return string Provider name (gemini|openai, default: gemini)
     */
    public function getAiProvider(): string
    {
        return (string)($this->scopeConfig->getValue(self::XML_PATH_AI_PROVIDER) ?: 'gemini');
    }

    /**
     * Get decrypted AI API key
     *
     * @return string|null Decrypted API key
     */
    public function getAiApiKey(): ?string
    {
        $encrypted = $this->scopeConfig->getValue(self::XML_PATH_AI_KEY);
        return $encrypted ? $this->encryptor->decrypt($encrypted) : null;
    }

    /**
     * Get AI API timeout in milliseconds
     *
     * @return int Timeout in milliseconds (default: 30000)
     */
    public function getAiTimeout(): int
    {
        return (int)($this->scopeConfig->getValue(self::XML_PATH_AI_TIMEOUT) ?: 30000);
    }
}
