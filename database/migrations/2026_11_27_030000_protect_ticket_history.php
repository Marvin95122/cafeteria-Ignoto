<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // PostgreSQL puede garantizar la conservación del historial con sus propias FK.
    private function postgresHistory(bool $protect): void
    {
        foreach ([
            ['order_items', 'product_id', 'products', 'CASCADE'],
            ['orders', 'user_id', 'users', 'CASCADE'],
            ['orders', 'customer_id', 'customers', 'SET NULL'],
            ['cash_registers', 'user_id', 'users', 'CASCADE'],
            ['cash_registers', 'closed_by', 'users', 'SET NULL'],
            ['cash_register_adjustments', 'user_id', 'users', 'CASCADE'],
        ] as [$table, $column, $parent, $previous]) {
            $action = $protect ? 'RESTRICT' : $previous;
            $key = "{$table}_{$column}_foreign";
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$key},
                ADD CONSTRAINT {$key} FOREIGN KEY ({$column}) REFERENCES {$parent}(id) ON DELETE {$action}");
        }

        if ($protect) {
            DB::statement('ALTER TABLE order_item_consumptions ADD CONSTRAINT consumption_ingredient_history
                FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT');
        } else {
            DB::statement('ALTER TABLE order_item_consumptions DROP CONSTRAINT consumption_ingredient_history');
        }
    }

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE INDEX order_items_product_history_index ON order_items(product_id);
            CREATE INDEX order_item_consumptions_ingredient_history_index ON order_item_consumptions(ingredient_id);
            CREATE INDEX orders_user_history_index ON orders(user_id);
            CREATE INDEX orders_customer_history_index ON orders(customer_id);

            SQL);

        if (DB::getDriverName() === 'pgsql') {
            $this->postgresHistory(true);

            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER products_preserve_ticket_history BEFORE DELETE ON products
            WHEN EXISTS (SELECT 1 FROM order_items WHERE product_id = OLD.id)
            BEGIN SELECT RAISE(ABORT, 'El producto tiene historial de ventas'); END;

            CREATE TRIGGER ingredients_preserve_ticket_history BEFORE DELETE ON ingredients
            WHEN EXISTS (SELECT 1 FROM order_item_consumptions WHERE ingredient_id = OLD.id)
            BEGIN SELECT RAISE(ABORT, 'El ingrediente tiene consumo histórico'); END;

            CREATE TRIGGER customers_preserve_ticket_history BEFORE DELETE ON customers
            WHEN EXISTS (SELECT 1 FROM orders WHERE customer_id = OLD.id)
            BEGIN SELECT RAISE(ABORT, 'El cliente tiene historial de ventas'); END;

            CREATE TRIGGER users_preserve_ticket_history BEFORE DELETE ON users
            WHEN EXISTS (SELECT 1 FROM orders WHERE user_id = OLD.id OR cancelled_by = OLD.id)
              OR EXISTS (SELECT 1 FROM cash_registers WHERE user_id = OLD.id OR closed_by = OLD.id)
              OR EXISTS (SELECT 1 FROM cash_register_adjustments WHERE user_id = OLD.id)
            BEGIN SELECT RAISE(ABORT, 'El usuario tiene historial de ventas o cortes'); END;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->postgresHistory(false);
        } else {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER users_preserve_ticket_history;
                DROP TRIGGER customers_preserve_ticket_history;
                DROP TRIGGER ingredients_preserve_ticket_history;
                DROP TRIGGER products_preserve_ticket_history;
                SQL);
        }

        DB::unprepared(<<<'SQL'
            DROP INDEX orders_user_history_index;
            DROP INDEX orders_customer_history_index;
            DROP INDEX order_item_consumptions_ingredient_history_index;
            DROP INDEX order_items_product_history_index;
            SQL);
    }
};
