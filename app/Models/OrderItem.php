<?php

namespace App\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    use UsesUtcTimestamps;

    // La participación por producto debe conciliar con el total neto de los tickets.
    public const NET_SALES_SQL = 'ROUND(SUM(order_items.subtotal - order_items.discount_share), 2)';

    protected $fillable = [
        'order_id', 
        'product_id', 
        'quantity', 
        'unit_price', 
        'subtotal', 
        'discount_share',
        'extras',
        'product_name',
        'manual_stock_units',
    ];

    // Convierte automaticamente el texto JSON de la base de datos a un Array de PHP
    protected $casts = [
        'extras' => 'array',
    ];

    public function consumptions(): HasMany
    {
        return $this->hasMany(OrderItemConsumption::class);
    }

    public function getSoldUnitTotalAttribute(): string
    {
        $subtotal = Decimal::hundredths($this->subtotal) ?? 0;

        return Decimal::format(intdiv($subtotal, max(1, $this->quantity)));
    }

    // Relacion: Este detalle pertenece a una orden general
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    // Relacion: Este detalle pertenece a un producto especifico del catalogo
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
