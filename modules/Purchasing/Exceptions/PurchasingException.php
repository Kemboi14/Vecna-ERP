<?php

namespace Modules\Purchasing\Exceptions;

/**
 * A purchasing rule was broken (over-receipt, over-billing, duplicate supplier invoice, wrong status...).
 * Messages are written for end users and are shown as-is in the UI.
 */
class PurchasingException extends \RuntimeException
{
}
