<?php

namespace App\Support\Database;

use Illuminate\Database\QueryException;

class ForeignKeyConstraintViolation
{
    public static function causedBy(QueryException $exception): bool
    {
        $errorInfo = $exception->errorInfo;
        if (! is_array($errorInfo) || count($errorInfo) < 3) {
            return false;
        }

        [$sqlState, $driverCode, $message] = $errorInfo;

        return ($sqlState === '23000' && (int) $driverCode === 1451)
            || ($sqlState === '23000' && in_array((int) $driverCode, [19, 787], true) && $message === 'FOREIGN KEY constraint failed')
            || $sqlState === '23503';
    }
}
