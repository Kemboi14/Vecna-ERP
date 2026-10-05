<?php

namespace Modules\Sales\Exceptions;

/**
 * A sales workflow rule was broken (wrong status, over-allocation, credit limit...).
 * The message is safe to show to the user as-is.
 */
class SalesException extends \DomainException
{
}
