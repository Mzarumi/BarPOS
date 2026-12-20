<?php

declare(strict_types=1);

namespace App\Modules\Core\Traits;

use DomainException;

trait ImmutableLedgerTrait
{
    public static bool $allowControlledUpdate = false;

    public static function bootImmutableLedgerTrait(): void
    {
        static::updating(function ($model): void {
            if (! static::$allowControlledUpdate) {
                throw new DomainException(
                    class_basename($model).' records are immutable. Use a reversal or adjustment posting instead of editing.'
                );
            }
        });

        static::deleting(function ($model): void {
            throw new DomainException(
                class_basename($model).' records are immutable and cannot be deleted.'
            );
        });
    }

    /**
     * Execute a strictly controlled internal ledger link/application update.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withControlledUpdate(callable $callback): mixed
    {
        $previous = static::$allowControlledUpdate;
        static::$allowControlledUpdate = true;

        try {
            return $callback();
        } finally {
            static::$allowControlledUpdate = $previous;
        }
    }
}
