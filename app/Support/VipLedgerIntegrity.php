<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;

final class VipLedgerIntegrity
{
    public static function read(array $customer): ?string
    {
        $opening = self::integer($customer['points_opening_balance'], 0);
        $current = self::integer($customer['points'], 0);
        $version = self::integer($customer['points_version'] ?? null, 0, PHP_INT_MAX - 1);
        $openedAt = $customer['points_opening_at'];
        if ($opening === null || $current === null || $version === null || ! $openedAt) {
            return null;
        }

        $head = hash('sha256', json_encode(['ignoto.vip.v1', (int) $customer['id'], $opening, $openedAt], JSON_THROW_ON_ERROR));
        $balance = $opening;
        $audited = false;
        foreach (DB::table('vip_point_movements')->where('customer_id', $customer['id'])->orderBy('id')->cursor() as $entry) {
            $points = self::integer($entry->points, -Customer::MAX_POINTS);
            if (! $points) {
                return null;
            }

            if ($entry->legacy) {
                if ($audited || $entry->balance_before !== null || $entry->balance_after !== null) {
                    return null;
                }
            } else {
                $audited = true;
                $before = self::integer($entry->balance_before, 0);
                $after = self::integer($entry->balance_after, 0);
                if ($before !== $balance || $after === null || $after !== $balance + $points) {
                    return null;
                }
                $balance = $after;
            }

            $head = self::append($head, (array) $entry);
        }

        return $current === $balance ? $head : null;
    }

    public static function append(string $head, array $entry): string
    {
        $fields = [];
        foreach (['id', 'customer_id', 'order_id', 'user_id', 'order_state_change_id', 'points', 'balance_before', 'balance_after'] as $field) {
            $fields[] = isset($entry[$field]) ? (int) $entry[$field] : null;
        }
        foreach (['type', 'reason', 'created_at', 'updated_at'] as $field) {
            $fields[] = $entry[$field] ?? null;
        }
        $fields[] = (bool) ($entry['legacy'] ?? false);

        return hash('sha256', $head.json_encode($fields, JSON_THROW_ON_ERROR));
    }

    public static function seal(string $head, int $version): string
    {
        return hash('sha256', $head.':'.$version);
    }

    private static function integer(mixed $value, int $minimum, int $maximum = Customer::MAX_POINTS): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum, 'max_range' => $maximum]]);

        return $parsed === false ? null : $parsed;
    }
}
