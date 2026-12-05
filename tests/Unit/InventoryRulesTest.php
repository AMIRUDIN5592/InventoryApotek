<?php

namespace Tests\Unit;

use App\Services\InventoryRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InventoryRulesTest extends TestCase
{
    public function test_position_uses_open_orders_without_changing_stock_status(): void
    {
        $daily = [...array_fill(0, 30, 15), ...array_fill(0, 45, 10), ...array_fill(0, 15, 0)];

        $calculation = InventoryRules::minMax($daily, 5, null, 40, 0, null);
        $pending = InventoryRules::minMax($daily, 5, null, 40, 50, null);

        self::assertSame([10.0, 15, 25, 75, 125, 40, 85, 'low'], [
            $calculation['adu'], $calculation['mdu'], $calculation['ss'], $calculation['min'], $calculation['max'],
            $calculation['position'], $calculation['q'], $calculation['status'],
        ]);
        self::assertSame([90, 0, 'low'], [$pending['position'], $pending['q'], $pending['status']]);
    }

    #[DataProvider('stockBoundaries')]
    public function test_minmax_status_and_reorder_boundary(int $available, string $status, int $expected): void
    {
        $result = InventoryRules::minMax([5, 10, 15], '5', null, $available, 0, null);
        self::assertSame([$status, $expected], [$result['status'], $result['q']]);
    }

    public static function stockBoundaries(): array
    {
        return [[0, 'stockout', 125], [1, 'critical', 124], [25, 'critical', 100], [26, 'low', 99],
            [74, 'low', 51], [75, 'low', 50], [76, 'normal', 0], [125, 'normal', 0], [126, 'overstock', 0]];
    }

    public function test_only_final_operational_limits_are_rounded_up(): void
    {
        $result = InventoryRules::minMax([...array_fill(0, 9, 3), ...array_fill(0, 9, 2), ...array_fill(0, 72, 0)], 5, null, 60, 0, null);
        self::assertSame([12.5, 15.0, 17.5], array_values($result['raw']));
        self::assertSame([13, 15, 18, 'overstock', 0], [$result['ss'], $result['min'], $result['max'], $result['status'], $result['q']]);

        $fraction = InventoryRules::minMax([5, 5, 5], '4/3', null, 1, 0, null);
        self::assertSame([0, 7, 14], [$fraction['ss'], $fraction['min'], $fraction['max']]);
    }

    public function test_review_keeps_null_outputs_and_verified_stockout(): void
    {
        foreach ([
            [[1, 2], null, 1, null, 'review'],
            [[0, 0], 5, 0, null, 'stockout'],
            [[1, 2], 5, null, 'Gap', 'review'],
        ] as [$days, $lead, $available, $reason, $status]) {
            $result = InventoryRules::minMax($days, $lead, null, $available, 0, $reason);
            self::assertSame([null, null, null, null, $status], [$result['ss'], $result['min'], $result['max'], $result['q'], $result['status']]);
        }
    }

    #[DataProvider('fsnBoundaries')]
    public function test_fsn_classifies_only_valid_frequency(int $h, int $f, string $category, bool $rateVisible): void
    {
        $result = InventoryRules::fsn(90, $h, $f, 30, '50.00', null);
        self::assertSame($category, $result['category']);
        self::assertSame($rateVisible, $result['fr'] !== null);
    }

    public static function fsnBoundaries(): array
    {
        return [[90, 0, 'nonmoving', true], [90, 1, 'slow', true], [90, 44, 'slow', true],
            [90, 45, 'fast', true], [90, 46, 'fast', true], [90, 90, 'fast', true], [29, 20, 'unclassified', false],
            [0, 0, 'unclassified', false], [60, 0, 'unclassified', true], [90, 91, 'unclassified', false], [30, 15, 'fast', true]];
    }

    #[DataProvider('expiryBoundaries')]
    public function test_expiry_severity_uses_inclusive_boundaries(int $days, string $severity): void
    {
        self::assertSame($severity, InventoryRules::dte($days));
    }

    public static function expiryBoundaries(): array
    {
        return [[-1, 'expired'], [0, 'expiry'], [1, 'critical'], [30, 'critical'], [31, 'high'], [60, 'high'], [61, 'early'], [90, 'early'], [91, 'normal']];
    }

    public function test_recommendation_keeps_low_stock_visible_when_open_orders_cover_the_need(): void
    {
        $action = InventoryRules::recommendation('low', 'fast', 0, 50);
        self::assertSame(2, $action['priority']);
        self::assertStringContainsString('Pantau penerimaan PO aktif', $action['reason']);
    }
}
