<?php

namespace Modules\Inventory\Exceptions;

class InsufficientStockException extends \RuntimeException
{
    public static function for(string $product, string $location, float $available, float $requested): self
    {
        return new self(sprintf(
            'Not enough stock of %s at %s: %s available, %s requested.',
            $product, $location, rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.') ?: '0',
            rtrim(rtrim(number_format($requested, 3, '.', ''), '0'), '.'),
        ));
    }
}
