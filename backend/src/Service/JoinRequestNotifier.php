<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AdminJoinRequest;
use App\Entity\Department;
use App\Entity\JoinRequest;
use App\Entity\User;

interface JoinRequestNotifier
{
    public function notifyJoinRequestCreated(JoinRequest $joinRequest): void;

    public function notifyAdminJoinRequestCreated(AdminJoinRequest $adminRequest): void;

    /**
     * Informs the department's managers that a MiData-confirmed Materialwart/Abteilungsleitung joined directly.
     */
    public function notifyMiDataManagerJoined(User $user, Department $department): void;

    /**
     * Informs the organisation admins that a MiData-confirmed Materialwart/Abteilungsleitung set up a new Abteilung.
     */
    public function notifyMiDataDepartmentCreated(User $user, Department $department): void;
}
