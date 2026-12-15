<?php

declare(strict_types=1);

namespace App\Tests\Service\Workshop;

use App\Entity\SupplierCompany;
use App\Entity\WorkshopTicket;
use App\Service\Workshop\WorkshopSendToSupplierService;
use App\Service\Workshop\WorkshopTicketCompletionException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WorkshopSendToSupplierServiceTest extends TestCase
{
    public function testActiveSupplierReceivesTicket(): void
    {
        $ticket = $this->ticketFor($this->supplier(SupplierCompany::STATUS_ACTIVE));

        $changes = (new WorkshopSendToSupplierService())->send($ticket);

        self::assertSame(WorkshopTicket::PHASE_AWAITING_QUOTE, $ticket->getPhase());
        self::assertTrue($changes['sent_to_supplier']);
    }

    #[DataProvider('inactiveStatuses')]
    public function testInactiveSupplierIsRejected(string $status): void
    {
        $ticket = $this->ticketFor($this->supplier($status));

        try {
            (new WorkshopSendToSupplierService())->send($ticket);
            self::fail('Exception erwartet');
        } catch (WorkshopTicketCompletionException $e) {
            self::assertSame('supplier_not_active', $e->errorCode);
        }
        self::assertNull($ticket->getPhase());
    }

    /** @return iterable<string, array{string}> */
    public static function inactiveStatuses(): iterable
    {
        yield 'pending' => [SupplierCompany::STATUS_PENDING];
        yield 'suspended' => [SupplierCompany::STATUS_SUSPENDED];
    }

    public function testActiveSupplierWithoutRepairsCapabilityIsRejected(): void
    {
        $supplier = $this->supplier(SupplierCompany::STATUS_ACTIVE)->setCapabilities([]);

        $this->expectException(WorkshopTicketCompletionException::class);
        $this->expectExceptionMessage('Reparatur-Capability');
        (new WorkshopSendToSupplierService())->send($this->ticketFor($supplier));
    }

    public function testIsActiveOnlyForActiveStatus(): void
    {
        self::assertTrue($this->supplier(SupplierCompany::STATUS_ACTIVE)->isActive());
        self::assertFalse($this->supplier(SupplierCompany::STATUS_PENDING)->isActive());
        self::assertFalse($this->supplier(SupplierCompany::STATUS_SUSPENDED)->isActive());
    }

    private function supplier(string $status): SupplierCompany
    {
        return (new SupplierCompany())
            ->setId('sc_test_repair')
            ->setStatus($status)
            ->setCapabilities([SupplierCompany::CAPABILITY_REPAIRS]);
    }

    private function ticketFor(SupplierCompany $supplier): WorkshopTicket
    {
        return (new WorkshopTicket())
            ->setStrategy(WorkshopTicket::STRATEGY_EXTERNAL_REPAIR)
            ->setStatus(WorkshopTicket::STATUS_OPEN)
            ->setAssignedToSupplierCompany($supplier);
    }
}
