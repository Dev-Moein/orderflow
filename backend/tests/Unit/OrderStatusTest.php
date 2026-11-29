<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_allowed_and_disallowed_transitions_matrix(): void
    {
        $expectedAllowed = [
            OrderStatus::Pending->value => [OrderStatus::Confirmed, OrderStatus::Cancelled],
            OrderStatus::Confirmed->value => [OrderStatus::Processing, OrderStatus::Cancelled],
            OrderStatus::Processing->value => [OrderStatus::Shipped, OrderStatus::Cancelled],
            OrderStatus::Shipped->value => [OrderStatus::Delivered],
            OrderStatus::Delivered->value => [],
            OrderStatus::Cancelled->value => [],
        ];

        foreach (OrderStatus::cases() as $from) {
            $this->assertSame($expectedAllowed[$from->value], $from->allowedTransitions());

            foreach (OrderStatus::cases() as $to) {
                $shouldAllow = in_array($to, $expectedAllowed[$from->value], true);
                $this->assertSame(
                    $shouldAllow,
                    $from->canTransitionTo($to),
                    "Transition {$from->value} -> {$to->value} expectation mismatch."
                );
            }
        }
    }
}
