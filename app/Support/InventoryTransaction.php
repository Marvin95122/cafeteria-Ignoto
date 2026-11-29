<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

final class InventoryTransaction
{
    public static function run(Closure $operation): mixed
    {
        $connection = DB::connection();
        $level = $connection->transactionLevel();

        // Incluye BEGIN y COMMIT en cada intento. SQLite puede conservar la
        // transacción abierta tras un COMMIT ocupado.
        for ($attempt = 1; ; $attempt++) {
            $committing = false;

            try {
                $connection->beginTransaction();
                $result = $operation();
                $committing = true;
                $connection->commit();

                return $result;
            } catch (Throwable $exception) {
                if ($connection->transactionLevel() > $level) {
                    $connection->rollBack($level);
                } elseif ($committing) {
                    // Un callback posterior al COMMIT no debe provocar otro cobro.
                    throw $exception;
                }

                if (! app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($exception)) {
                    throw $exception;
                }

                if ($attempt === 3 || $level > 0) {
                    throw new ConflictHttpException(
                        'Otra operación está actualizando el inventario o el saldo. Intenta de nuevo.',
                        $exception
                    );
                }

                usleep(30_000 * $attempt);
            }
        }
    }
}
