<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Api;

/**
 * A write request got no answer (timeout, broken connection): the platform may or may not have
 * applied it, so callers must not blindly retry.
 */
final class OutcomeUnknownException extends NetworkException
{
}
