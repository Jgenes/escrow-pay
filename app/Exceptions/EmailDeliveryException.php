<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised when an outbound email cannot be handed to the mail transport.
 * Carries a message that is safe to show to the end user; the underlying
 * transport error is logged separately for operators.
 */
class EmailDeliveryException extends RuntimeException {}
