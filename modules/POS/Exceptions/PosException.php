<?php

namespace Modules\POS\Exceptions;

/**
 * Business-rule violation at the till (closed shift, underpayment, discount limit...).
 * Messages are written for the cashier and are safe to show in the UI.
 */
class PosException extends \RuntimeException
{
}
