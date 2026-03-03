<?php
/**
 * RiskScore Model
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * RiskScore model representing a fraud risk assessment
 *
 * Stores the calculated risk score and signal breakdown for an entity.
 *
 * @method int getScoreId()
 * @method $this setScoreId(int $value)
 * @method string getEntityType()
 * @method $this setEntityType(string $value)
 * @method int getEntityId()
 * @method $this setEntityId(int $value)
 * @method int getScore()
 * @method $this setScore(int $value)
 * @method string getSignals()
 * @method $this setSignals(string $value)
 * @method string getActionTaken()
 * @method $this setActionTaken(string $value)
 * @method int getClusterId()
 * @method $this setClusterId(int $value)
 * @method int getCustomerId()
 * @method $this setCustomerId(int $value)
 * @method string getOrderIncrementId()
 * @method $this setOrderIncrementId(string $value)
 * @method string getCreatedAt()
 * @method $this setCreatedAt(string $value)
 */
class RiskScore extends AbstractModel
{
    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(\Minsar\FraudSentinel\Model\ResourceModel\RiskScore::class);
    }
}
