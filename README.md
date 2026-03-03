# Minsar Fraud Sentinel

**Real-time AI-Powered Fraud Detection for Magento 2**

[![Magento 2.4+](https://img.shields.io/badge/Magento-2.4+-orange.svg)](https://magento.com/)
[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1+-blue.svg)](https://php.net/)
[![AI Powered](https://img.shields.io/badge/AI-Gemini%20%7C%20OpenAI%20%7C%20Claude-purple.svg)](https://ai.google.dev/)
[![License](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

Fraud Sentinel intercepts every order at checkout, runs it through a 7-rule scoring engine, and automatically holds or blocks suspicious orders — all before they hit your warehouse. AI-generated incident reports explain exactly what was detected and what your operations team should do next.

---

## Features

### Real-Time Order Interception
- Scores every order **before** it is saved to the database
- Automatic **hold**, **block**, or **alert** based on configurable score thresholds
- Zero latency impact — rules run in milliseconds with no external calls required (AI is optional)

### 7-Rule Scoring Engine

| Rule | Max Points | What It Detects |
|---|---|---|
| **Identity Cluster** | 40 | Same phone/address linked to multiple accounts |
| **Velocity** | 30 | Unusual order or registration bursts per IP/email/phone |
| **Account Age** | 20 | Brand-new accounts placing large first orders |
| **Geo Mismatch** | 35 | Shipping country differs from account registration country |
| **Phone Pattern** | 25 | Invalid prefix, repeating digits, or suspiciously short numbers |
| **COD High Risk** | 15+ | Cash-on-delivery orders with other risk factors |
| **AI Detector** | 50 | AI-identified fraud patterns not caught by deterministic rules |

Scores are capped at 100. Multiple rules compound to reflect real multi-signal fraud.

### Score → Action Mapping

| Score Range | Action | What Happens |
|---|---|---|
| 0 – 49 | None | Order proceeds normally |
| 50 – 69 | Alert | Incident created, team notified |
| 70 – 89 | Hold | Order state set to `STATE_HOLDED`, held for manual review |
| 90 – 100 | Block | Order cancelled and rejected at checkout |

All thresholds are configurable in Admin.

### Identity Clustering
- Cron job groups customers sharing phone numbers or address fingerprints into clusters
- Cluster risk level (low/medium/high/critical) raises the score for every new order from that cluster
- Linked emails, customer IDs, and order IDs stored per cluster for pattern analysis

### Velocity Tracking
- Tracks `account_created`, `order_placed`, and `otp_requested` events per IP, email, and phone
- Rolling time windows detect sudden bursts (e.g., 15 orders from one IP in an hour)
- Automated cleanup cron removes stale logs based on configurable retention

### AI-Powered Incident Analysis
When an incident is created, the AI generates a structured report covering:
- **Verdict** — fraud, suspicious, or false positive
- **Pattern** — multi-account, COD abuse, account takeover, etc.
- **Immediate action** — what the ops team should do right now
- **Prevention** — one specific system change to stop recurrence

Three AI providers supported:

| Provider | Model | Notes |
|---|---|---|
| **Google Gemini** | gemini-2.0-flash | Free tier — 15 req/min, 1M tokens/day |
| **OpenAI** | GPT-4o-mini | ~$0.0001 per analysis |
| **Anthropic Claude** | Claude Sonnet 4.6 | Best accuracy, pay-as-you-go |

AI is **entirely optional** — all 7 deterministic rules work without any API key.

### Admin Interface
- **Dashboard** — live stats: open incidents, average score, top incident types, recent activity
- **Incidents Grid** — searchable, filterable, sortable UI component grid
- **Incident Detail** — full evidence JSON, AI analysis, risk signals breakdown
- **Resolve Action** — mark incidents as resolved, investigating, or false positive
- Top-level sidebar entry with lock icon (between Reports and Stores)

---

## Installation

### Manual Installation
```bash
mkdir -p app/code/Minsar/FraudSentinel
# Copy module files to app/code/Minsar/FraudSentinel/
php bin/magento module:enable Minsar_FraudSentinel
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f
php bin/magento cache:flush
```

### Via Composer (when published)
```bash
composer require minsar/magento2-fraud-sentinel
php bin/magento module:enable Minsar_FraudSentinel
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento cache:flush
```

### Enable Cron (Required)
The clustering and velocity cleanup jobs run via Magento's cron system:
```bash
# Add to crontab if not already configured
* * * * * php /path/to/magento/bin/magento cron:run
```

---

## Quick Start

### 1. Enable the Module
**Admin → Stores → Configuration → Minsar → Fraud Sentinel → General Settings**

- Enable Module: `Yes`
- Enable Logging: `Yes` (recommended for initial setup)
- Data Retention: `90` days

### 2. Set Score Thresholds
**Admin → Stores → Configuration → Minsar → Fraud Sentinel → Risk Scoring**

| Setting | Default | Recommended |
|---|---|---|
| Alert Threshold | 50 | 50 |
| Auto-Hold Threshold | 70 | 65–70 |
| Auto-Block Threshold | 90 | 85–90 |
| COD Extra Weight | 15 | 15–20 |

### 3. Configure AI (Optional)
**Admin → Stores → Configuration → Minsar → Fraud Sentinel → AI Configuration**

- Enable AI Analysis: `Yes`
- Provider: Choose from Gemini (free), OpenAI, or Claude
- API Key: Paste your key (stored encrypted)

### 4. View Incidents
```
Admin → Fraud Sentinel → Incidents
```

---

## AI Provider Setup

### Google Gemini (Free — Recommended to Start)
1. Visit [Google AI Studio](https://aistudio.google.com/apikey)
2. Click **Create API Key**
3. Copy the key (starts with `AIza...`)
4. Free tier: 15 requests/minute, 1M tokens/day — more than sufficient for most stores

### OpenAI GPT-4o-mini
1. Visit [OpenAI API Keys](https://platform.openai.com/api-keys)
2. Create a new key (starts with `sk-...`)
3. Cost: approximately $0.0001 per incident analysis

### Anthropic Claude Sonnet 4.6 (Best Accuracy)
1. Visit [Anthropic Console](https://console.anthropic.com/)
2. Create API key under API Keys
3. Add billing at Settings → Billing (minimum $5 credit)
4. Key starts with `sk-ant-...`

---

## How It Works

### Order Flow
```
Customer places order
        ↓
OrderPlaceBeforePlugin fires (before DB write)
        ↓
RiskScorer::score() runs all 7 rules
        ↓
Score calculated (0–100)
        ↓
┌─────────────┬──────────────┬──────────────┐
│  Score < 50 │ Score 50–89  │  Score ≥ 90  │
│  PROCEED    │  HOLD/ALERT  │   BLOCK      │
└─────────────┴──────────────┴──────────────┘
        ↓
If score ≥ alert threshold:
  → Incident created
  → AI analysis generated (if enabled)
        ↓
OrderPlaceAfterObserver logs velocity event
```

### Clustering Flow (Cron)
```
ClusterAnalysis cron runs
        ↓
Groups customers by shared phone number
        ↓
Groups customers by address fingerprint (hash)
        ↓
Updates cluster risk level based on order count
        ↓
IdentityClusterRule uses cluster data on next order
```

---

## Configuration Reference

```
minsar_fraudsentinel/general/enabled           — Enable/disable module
minsar_fraudsentinel/general/enable_logging    — Log to var/log/minsar_fraudsentinel.log
minsar_fraudsentinel/general/retention_days    — Days to retain fraud data (default: 90)

minsar_fraudsentinel/scoring/alert_threshold       — Alert score threshold (default: 50)
minsar_fraudsentinel/scoring/auto_hold_threshold   — Hold score threshold (default: 70)
minsar_fraudsentinel/scoring/auto_block_threshold  — Block score threshold (default: 90)
minsar_fraudsentinel/scoring/cod_extra_weight      — Extra points for COD (default: 15)

minsar_fraudsentinel/ai/enabled      — Enable AI incident analysis
minsar_fraudsentinel/ai/provider     — gemini | openai | claude
minsar_fraudsentinel/ai/api_key      — API key (encrypted at rest)
minsar_fraudsentinel/ai/timeout_ms   — API timeout in ms (default: 30000)
```

---

## Database Tables

### `minsar_fraud_cluster`
Identity clusters grouping customers by shared signals:
- `cluster_key` — unique hash (phone or address-based)
- `cluster_type` — phone | address | device
- `linked_emails`, `linked_customer_ids`, `linked_order_ids` — JSON arrays
- `order_count`, `risk_level` — aggregated risk metrics

### `minsar_fraud_risk_score`
One record per scored order:
- `score` — final risk score (0–100)
- `signals` — JSON breakdown of all triggered rules and their points
- `action_taken` — none | alert | hold | block
- `order_increment_id`, `customer_id` — order linkage

### `minsar_fraud_incident`
Actionable fraud incidents (score ≥ alert threshold):
- `incident_type` — multi_account | velocity_spike | geo_mismatch | cod_fraud | suspicious_phone | new_account_fraud
- `severity` — low | medium | high | critical
- `status` — open | investigating | resolved | false_positive
- `ai_analysis` — AI-generated report text
- `evidence` — full signals + context JSON
- `resolved_by`, `resolved_at` — resolution tracking

### `minsar_fraud_velocity_log`
Event log for velocity tracking:
- `event_type` — account_created | order_placed | otp_requested
- `identifier_type` — ip | phone | email | address
- `identifier_value`, `window_start` — rolling window data

---

## CLI Commands

```bash
# Manually scan recent orders for fraud signals
php bin/magento minsar:fraud:scan

# Scan with custom date range
php bin/magento minsar:fraud:scan --from="2026-01-01" --to="2026-01-31"

# Output as JSON (for scripting)
php bin/magento minsar:fraud:scan --format=json
```

---

## Cron Jobs

| Job | Schedule | What It Does |
|---|---|---|
| `minsar_fraud_cluster_analysis` | Every 6 hours | Groups customers into identity clusters |
| `minsar_fraud_velocity_cleanup` | Daily at 2am | Prunes velocity logs older than retention_days |

---

## Troubleshooting

### Orders not being scored
- Confirm module is enabled: `Admin → Fraud Sentinel → Configuration`
- Clear cache: `php bin/magento cache:flush`
- Check plugin is compiled: `php bin/magento setup:di:compile`
- Check logs: `tail -f var/log/minsar_fraudsentinel.log`

### Score always 0
- Verify `OrderPlaceBeforePlugin` is in compiled metadata:
  ```bash
  grep -r "minsar_fraud_order_place_before" generated/metadata/
  ```
- Check that context data (email, shipping address, payment method) is being passed correctly

### AI analysis missing on incidents
- Confirm AI is enabled in config
- Verify API key has available credits/quota
- Check for errors: `grep FRAUD_AI var/log/minsar_fraudsentinel.log`
- For Claude: ensure billing is topped up at console.anthropic.com/settings/billing

### ACL / Admin menu not showing
```bash
sudo php bin/magento cache:flush
php bin/magento setup:di:compile
```

### Clusters not updating
- Verify cron is running: `php bin/magento cron:run && php bin/magento cron:history`
- Run manually: `php bin/magento cron:run --group=default`

---

## Security

- All API keys stored **encrypted** using Magento's `Encrypted` backend model
- No customer PII (passwords, full card data) is ever included in AI prompts
- Phone numbers and emails in logs are **masked** (e.g., `+9715****1234`, `jo**@example.com`)
- Incident evidence strips `customer_password` from the context JSON before persisting
- All admin controllers require ACL resource `Minsar_FraudSentinel::fraud_sentinel`
- Resolve action validates status values against a strict whitelist

---

## Extending

### Adding a New Rule
1. Create `Model/Rule/YourRule.php` implementing `Minsar\FraudSentinel\Api\RuleInterface`
2. Implement `getName(): string` and `evaluate(array $context): array`
3. Register in `etc/di.xml` under `Minsar\FraudSentinel\Model\RiskScorer` → `rules` array
4. The `evaluate()` return must include `['rule', 'points', 'reason']`

```php
// Example rule structure
public function evaluate(array $context): array
{
    if ($this->isSuspicious($context)) {
        return ['rule' => 'my_rule', 'points' => 20, 'reason' => 'Suspicious pattern detected'];
    }
    return ['rule' => 'my_rule', 'points' => 0, 'reason' => ''];
}
```

### Adding a New AI Provider
1. Create `Model/Ai/YourClient.php` implementing `Minsar\FraudSentinel\Api\AiClientInterface`
2. Implement `analyze(string $prompt): string`
3. Add the provider option to `Model/Config/Source/AiProvider.php`
4. Add a case to `Model/Ai/ClientFactory::create()`
5. Register logger injection in `etc/di.xml`

---

## Module Architecture

```
app/code/Minsar/FraudSentinel/
├── Api/
│   ├── AiClientInterface.php       # AI provider contract
│   └── RuleInterface.php           # Scoring rule contract
├── Block/Adminhtml/
│   ├── Dashboard.php               # Dashboard stats block
│   └── IncidentView.php            # Incident detail block
├── Console/Command/
│   └── ScanCommand.php             # CLI scan command
├── Controller/Adminhtml/
│   ├── Dashboard/Index.php
│   ├── Incident/View.php
│   ├── Incident/Resolve.php
│   └── Incidents/Index.php
├── Cron/
│   ├── ClusterAnalysis.php         # Identity clustering job
│   └── VelocityCleanup.php         # Log pruning job
├── Model/
│   ├── Ai/
│   │   ├── ClaudeClient.php        # Anthropic Claude Sonnet 4.6
│   │   ├── GeminiClient.php        # Google Gemini Flash
│   │   ├── OpenAiClient.php        # OpenAI GPT-4o-mini
│   │   └── ClientFactory.php       # Strategy pattern dispatcher
│   ├── Config/Source/
│   │   ├── AiProvider.php          # AI provider dropdown
│   │   └── Severity.php            # Severity dropdown
│   ├── Rule/
│   │   ├── AccountAgeRule.php
│   │   ├── AiDetectorRule.php
│   │   ├── CodHighRiskRule.php
│   │   ├── GeoMismatchRule.php
│   │   ├── IdentityClusterRule.php
│   │   ├── PhonePatternRule.php
│   │   └── VelocityRule.php
│   ├── ResourceModel/              # Magento resource models + collections
│   ├── ClusterBuilder.php          # Cluster grouping logic
│   ├── RiskScorer.php              # Central scoring engine
│   └── Settings.php                # Config value accessors
├── Observer/
│   ├── CustomerRegisterObserver.php  # Registration velocity tracking
│   └── OrderPlaceAfterObserver.php   # Order velocity tracking
├── Plugin/
│   └── OrderPlaceBeforePlugin.php    # Order interception (before DB write)
├── Ui/Component/Listing/Column/
│   ├── IncidentActions.php
│   └── StatusOptions.php
├── view/adminhtml/
│   ├── layout/                       # Layout XML files
│   ├── templates/                    # PHTML templates
│   ├── ui_component/                 # Incident grid UI component
│   └── web/css/admin-menu.css        # Sidebar icon styles
└── etc/
    ├── acl.xml
    ├── adminhtml/
    │   ├── menu.xml                  # Top-level sidebar entry
    │   ├── routes.xml
    │   └── system.xml                # Config fields
    ├── config.xml                    # Default config values
    ├── crontab.xml
    ├── db_schema.xml                 # 4 database tables
    ├── di.xml                        # DI wiring + virtual logger
    ├── events.xml
    └── module.xml
```

---

## Logs

All module activity is written to a dedicated log file:

```bash
tail -f var/log/minsar_fraudsentinel.log
```

Log entries are prefixed for easy filtering:

| Prefix | Meaning |
|---|---|
| `[FRAUD_SCORER]` | Rule evaluation results and final scores |
| `[FRAUD_INCIDENT]` | Incident creation events |
| `[FRAUD_AI]` | AI API calls and responses |
| `[FRAUD_VELOCITY]` | Velocity event logging |
| `[FRAUD_CLUSTER]` | Cluster analysis results |

---

## License

MIT License — see [LICENSE](LICENSE) for details.

---

## Support

- **GitHub**: https://github.com/minsarai/magento2-fraud-sentinel
- **Issues**: https://github.com/minsarai/magento2-fraud-sentinel/issues
- **Email**: saifali.openai@gmail.com
- **Website**: https://minsar.vercel.app

---

Built with care by **Minsar Team**.
