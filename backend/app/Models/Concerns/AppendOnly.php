<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * History rows are corrected by adding new rows. This guards model events only,
 * not query builder updates.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        $reject = fn () => throw new LogicException(static::class.' records are append-only.');

        static::updating($reject);
        static::deleting($reject);
    }
}
