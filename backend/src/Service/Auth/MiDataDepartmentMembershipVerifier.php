<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\Department;
use App\Entity\User;
use App\Repository\ExternalIdentityRepository;
use App\Repository\ExternalStructureIdentityRepository;

class MiDataDepartmentMembershipVerifier
{
    public function __construct(
        private readonly ExternalIdentityRepository $externalIdentities,
        private readonly ExternalStructureIdentityRepository $structureIdentities,
        private readonly HitobitoRoleLookup $roleLookup,
        private readonly HitobitoParentChainResolver $parentChainResolver,
    ) {}

    public function verify(
        User $user,
        Department $department,
        ?HitobitoOAuthSession $session,
    ): MiDataDepartmentVerificationResult {
        $identity = $this->externalIdentities->findOneBy([
            'user' => $user,
            'provider' => 'midata',
        ]);
        if ($identity === null) {
            return new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::NOT_APPLICABLE);
        }

        $mappings = array_values(array_filter(
            $this->structureIdentities->findByDepartment($department),
            static fn ($mapping): bool => $mapping->getProvider() === 'midata'
                && $mapping->getDepartment() === $department
                && $mapping->getGroup() === null
                && $mapping->getOrganisation() === null,
        ));
        if ($mappings === []) {
            return new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::NOT_APPLICABLE);
        }
        if (count($mappings) !== 1 || $mappings[0]->getExternalGroupId() === '') {
            return new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::UNAVAILABLE);
        }

        if (
            $session === null
            || $session->provider !== 'midata'
            || $session->accessToken === ''
            || !hash_equals($identity->getExternalUserId(), $session->userInfo->subject)
        ) {
            return new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::UNAVAILABLE);
        }

        return $this->verifyExternalGroup($identity->getExternalUserId(), $mappings[0]->getExternalGroupId(), $session);
    }

    /**
     * Any active role of the person in the MiData Abteilung or one of its sub-groups confirms the membership. Also
     * used for an Abteilung that has no eMatChef department yet; the caller checks identity and session first.
     */
    public function verifyExternalGroup(
        string $externalPersonId,
        string $externalGroupId,
        HitobitoOAuthSession $session,
    ): MiDataDepartmentVerificationResult {
        $skippedFailure = null;
        try {
            $roles = $this->roleLookup->getRolesForPerson('midata', $session->accessToken, $externalPersonId);
            $today = new \DateTimeImmutable('today');
            $verifiedRoles = [];
            foreach ($roles as $role) {
                if ($role->personId !== $externalPersonId || !$role->isActiveOn($today)) {
                    continue;
                }
                try {
                    $isInDepartment = $role->groupId === $externalGroupId
                        || $this->parentChainResolver->isDescendantOrSelfForVerification(
                            'midata',
                            $role->groupId,
                            $externalGroupId,
                            $session->accessToken,
                        );
                } catch (HitobitoApiException $exception) {
                    // A failing lookup of a supported department role (mw, dc) always makes the result unavailable.
                    if (MiDataSupportedRoleCatalog::isSupported($role->type)) {
                        throw $exception;
                    }
                    // Any other role is skipped; the failure only matters if no other role confirms the membership.
                    $skippedFailure ??= $exception;
                    continue;
                }
                if ($isInDepartment) {
                    $current = $verifiedRoles[$role->groupId] ?? null;
                    if (
                        $current === null
                        || MiDataSupportedRoleCatalog::outranks($role->type, $current->type)
                    ) {
                        $verifiedRoles[$role->groupId] = $role;
                    }
                }
            }
            if ($verifiedRoles !== []) {
                $verifiedRoles = array_values($verifiedRoles);

                return new MiDataDepartmentVerificationResult(
                    MiDataDepartmentVerificationStatus::CONFIRMED,
                    $verifiedRoles[0],
                    $verifiedRoles,
                    $externalGroupId,
                    $externalPersonId,
                );
            }
            if ($skippedFailure !== null) {
                throw $skippedFailure;
            }
        } catch (HitobitoApiException) {
            return new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::UNAVAILABLE);
        }

        return new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::NOT_CONFIRMED);
    }
}
