<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Department;
use App\Entity\RepairOrder;
use PHPUnit\Framework\TestCase;

class RepairOrderTest extends TestCase
{
    public function testFullFlowWithCostCapApproval(): void
    {
        $order = $this->order();
        $order->setCostCap('300.00');

        $order->transition('department', RepairOrder::STATUS_SUBMITTED);
        self::assertNotNull($order->getSubmittedAt());
        $order->transition('supplier', RepairOrder::STATUS_RECEIVED);

        $order->applyEstimate('250.00');
        self::assertSame(RepairOrder::STATUS_RECEIVED, $order->getStatus(), 'unter dem Kostendach keine Rückfrage');
        $order->transition('supplier', RepairOrder::STATUS_IN_PROGRESS);

        $order->applyEstimate('300.01');
        self::assertSame(RepairOrder::STATUS_QUOTE_NEEDED, $order->getStatus());
        self::assertFalse($order->canTransition('supplier', RepairOrder::STATUS_SHIPPED), 'Firma wartet auf Freigabe');

        $order->transition('department', RepairOrder::STATUS_IN_PROGRESS);
        self::assertSame('300.01', $order->getCostCap(), 'Freigabe übernimmt die Schätzung als Kostendach');

        $order->transition('supplier', RepairOrder::STATUS_SHIPPED);
        $order->transition('department', RepairOrder::STATUS_COMPLETED);
        self::assertNotNull($order->getCompletedAt());
        self::assertFalse($order->isOpen());
    }

    public function testEstimateBackUnderCapResumesWork(): void
    {
        $order = $this->order();
        $order->setCostCap('100.00');
        $order->transition('department', RepairOrder::STATUS_SUBMITTED);
        $order->transition('supplier', RepairOrder::STATUS_RECEIVED);
        $order->applyEstimate('150.00');
        $order->applyEstimate('90.00');
        self::assertSame(RepairOrder::STATUS_IN_PROGRESS, $order->getStatus());
    }

    public function testWithoutCostCapNoApprovalAndSidesAreSeparated(): void
    {
        $order = $this->order();
        self::assertFalse($order->canTransition('supplier', RepairOrder::STATUS_SUBMITTED));
        $order->transition('department', RepairOrder::STATUS_SUBMITTED);
        self::assertFalse($order->canTransition('department', RepairOrder::STATUS_RECEIVED));
        $order->transition('supplier', RepairOrder::STATUS_RECEIVED);
        $order->applyEstimate('9999.00');
        self::assertSame(RepairOrder::STATUS_RECEIVED, $order->getStatus());

        $this->expectException(\DomainException::class);
        $order->transition('department', RepairOrder::STATUS_CANCELLED);
    }

    public function testEstimateOnlyOnAcceptedOrders(): void
    {
        $this->expectException(\DomainException::class);
        $this->order()->applyEstimate('10.00');
    }

    private function order(): RepairOrder
    {
        return new RepairOrder($this->createMock(Department::class), null, null);
    }
}
