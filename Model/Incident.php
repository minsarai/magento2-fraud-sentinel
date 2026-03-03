<?php
/**
 * Incident Model
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * Incident model representing a flagged fraud event
 *
 * Tracks detected fraud patterns with severity, status, and AI analysis.
 *
 * @method int getIncidentId()
 * @method $this setIncidentId(int $value)
 * @method int getScoreId()
 * @method $this setScoreId(int $value)
 * @method int getClusterId()
 * @method $this setClusterId(int $value)
 * @method int getCustomerId()
 * @method $this setCustomerId(int $value)
 * @method string getOrderIncrementId()
 * @method $this setOrderIncrementId(string $value)
 * @method string getIncidentType()
 * @method $this setIncidentType(string $value)
 * @method string getSeverity()
 * @method $this setSeverity(string $value)
 * @method string getStatus()
 * @method $this setStatus(string $value)
 * @method string getDescription()
 * @method $this setDescription(string $value)
 * @method string getAiAnalysis()
 * @method $this setAiAnalysis(string $value)
 * @method string getEvidence()
 * @method $this setEvidence(string $value)
 * @method string getResolvedBy()
 * @method $this setResolvedBy(string $value)
 * @method string getResolvedAt()
 * @method $this setResolvedAt(string $value)
 * @method string getCreatedAt()
 * @method $this setCreatedAt(string $value)
 * @method string getUpdatedAt()
 * @method $this setUpdatedAt(string $value)
 */
class Incident extends AbstractModel
{
    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(\Minsar\FraudSentinel\Model\ResourceModel\Incident::class);
    }
}
