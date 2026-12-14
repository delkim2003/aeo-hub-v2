<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Exception;

/**
 * Exception thrown when a credit redemption operation fails for a domain reason.
 *
 * Examples: reward not available, redemption already pending, insufficient
 * credits. The message is safe to display to end users.
 */
final class CreditRedeemException extends \RuntimeException {

}
