<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE INDEX order_items_product_history_index ON order_items(product_id);
            CREATE INDEX order_item_consumptions_ingredient_history_index ON order_item_consumptions(ingredient_id);
            CREATE INDEX orders_user_history_index ON orders(user_id);
            CREATE INDEX orders_customer_history_index ON orders(customer_id);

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
        DB::unprepared(<<<'SQL'
            DROP TRIGGER users_preserve_ticket_history;
            DROP TRIGGER customers_preserve_ticket_history;
            DROP TRIGGER ingredients_preserve_ticket_history;
            DROP TRIGGER products_preserve_ticket_history;
            DROP INDEX orders_user_history_index;
            DROP INDEX orders_customer_history_index;
            DROP INDEX order_item_consumptions_ingredient_history_index;
            DROP INDEX order_items_product_history_index;
            SQL);
    }
};
