<?php

declare(strict_types=1);

namespace App\Exceptions;

use InvalidArgumentException;

final class CustomerStatementException extends InvalidArgumentException
{
    public static function invalidRange(): self
    {
        return new self(__('udhar.statement_invalid_range'));
    }

    public static function tooManyRows(): self
    {
        return new self(__('udhar.statement_too_many_rows'));
    }
}
