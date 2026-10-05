<?php

namespace Modules\Finance\Exceptions;

/**
 * A business-rule violation in the ledger (unbalanced entry, locked period, inactive account...).
 * Messages are written for end users.
 */
class AccountingException extends \DomainException
{
}
