<?php
/**
 * VelocityLog Model
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * VelocityLog model for tracking event frequency
 *
 * Records event counts per identifier within time windows for rate detection.
 *
 * @method int getLogId()
 * @method $this setLogId(int $value)
 * @method string getEventType()
 * @method $this setEventType(string $value)
 * @method string getIdentifierType()
 * @method $this setIdentifierType(string $value)
 * @method string getIdentifierValue()
 * @method $this setIdentifierValue(string $value)
 * @method int getCustomerId()
 * @method $this setCustomerId(int $value)
 * @method string getIpAddress()
 * @method $this setIpAddress(string $value)
 * @method int getEventCount()
 * @method $this setEventCount(int $value)
 * @method string getWindowStart()
 * @method $this setWindowStart(string $value)
 * @method string getCreatedAt()
 * @method $this setCreatedAt(string $value)
 */
class VelocityLog extends AbstractModel
{
    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(\Minsar\FraudSentinel\Model\ResourceModel\VelocityLog::class);
    }
}
