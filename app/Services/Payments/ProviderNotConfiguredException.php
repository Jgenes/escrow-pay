<?php

declare(strict_types=1);

namespace App\Services\Payments;

use RuntimeException;

/**
 * Thrown when a real payment adapter lacks credentials or an
 * environment that has not been provisioned yet. This is deliberate:
 * the platform must never fabricate payment results.
 */
class ProviderNotConfiguredException extends RuntimeException {}
