<?php
/**
 * Minsar Fraud Sentinel - AI-powered fraud detection and prevention for Magento 2
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(
    ComponentRegistrar::MODULE,
    'Minsar_FraudSentinel',
    __DIR__
);
