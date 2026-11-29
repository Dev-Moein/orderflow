<?php

namespace App\Services;

use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use IntlCalendar;

class DashboardService
{
    private const BUSINESS_TIMEZONE = 'Asia/Tehran';

    private const CHART_DAYS = 14;

    private const TOP_PRODUCTS_LIMIT = 5;

    /**
     * @return array<string, mixed>
     */
    public function execute(int $shopId): array
    {
        $nowTehran = CarbonImmutable::now(self::BUSINESS_TIMEZONE);
        $boundaries = $this->resolveBoundaries($nowTehran);

        $breakdown = $this->fetchOrderStatusBreakdown($shopId);
        $summaryAggregates = $this->fetchSummaryAggregates($shopId, $boundaries);
        $salesChart = $this->fetchSalesChart($shopId, $nowTehran, $boundaries);
        $topProducts = $this->fetchTopProducts($shopId);

        return [
            'summary' => [
                'today_sales' => $summaryAggregates['today_sales'],
                'today_orders_count' => $summaryAggregates['today_orders_count'],
                'current_month_sales' => $summaryAggregates['current_month_sales'],
                'current_month_orders_count' => $summaryAggregates['current_month_orders_count'],
                'previous_month_sales' => $summaryAggregates['previous_month_sales'],
                'pending_orders_count' => $breakdown[OrderStatus::Pending->value],
                'delivered_orders_count' => $breakdown[OrderStatus::Delivered->value],
                'cancelled_orders_count' => $breakdown[OrderStatus::Cancelled->value],
            ],
            'order_status_breakdown' => $breakdown,
            'sales_chart' => $salesChart,
            'top_products' => $topProducts,
        ];
    }

    /**
     * @return array{
     *     today_start_utc: string,
     *     tomorrow_start_utc: string,
     *     current_month_start_utc: string,
     *     next_month_start_utc: string,
     *     previous_month_start_utc: string,
     *     chart_start_utc: string
     * }
     */
    private function resolveBoundaries(CarbonImmutable $nowTehran): array
    {
        $todayStartTehran = $nowTehran->startOfDay();
        $tomorrowStartTehran = $todayStartTehran->addDay();
        $chartStartTehran = $todayStartTehran->subDays(self::CHART_DAYS - 1);

        $calendar = $this->createPersianCalendar($nowTehran);
        $calendar->set(IntlCalendar::FIELD_DAY_OF_MONTH, 1);
        $calendar->set(IntlCalendar::FIELD_HOUR_OF_DAY, 0);
        $calendar->set(IntlCalendar::FIELD_MINUTE, 0);
        $calendar->set(IntlCalendar::FIELD_SECOND, 0);
        $calendar->set(IntlCalendar::FIELD_MILLISECOND, 0);

        $currentMonthStartUtc = $this->calendarToUtc($calendar);

        $nextMonthCalendar = clone $calendar;
        $nextMonthCalendar->add(IntlCalendar::FIELD_MONTH, 1);
        $nextMonthStartUtc = $this->calendarToUtc($nextMonthCalendar);

        $prevMonthCalendar = clone $calendar;
        $prevMonthCalendar->add(IntlCalendar::FIELD_MONTH, -1);
        $previousMonthStartUtc = $this->calendarToUtc($prevMonthCalendar);

        return [
            'today_start_utc' => $todayStartTehran->utc()->format('Y-m-d H:i:s'),
            'tomorrow_start_utc' => $tomorrowStartTehran->utc()->format('Y-m-d H:i:s'),
            'current_month_start_utc' => $currentMonthStartUtc->format('Y-m-d H:i:s'),
            'next_month_start_utc' => $nextMonthStartUtc->format('Y-m-d H:i:s'),
            'previous_month_start_utc' => $previousMonthStartUtc->format('Y-m-d H:i:s'),
            'chart_start_utc' => $chartStartTehran->utc()->format('Y-m-d H:i:s'),
        ];
    }

    private function createPersianCalendar(CarbonImmutable $tehranTime): IntlCalendar
    {
        $calendar = IntlCalendar::createInstance(
            new DateTimeZone(self::BUSINESS_TIMEZONE),
            'fa_IR@calendar=persian',
        );
        $calendar->setTime($tehranTime->getTimestamp() * 1000);

        return $calendar;
    }

    private function calendarToUtc(IntlCalendar $calendar): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestampMs(
            (int) $calendar->getTime(),
            self::BUSINESS_TIMEZONE,
        )->utc();
    }

    private function formatJalaliDate(CarbonImmutable $tehranDay): string
    {
        $calendar = $this->createPersianCalendar($tehranDay);

        return sprintf(
            '%04d-%02d-%02d',
            $calendar->get(IntlCalendar::FIELD_YEAR),
            $calendar->get(IntlCalendar::FIELD_MONTH) + 1,
            $calendar->get(IntlCalendar::FIELD_DAY_OF_MONTH),
        );
    }

    /**
     * @param  array<string, string>  $boundaries
     * @return array{
     *     today_sales: int,
     *     today_orders_count: int,
     *     current_month_sales: int,
     *     current_month_orders_count: int,
     *     previous_month_sales: int
     * }
     */
    private function fetchSummaryAggregates(int $shopId, array $boundaries): array
    {
        $row = DB::table('orders')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN total ELSE 0 END), 0) as today_sales,
                 COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END), 0) as today_orders_count,
                 COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN total ELSE 0 END), 0) as current_month_sales,
                 COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END), 0) as current_month_orders_count,
                 COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN total ELSE 0 END), 0) as previous_month_sales',
                [
                    $boundaries['today_start_utc'],
                    $boundaries['tomorrow_start_utc'],
                    $boundaries['today_start_utc'],
                    $boundaries['tomorrow_start_utc'],
                    $boundaries['current_month_start_utc'],
                    $boundaries['next_month_start_utc'],
                    $boundaries['current_month_start_utc'],
                    $boundaries['next_month_start_utc'],
                    $boundaries['previous_month_start_utc'],
                    $boundaries['current_month_start_utc'],
                ],
            )
            ->where('shop_id', $shopId)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('created_at', '>=', $boundaries['previous_month_start_utc'])
            ->where('created_at', '<', $boundaries['next_month_start_utc'])
            ->first();

        return [
            'today_sales' => (int) ($row->today_sales ?? 0),
            'today_orders_count' => (int) ($row->today_orders_count ?? 0),
            'current_month_sales' => (int) ($row->current_month_sales ?? 0),
            'current_month_orders_count' => (int) ($row->current_month_orders_count ?? 0),
            'previous_month_sales' => (int) ($row->previous_month_sales ?? 0),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function fetchOrderStatusBreakdown(int $shopId): array
    {
        $breakdown = [];
        foreach (OrderStatus::cases() as $status) {
            $breakdown[$status->value] = 0;
        }

        $counts = DB::table('orders')
            ->select('status', DB::raw('COUNT(*) as aggregate_count'))
            ->where('shop_id', $shopId)
            ->groupBy('status')
            ->pluck('aggregate_count', 'status');

        foreach ($counts as $statusValue => $count) {
            if (array_key_exists((string) $statusValue, $breakdown)) {
                $breakdown[(string) $statusValue] = (int) $count;
            }
        }

        return $breakdown;
    }

    /**
     * @param  array<string, string>  $boundaries
     * @return array<int, array{date: string, orders_count: int, sales: int}>
     */
    private function fetchSalesChart(
        int $shopId,
        CarbonImmutable $nowTehran,
        array $boundaries,
    ): array {
        $rows = DB::table('orders')
            ->selectRaw(
                "DATE(CONVERT_TZ(created_at, '+00:00', '+03:30')) as tehran_date,
                 COUNT(*) as orders_count,
                 COALESCE(SUM(total), 0) as sales",
            )
            ->where('shop_id', $shopId)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('created_at', '>=', $boundaries['chart_start_utc'])
            ->where('created_at', '<', $boundaries['tomorrow_start_utc'])
            ->groupBy('tehran_date')
            ->get()
            ->keyBy('tehran_date');

        $todayStartTehran = $nowTehran->startOfDay();
        $chart = [];

        for ($offset = self::CHART_DAYS - 1; $offset >= 0; $offset--) {
            $dayTehran = $todayStartTehran->subDays($offset);
            $gregorianKey = $dayTehran->format('Y-m-d');
            $dayRow = $rows->get($gregorianKey);

            $chart[] = [
                'date' => $this->formatJalaliDate($dayTehran),
                'orders_count' => (int) ($dayRow->orders_count ?? 0),
                'sales' => (int) ($dayRow->sales ?? 0),
            ];
        }

        return $chart;
    }

    /**
     * @return array<int, array{product_id: int|null, product_name: string, total_quantity: int, total_sales: int}>
     */
    private function fetchTopProducts(int $shopId): array
    {
        // Key non-null product_id rows by product_id and deleted (NULL product_id) snapshots
        // by order_items.id so unrelated hard-deleted products sharing a name are not merged.
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->selectRaw(
                "CASE
                    WHEN order_items.product_id IS NOT NULL THEN CONCAT('p:', order_items.product_id)
                    ELSE CONCAT('d:', order_items.id)
                END as group_key,
                order_items.product_id,
                MAX(order_items.product_name) as product_name,
                SUM(order_items.quantity) as total_quantity,
                SUM(order_items.line_total) as total_sales",
            )
            ->where('orders.shop_id', $shopId)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->groupBy('group_key', 'order_items.product_id')
            ->orderByDesc('total_quantity')
            ->orderByDesc('total_sales')
            ->limit(self::TOP_PRODUCTS_LIMIT)
            ->get();

        return $rows->map(fn (object $row): array => [
            'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
            'product_name' => (string) $row->product_name,
            'total_quantity' => (int) $row->total_quantity,
            'total_sales' => (int) $row->total_sales,
        ])->all();
    }
}
