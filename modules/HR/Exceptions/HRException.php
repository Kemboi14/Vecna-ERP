<?php

namespace Modules\HR\Exceptions;

/**
 * A business-rule violation in HR or payroll (insufficient leave balance, run already
 * approved, plan employee limit reached...). Messages are written for end users.
 */
class HRException extends \DomainException
{
}
