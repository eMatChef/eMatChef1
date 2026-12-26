<template>
  <div class="users-settings" :class="{ 'users-settings--embedded': embedded }">
    <!-- Header (auf eigener Settings-Seite) -->
    <div v-if="!embedded && !hideHeader" class="page-header">
      <div>
        <h2 class="settings-title">{{ t('settings.departmentUsers.title') }}</h2>
        <p class="settings-description">{{ t('settings.departmentUsers.subtitle') }}</p>
      </div>
    </div>

    <Transition name="users-settings-reveal" mode="out-in">
      <UsersSettingsSkeleton
        v-if="isLoading"
        key="loading"
        :embedded="embedded"
        :is-grossanlass="isGrossanlassDept"
        :open-members="membersAccordionOpen"
        :message="t('settings.departmentUsers.loading')"
      />

      <div v-else key="content" class="users-settings-content">
        <div v-if="!embedded" class="members-toolbar">
          <span v-if="members.length > 0" class="members-count" aria-live="polite">
            <strong>{{ gaTable ? filteredMembers.length : members.length }}</strong>
            {{ gaTable && filteredMembers.length !== members.length
              ? t('settings.departmentUsers.statsUsersOf', { total: members.length })
              : t('settings.departmentUsers.statsUsers') }}
          </span>
          <span v-else class="members-count members-count--empty"></span>
          <EButton
            variant="primary"
            data-onboarding="settings-user-add"
            @click="openAddModal()"
          >
            <v-icon icon="mdi-account-plus" start :size="20" />
            {{ t('settings.departmentUsers.addUser') }}
          </EButton>
        </div>

    <details
      v-if="canEditRoleLabels && !isGrossanlassDept"
      class="members-accordion"
    >
      <summary class="members-accordion__summary">
        {{ t('settings.departmentUsers.roleLabelsTitle') }}
      </summary>
      <div class="members-accordion__body">
        <p class="role-labels-hint">{{ t('settings.departmentUsers.roleLabelsHint') }}</p>
        <div class="role-labels-grid">
          <AutoSaveField
            v-model="roleLabelForm.l1"
            :baseline="roleLabelBaselines.l1"
            :label="t('settings.departmentUsers.roleLabels.l1')"
            :placeholder="t('settings.departmentUsers.roles.l1')"
            :save="(v) => saveRoleLabelField('l1', v)"
          />
          <AutoSaveField
            v-model="roleLabelForm.l2"
            :baseline="roleLabelBaselines.l2"
            :label="t('settings.departmentUsers.roleLabels.l2')"
            :placeholder="t('settings.departmentUsers.roles.l2')"
            :save="(v) => saveRoleLabelField('l2', v)"
          />
          <AutoSaveField
            v-model="roleLabelForm.l3"
            :baseline="roleLabelBaselines.l3"
            :label="t('settings.departmentUsers.roleLabels.l3')"
            :placeholder="t('settings.departmentUsers.roles.l3')"
            :save="(v) => saveRoleLabelField('l3', v)"
          />
        </div>
      </div>
    </details>

    <details
      v-if="canManagePendingInvites && (isLoadingPendingInvites || visiblePendingInvites.length > 0)"
      class="members-accordion"
      :open="pendingInvitesAccordionOpen"
      @toggle="onPendingInvitesAccordionToggle"
    >
      <summary class="members-accordion__summary">
        {{
          openPendingInviteCount > 0
            ? t('settings.departmentUsers.pendingInvitesTitleCount', { n: openPendingInviteCount })
            : t('settings.departmentUsers.pendingInvitesTitle')
        }}
      </summary>
      <div class="members-accordion__body">
        <p v-if="pendingInvitesError" class="pending-error">{{ pendingInvitesError }}</p>
        <p v-else-if="isLoadingPendingInvites" class="pending-muted">{{ t('settings.departmentUsers.pendingLoading') }}</p>
        <ul v-else-if="visiblePendingInvites.length > 0" class="pending-list">
          <li v-for="invite in visiblePendingInvites" :key="invite.id" class="pending-item">
            <div class="pending-item-main">
              <span class="pending-email">{{ invite.email }}</span>
              <span v-if="invite.user_name" class="pending-user-name">{{ invite.user_name }}</span>
              <span
                class="invite-status-badge"
                :class="{
                  'invite-status-badge--accepted': isInviteAccepted(invite),
                  'invite-status-badge--pending': isInviteOpen(invite),
                  'invite-status-badge--declined': isInviteDeclined(invite),
                }"
              >
                {{
                  isInviteAccepted(invite)
                    ? t('settings.departmentUsers.inviteStatusAccepted')
                    : isInviteDeclined(invite)
                      ? t('settings.departmentUsers.inviteStatusDeclined')
                      : t('settings.departmentUsers.inviteStatusPending')
                }}
              </span>
              <span v-if="invite.user_registered && isInviteOpen(invite)" class="invite-registered-hint">
                {{ t('settings.departmentUsers.inviteUserRegistered') }}
              </span>
              <span class="pending-role">{{ getRoleLabel(invite.role) }}</span>
              <span v-if="isInviteAccepted(invite) && invite.accepted_at" class="invite-accepted-at">
                {{ t('settings.departmentUsers.inviteAcceptedAt', { date: formatInviteDate(invite.accepted_at) }) }}
              </span>
            </div>
            <div class="pending-item-actions">
              <EButton
                v-if="isInviteOpen(invite)"
                variant="secondary"
                size="small"
                :disabled="resendingInviteId === invite.id"
                :loading="resendingInviteId === invite.id"
                @click.stop="resendPendingInviteItem(invite)"
              >
                {{ t('settings.departmentUsers.resendInvite') }}
              </EButton>
              <EButton
                variant="secondary"
                size="small"
                :disabled="resendingInviteId === invite.id"
                @click.stop="removePendingInviteItem(invite.id)"
              >
                {{ isInviteOpen(invite) ? t('common.delete') : t('settings.departmentUsers.inviteDismiss') }}
              </EButton>
            </div>
          </li>
        </ul>
        <p v-else class="pending-muted">{{ t('settings.departmentUsers.pendingNone') }}</p>
      </div>
    </details>

    <details
      v-if="canManagePendingInvites && (isLoadingPendingJoinRequests || visiblePendingJoinRequests.length > 0)"
      class="members-accordion"
      :open="pendingJoinRequestsAccordionOpen"
      @toggle="onPendingJoinRequestsAccordionToggle"
    >
      <summary class="members-accordion__summary">
        {{
          visiblePendingJoinRequests.length > 0
            ? t('settings.departmentUsers.pendingJoinRequestsTitleCount', { n: visiblePendingJoinRequests.length })
            : t('settings.departmentUsers.pendingJoinRequestsTitle')
        }}
      </summary>
      <div class="members-accordion__body">
        <p v-if="pendingJoinRequestsError" class="pending-error">{{ pendingJoinRequestsError }}</p>
        <p v-else-if="isLoadingPendingJoinRequests" class="pending-muted">{{ t('settings.departmentUsers.pendingJoinRequestsLoading') }}</p>
        <ul v-else-if="visiblePendingJoinRequests.length > 0" class="pending-list">
          <li v-for="jr in visiblePendingJoinRequests" :key="jr.id" class="pending-item">
            <div class="pending-item-main">
              <span class="pending-email">{{ jr.name }}</span>
              <span v-if="jr.email" class="pending-user-name">{{ jr.email }}</span>
              <span v-if="jr.midata_verified" class="pending-midata-badge">{{ t('settings.departmentUsers.pendingJoinMidataVerified') }}</span>
              <p v-if="jr.message" class="pending-join-message">{{ t('settings.departmentUsers.pendingJoinMessage', { text: jr.message }) }}</p>
            </div>
            <div class="pending-join-actions">
              <EButton variant="primary" size="small" type="button" @click="decidePendingJoin(jr.id, 'approved')">
                {{ t('settings.departmentUsers.pendingJoinApprove') }}
              </EButton>
              <EButton variant="secondary" size="small" type="button" @click="decidePendingJoin(jr.id, 'rejected')">
                {{ t('settings.departmentUsers.pendingJoinReject') }}
              </EButton>
            </div>
          </li>
        </ul>
        <p v-else class="pending-muted">{{ t('settings.departmentUsers.pendingJoinRequestsNone') }}</p>
      </div>
    </details>

    <!-- Suche direkt oberhalb der Benutzerliste (nur auf eigener Seite) -->
    <div
      v-if="!embedded && !gaTable && (members.length > 3 || showSearchForTour)"
      class="search-bar"
      data-onboarding="settings-user-search"
    >
      <div class="search-box">
        <ESearchField
          v-model="searchQuery"
          :label="t('settings.departmentUsers.searchPlaceholder')"
        />
      </div>
    </div>

    <div v-if="error" class="users-settings-error">
      <v-alert type="error" variant="tonal" :text="error" />
      <EButton variant="secondary" class="mt-3" @click="loadMembers">{{ t('common.retry') }}</EButton>
    </div>

    <!-- GA-Helfer: Der Helferpool (Konto- und externe Helfer) ersetzt die Mitgliederliste. -->
    <slot
      v-else-if="memberScope === 'helpers' && $slots.helpers"
      name="helpers"
      :open-add-user="openAddModal"
    />

    <component
      :is="gaTable ? 'div' : 'details'"
      v-else
      :class="gaTable ? 'members-flat' : 'members-accordion'"
      v-bind="gaTable ? {} : { open: membersAccordionOpen, onToggle: onMembersAccordionToggle }"
    >
      <summary v-if="!gaTable" class="members-accordion__summary">
        {{
          members.length > 0
            ? t('settings.departmentUsers.membersListTitleCount', { n: members.length })
            : t('settings.departmentUsers.membersListTitle')
        }}
      </summary>
      <div class="members-accordion__body">
        <div v-if="canManagePendingInvites && !(gaTable && !embedded)" class="members-toolbar members-toolbar--in-accordion">
          <span v-if="members.length > 0" class="members-count" aria-live="polite">
            <strong>{{ gaTable ? filteredMembers.length : members.length }}</strong>
            {{ gaTable && filteredMembers.length !== members.length
              ? t('settings.departmentUsers.statsUsersOf', { total: members.length })
              : t('settings.departmentUsers.statsUsers') }}
          </span>
          <span v-else class="members-count members-count--empty"></span>
          <EButton
            variant="primary"
            :size="embedded ? 'small' : undefined"
            data-onboarding="settings-user-add"
            @click="openAddModal()"
          >
            <v-icon icon="mdi-account-plus" start :size="embedded ? 18 : 20" />
            {{ t('settings.departmentUsers.addUser') }}
          </EButton>
        </div>

        <div
          v-if="gaTable || members.length > 3 || showSearchForTour"
          class="search-bar search-bar--in-accordion"
          data-onboarding="settings-user-search"
        >
          <div class="search-box">
            <ESearchField
              v-model="searchQuery"
              :label="t('settings.departmentUsers.searchPlaceholder')"
            />
          </div>
          <template v-if="gaTable">
            <ESelect
              v-model="roleFilter"
              class="members-filter"
              :items="roleFilterItems"
              :label="t('settings.departmentUsers.filterRole')"
              clearable
              hide-details
            />
            <ESelect
              v-model="ressortFilter"
              class="members-filter"
              :items="ressortFilterItems"
              :label="t('settings.departmentUsers.filterRessort')"
              clearable
              hide-details
            />
          </template>
        </div>

        <EEmptyState
          v-if="members.length === 0"
          variant="create"
          :title="t('settings.departmentUsers.emptyTitle')"
          :description="emptyStateDescription"
        >
          <template #actions>
            <EButton @click="openAddModal()">{{ t('settings.departmentUsers.emptyCta') }}</EButton>
          </template>
        </EEmptyState>

        <div v-else class="members-list-section members-list-section--in-accordion">
          <div class="table-wrapper">
          <table class="users-table">
            <thead>
              <tr>
                <th
                  class="col-name col-sortable"
                  tabindex="0"
                  :aria-sort="ariaSort('name')"
                  @click="toggleSort('name')"
                  @keydown.enter.prevent="toggleSort('name')"
                  @keydown.space.prevent="toggleSort('name')"
                >
                  {{ t('common.name') }}
                  <span v-if="sortBy === 'name'" class="sort-indicator">{{ sortDir === 'asc' ? '↑' : '↓' }}</span>
                </th>
                <th class="col-email">{{ t('settings.departmentUsers.colEmail') }}</th>
                <th
                  class="col-role col-sortable"
                  tabindex="0"
                  :aria-sort="ariaSort('role')"
                  @click="toggleSort('role')"
                  @keydown.enter.prevent="toggleSort('role')"
                  @keydown.space.prevent="toggleSort('role')"
                >
                  {{ t('common.role') }}
                  <span v-if="sortBy === 'role'" class="sort-indicator">{{ sortDir === 'asc' ? '↑' : '↓' }}</span>
                </th>
                <th
                  v-if="gaTable"
                  class="col-ressort col-sortable"
                  tabindex="0"
                  :aria-sort="ariaSort('ressort')"
                  @click="toggleSort('ressort')"
                  @keydown.enter.prevent="toggleSort('ressort')"
                  @keydown.space.prevent="toggleSort('ressort')"
                >
                  {{ t('settings.departmentUsers.colRessort') }}
                  <span v-if="sortBy === 'ressort'" class="sort-indicator">{{ sortDir === 'asc' ? '↑' : '↓' }}</span>
                </th>
                <th class="col-primary">{{ t('settings.departmentUsers.colPrimary') }}</th>
                <th class="col-actions"></th>
              </tr>
            </thead>
            <tbody>
              <tr 
                v-for="member in filteredMembers" 
                :key="member.user_id"
                class="user-row"
              >
                <!-- Name -->
                <td class="col-name">
                  <div class="name-cell">
                    <UserAvatarBadge
                      :user="member"
                      size="md"
                      :show-tooltip="false"
                      :show-leader-star="gaTable && leaderUserIds.has(member.user_id)"
                      :show-helper="gaTable && isHelperMember(member)"
                      :show-driver="gaTable && driverUserIds.has(member.user_id)"
                    />
                    <div class="name-info">
                      <span class="user-name">{{ member.name }}</span>
                      <span v-if="member.state !== 'active'" class="state-badge inactive">{{ member.state }}</span>
                    </div>
                  </div>
                </td>

                <!-- Email -->
                <td class="col-email">
                  <span class="email-text">{{ member.email }}</span>
                </td>

                <!-- Rolle -->
                <td class="col-role">
                  <span 
                    class="role-badge"
                    :style="{ background: getRoleColor(member.role) + '18', color: getRoleColor(member.role) }"
                  >
                    <span class="role-short">{{ getRoleShort(member.role) }}</span>
                    {{ getRoleLabel(member.role) }}
                  </span>
                  <span
                    v-if="gaTable && member.is_helper"
                    class="coach-flag-badge"
                    :title="t('settings.departmentUsers.helperFlagTitle')"
                  >
                    {{ t('settings.departmentUsers.helperFlagShort') }}
                  </span>
                  <span
                    v-if="member.is_js_coach"
                    class="coach-flag-badge"
                    :title="t('settings.departmentUsers.jsCoachFlagTitle')"
                  >
                    {{ t('settings.departmentUsers.jsCoachFlagShort') }}
                  </span>
                </td>

                <!-- Ressort / Bereich (nur Grossanlass) -->
                <td v-if="gaTable" class="col-ressort">
                  <span v-if="memberRessortLabel(member.user_id)">{{ memberRessortLabel(member.user_id) }}</span>
                  <span v-else class="text-muted">–</span>
                </td>

                <!-- Primär -->
                <td class="col-primary">
                  <span v-if="member.is_primary" class="primary-star" :title="t('settings.departmentUsers.primaryStarTitle')">★</span>
                  <span v-else class="text-muted">–</span>
                </td>

                <!-- Aktionen -->
                <td class="col-actions">
                  <DepartmentMemberActions
                    :can-manage="canManageMember(member)"
                    :tour-hover="member.user_id === firstEditableMemberId && isUserEditTourHoverStep()"
                    :onboarding="member.user_id === firstEditableMemberId ? 'settings-user-edit' : null"
                    @details="openEditModal(member)"
                    @remove="handleRemove(member)"
                  />
                </td>
              </tr>
            </tbody>
          </table>
          </div>
        </div>
      </div>
    </component>
      </div>
    </Transition>

    <EDialog
      v-model="showAddModal"
      :max-width="640"
      :retain-focus="false"
      :title="t('settings.departmentUsers.modalAddTitle')"
      card-class="modal-add-user modal-add-user-wide"
      data-onboarding="settings-user-add-dialog"
    >
      <div class="add-user-modal-body">
        <p
          v-if="!isLoadingAvailable && availableUsers.length === 0 && userSearchTrimmed.length < 3"
          class="no-users-hint"
        >
          {{ t('settings.departmentUsers.modalNoAvailableUsers') }}
        </p>

        <div data-onboarding="settings-user-add-search" class="settings-user-add-search-spotlight">
          <EAutocomplete
            v-model="selectedAvailableUser"
            v-model:search="userSearchQuery"
            autocomplete="off"
            name="emc-add-user-search"
            :label="t('settings.departmentUsers.labelUserRequired')"
            :placeholder="t('settings.departmentUsers.userSearchPlaceholder')"
            :items="autocompleteUsers"
            item-title="name"
            item-value="id"
            return-object
            chips
            closable-chips
            :menu="userSearchMenuOpen"
            :menu-props="addUserAutocompleteMenuProps"
            :loading="isLoadingAvailable"
            hide-details
            @update:menu="onUserSearchMenuUpdate"
          >
            <template #item="{ item: user, props: itemProps }">
              <AvailableUserAutocompleteItem
                :user="user"
                :item-props="itemProps"
                :search-query="userSearchTrimmed"
                :first-name-label="t('settings.departmentUsers.autocompleteFieldFirstName')"
                :email-label="t('settings.departmentUsers.autocompleteFieldEmail')"
                :department-label="t('settings.departmentUsers.autocompleteFieldDepartment')"
                :no-department-text="t('settings.departmentUsers.autocompleteNoDepartment')"
              />
            </template>
            <template #no-data>
              <div class="add-user-autocomplete-no-data">
                <template v-if="isLoadingAvailable">
                  {{ t('settings.departmentUsers.modalLoadingAvailable') }}
                </template>
              </div>
            </template>
          </EAutocomplete>
          <p
            v-if="!selectedAvailableUser && userSearchTrimmed.length < 3"
            class="add-user-search-hint"
          >
            {{ t('settings.departmentUsers.autocompleteCharsHint', { n: Math.max(0, 3 - userSearchTrimmed.length) }) }}
          </p>

          <div v-if="showInviteByEmailPanel" class="invite-by-email-box">
            <div class="invite-by-email-box__hero">
              <v-icon icon="mdi-account-search-outline" class="invite-by-email-box__icon" aria-hidden="true" />
              <div class="invite-by-email-box__hero-text">
                <p class="invite-by-email-lead">
                  {{ t('settings.departmentUsers.inviteNoUserFoundForQuery', { query: inviteByEmailSearchHint }) }}
                </p>
                <p class="invite-by-email-box__hint">{{ t('settings.departmentUsers.inviteByEmailHint') }}</p>
              </div>
            </div>
            <p class="invite-by-email-box__divider-label">{{ t('settings.departmentUsers.inviteByEmailDivider') }}</p>
            <ETextField
              v-model="inviteEmail"
              type="email"
              :label="t('settings.departmentUsers.inviteEmailLabel')"
              :placeholder="t('settings.departmentUsers.inviteEmailPlaceholder')"
              hide-details
            />
            <ESelect
              v-model="addForm.role"
              :label="t('common.role')"
              :items="editRoleSelectItems"
              hide-details
            />
          </div>
        </div>

        <template v-if="selectedAvailableUser">
          <p class="groups-hint">{{ t('settings.departmentUsers.inviteExistingUserHint') }}</p>
          <ESelect
            v-model="addForm.role"
            :label="t('common.role')"
            :items="editRoleSelectItems"
            hide-details
          />
          <ECheckbox
            v-model="addForm.is_js_coach"
            :label="t('settings.departmentUsers.jsCoachFlag')"
            hide-details
          />
          <ECheckbox
            v-model="addForm.is_primary"
            :label="t('settings.departmentUsers.primaryDepartment')"
            hide-details
          />
          <div class="add-user-groups-block">
            <p class="add-user-groups-block__label">{{ addUserUnitLabels.label }}</p>
            <p class="groups-hint">{{ addUserUnitLabels.hint }}</p>
            <div v-if="isLoadingGroups" class="loading-inline">
              <div class="spinner-sm"></div>
              <span>{{ addUserUnitLabels.loading }}</span>
            </div>
            <p v-else-if="hierarchicalGroupsForAdd.length === 0" class="groups-empty">
              {{ addUserUnitLabels.empty }}
            </p>
            <div v-else class="group-picker">
              <div
                v-for="group in hierarchicalGroupsForAdd"
                :key="group.id"
                class="group-picker-item"
                :class="[
                  `group-picker-item--level-${group._level}`,
                  isGrossanlassBauprojekt(group) ? 'group-picker-item--bauprojekt' : '',
                ]"
              >
                <ECheckbox
                  v-if="!isGrossanlassDept"
                  :model-value="selectedGroupIds.includes(group.id)"
                  :label="group.name"
                  hide-details
                  @update:model-value="(checked: boolean | null) => setGroupSelected(group.id, !!checked)"
                />
                <v-checkbox
                  v-else
                  :model-value="selectedGroupIds.includes(group.id)"
                  hide-details
                  density="compact"
                  color="primary"
                  class="group-picker-checkbox"
                  @update:model-value="(checked: boolean | null) => setGroupSelected(group.id, !!checked)"
                >
                  <template #label>
                    <span class="group-picker-row">
                      <GrossanlassGroupNodeIcon :node-type="gaNodeType(group)" />
                      <span class="group-picker-name">{{ group.name }}</span>
                      <span class="kind-badge">{{ t(grossanlassGroupNodeKindKey(gaNodeType(group))) }}</span>
                    </span>
                  </template>
                </v-checkbox>
              </div>
            </div>
          </div>
        </template>
      </div>
      <template #actions>
        <div class="add-user-modal-actions" data-onboarding="settings-user-add-actions">
          <EButton variant="secondary" size="small" @click="closeAddModal">{{ t('common.cancel') }}</EButton>
          <EButton
            v-if="showInviteByEmailPanel"
            variant="primary"
            size="small"
            :disabled="!isInviteEmailValid || isSendingInvite"
            :loading="isSendingInvite"
            @click="sendEmailInvite"
          >
            {{ isSendingInvite ? t('settings.departmentUsers.sendingInvite') : t('settings.departmentUsers.sendInvite') }}
          </EButton>
          <EButton
            v-else
            variant="primary"
            size="small"
            :disabled="!addForm.user_id || isSaving"
            :loading="isSaving"
            @click="handleAdd"
          >
            {{ isSaving ? t('settings.departmentUsers.sendingInvite') : t('settings.departmentUsers.sendInvite') }}
          </EButton>
        </div>
      </template>
    </EDialog>

    <DepartmentMemberDetailDialog
      v-model="showEditModal"
      :member="editingMember"
      :department-id="departmentId"
      :hide-js-coach="isGrossanlassDept"
      :is-grossanlass="isGrossanlassDept"
      :membership-accordion-open="editMembershipAccordionOpen"
      :address-accordion-open="editAddressAccordionOpen"
      @saved="onMemberDetailSaved"
      @removed="onMemberDetailSaved"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import UsersSettingsSkeleton from '@/components/settings/UsersSettingsSkeleton.vue'
import EEmptyState from '@/components/layout/EEmptyState.vue'
import EAutocomplete from '@/components/form/base/EAutocomplete.vue'
import { AutoSaveField } from '@/components/common/autoSave'
import type { AutoSaveFieldValue } from '@/components/common/autoSave/types'
import ETextField from '@/components/form/base/ETextField.vue'
import AvailableUserAutocompleteItem from '@/components/settings/AvailableUserAutocompleteItem.vue'
import UserAvatarBadge from '@/components/user/UserAvatarBadge.vue'
import {
  DepartmentMemberActions,
  DepartmentMemberDetailDialog,
} from '@/components/members'
import { useDepartmentMemberAdmin } from '@/composables/useDepartmentMemberAdmin'
import { hierarchyForDepartment, normalizeDeptRole, toRoleCode, type DeptRoleKey } from '@/utils/departmentMemberRoles'
import { filterAvailableUsersByQuery } from '@/utils/availableUserSearch'
import { EButton, EDialog, ESearchField, ESelect, ECheckbox } from '@/components/form/base'
import { useConfirm } from '@/composables/useConfirm'
import { useOnboardingTour } from '@/composables/useOnboardingTour'
import { ONBOARDING_TOUR_QUERY, ONBOARDING_TOUR_STEP_QUERY } from '@/config/onboardingTours'
import {
  createPendingInvite,
  decideJoinRequest,
  deletePendingInvite,
  getPendingInvites,
  getPendingJoinRequests,
  resendPendingInvite,
  type PendingInvite,
  type PendingJoinRequest,
} from '@/api/joinRequests'
import {
  getDepartmentMembers,
  getAvailableUsersForDepartment,
  type DepartmentMember,
  type AvailableUser,
} from '@/api/departments'
import {
  saveDepartmentRoleLabels,
  type DepartmentRoleLabels,
} from '@/api/departmentSettings'
import { useDepartmentRoleLabelsStore } from '@/stores/departmentRoleLabels'
import { getGroups, type Group } from '@/api/groups'
import { getGrossanlassUserCards } from '@/api/grossanlassUserCards'
import { getGrossanlassGroups, type GrossanlassGroup } from '@/api/grossanlassGroups'
import { resolveIsGrossanlassDepartmentId } from '@/utils/departmentSwitch'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import {
  flattenGrossanlassGroupsWithLevel,
  grossanlassGroupSelectTitle,
  isBauprojektGroup,
  type GrossanlassGroupWithLevel,
} from '@/utils/grossanlassGroupHierarchy'
import { grossanlassGroupNodeKindKey } from '@/utils/grossanlassGroupNode'
import GrossanlassGroupNodeIcon from '@/components/grossanlass/GrossanlassGroupNodeIcon.vue'

export type UsersSettingsOpenSection = 'members' | 'invites' | 'roleLabels' | 'grossanlassDetails'

const props = withDefaults(
  defineProps<{
    /** Override when embedded (e.g. Mein Department accordion). */
    departmentId?: string
    /** Hide page title; compact toolbar only. */
    embedded?: boolean
    /** Explizit Grossanlass (z. B. Admin-Modal ohne Auth-Mitgliedschaft). */
    isGrossanlass?: boolean | null
    /** Beim Öffnen diesen Accordion-Bereich aufklappen. */
    initialOpenSection?: UsersSettingsOpenSection | null
    /** Grossanlass: «ga-persons» = feste GA-Funktionen, «helpers» = Helfer (Basisrolle). Standard: alle. */
    memberScope?: 'all' | 'ga-persons' | 'helpers'
    /** Seitentitel und Untertitel ausblenden (z. B. wenn eine übergeordnete Ansicht Tabs liefert). */
    hideHeader?: boolean
  }>(),
  {
    departmentId: undefined,
    embedded: false,
    isGrossanlass: null,
    initialOpenSection: null,
    memberScope: 'all',
    hideHeader: false,
  },
)

const emit = defineEmits<{
  changed: [memberCount: number]
}>()

function notifyMembersChanged() {
  emit('changed', members.value.length)
}

const route = useRoute()
const { t } = useI18n()
const authStore = useAuthStore()
const roleLabelsStore = useDepartmentRoleLabelsStore()
const toast = useToast()
const confirm = useConfirm()
const { next: advanceTourStep } = useOnboardingTour()
const departmentId = computed(
  () =>
    (props.departmentId || '').trim()
    || (route.params.departmentId as string)
    || authStore.activeDepartmentId
    || '',
)
const isGrossanlassDept = computed(() =>
  resolveIsGrossanlassDepartmentId(departmentId.value, {
    forced: props.isGrossanlass,
    fromAuth: (id) => authStore.isDepartmentGrossanlass(id),
  }),
)

const {
  canManageMember,
  assignableRoles,
  editRoleSelectItems,
  getRoleLabel,
  getRoleColor,
  getRoleShort,
  removeFromDepartment,
} = useDepartmentMemberAdmin(departmentId, () => isGrossanlassDept.value)

function isInviteUsersTourStep(stepId: string): boolean {
  return (
    route.query[ONBOARDING_TOUR_QUERY] === 'invite-users'
    && route.query[ONBOARDING_TOUR_STEP_QUERY] === stepId
  )
}

function isDefaultCoachTourStep(stepId: string): boolean {
  return (
    route.query[ONBOARDING_TOUR_QUERY] === 'default-coach'
    && route.query[ONBOARDING_TOUR_STEP_QUERY] === stepId
  )
}

function isUserEditTourHoverStep(): boolean {
  return isInviteUsersTourStep('7') || isDefaultCoachTourStep('3')
}

const showSearchForTour = computed(
  () =>
    route.query[ONBOARDING_TOUR_QUERY] === 'invite-users'
    && ['3', '4', '7'].includes(String(route.query[ONBOARDING_TOUR_STEP_QUERY] || '')),
)

const roleLabelForm = ref<DepartmentRoleLabels>({ l1: '', l2: '', l3: '' })
const roleLabelBaselines = ref<DepartmentRoleLabels>({ l1: '', l2: '', l3: '' })

async function loadRoleLabels() {
  if (!departmentId.value || isGrossanlassDept.value) return
  await roleLabelsStore.load(departmentId.value)
  const cached = roleLabelsStore.getCached(departmentId.value)
  roleLabelForm.value = { ...cached }
  roleLabelBaselines.value = { ...cached }
}

async function saveRoleLabelField(
  key: keyof DepartmentRoleLabels,
  value: AutoSaveFieldValue,
): Promise<void> {
  if (!departmentId.value) return
  const next: DepartmentRoleLabels = {
    l1: (key === 'l1' ? String(value ?? '') : roleLabelForm.value.l1).trim(),
    l2: (key === 'l2' ? String(value ?? '') : roleLabelForm.value.l2).trim(),
    l3: (key === 'l3' ? String(value ?? '') : roleLabelForm.value.l3).trim(),
  }
  await saveDepartmentRoleLabels(departmentId.value, next)
  roleLabelForm.value = { ...next }
  roleLabelBaselines.value = { ...next }
  roleLabelsStore.setLocal(departmentId.value, next)
}

const emptyStateDescription = computed(() =>
  isGrossanlassDept.value
    ? t('settings.departmentUsers.emptyTextGrossanlass')
    : t('settings.departmentUsers.emptyText'),
)

const addUserUnitLabels = computed(() => {
  if (isGrossanlassDept.value) {
    return {
      label: t('settings.departmentUsers.labelRessorts'),
      hint: t('settings.departmentUsers.ressortsHint'),
      loading: t('settings.departmentUsers.loadingRessorts'),
      empty: t('settings.departmentUsers.noRessorts'),
    }
  }
  return {
    label: t('settings.departmentUsers.labelGroups'),
    hint: t('settings.departmentUsers.groupsHint'),
    loading: t('settings.departmentUsers.loadingGroups'),
    empty: t('settings.departmentUsers.noGroups'),
  }
})

// === Department Rollen-Konfiguration ===

const { can } = useDepartmentPermissions()
/** Einladungen, Beitrittsanfragen und Rollenbezeichnungen: Recht `join_requests.manage` im Department. */
const canManagePendingInvites = computed(() => can(DepartmentPermission.JOIN_REQUESTS_MANAGE, departmentId.value))

const canEditRoleLabels = computed(() => canManagePendingInvites.value)

// === State ===
const members = ref<DepartmentMember[]>([])
const isLoading = ref(false)
const error = ref<string | null>(null)
const searchQuery = ref('')
const sortBy = ref<'name' | 'role' | 'ressort'>('name')
const roleFilter = ref<string | null>(null)
const ressortFilter = ref<string | null>(null)
const sortDir = ref<'asc' | 'desc'>('asc')
const pendingInvites = ref<PendingInvite[]>([])
const isLoadingPendingInvites = ref(false)
const pendingInvitesError = ref('')
const resendingInviteId = ref<string | null>(null)
const pendingJoinRequests = ref<PendingJoinRequest[]>([])
const isLoadingPendingJoinRequests = ref(false)
const pendingJoinRequestsError = ref('')

// Add Modal
const showAddModal = ref(false)
const availableUsers = ref<AvailableUser[]>([])
const isLoadingAvailable = ref(false)
const isSaving = ref(false)
const addForm = ref({
  user_id: '',
  role: 'u',
  is_primary: false,
  is_js_coach: false,
})

const userSearchQuery = ref('')
const selectedAvailableUser = ref<AvailableUser | null>(null)
let availableSearchTimer: ReturnType<typeof setTimeout> | null = null

const departmentGroups = ref<(Group | GrossanlassGroup)[]>([])
const isLoadingGroups = ref(false)
const selectedGroupIds = ref<string[]>([])
const inviteEmail = ref('')
const isSendingInvite = ref(false)

// Edit Modal
const showEditModal = ref(false)
const editingMember = ref<DepartmentMember | null>(null)
const editMembershipAccordionOpen = ref(false)
const editAddressAccordionOpen = ref(false)

// === Computed ===

const openPendingInviteCount = computed(() =>
  visiblePendingInvites.value.filter((inv) => isInviteOpen(inv)).length
)

const existingMemberUserIds = computed(() => new Set(members.value.map((m) => m.user_id)))

const existingMemberEmails = computed(
  () => new Set(members.value.map((m) => (m.email || '').trim().toLowerCase()).filter(Boolean)),
)

const visiblePendingJoinRequests = computed(() =>
  pendingJoinRequests.value.filter((jr) => {
    if (existingMemberUserIds.value.has(jr.user_id)) return false
    const email = (jr.email || '').trim().toLowerCase()
    return email === '' || !existingMemberEmails.value.has(email)
  }),
)

const visiblePendingInvites = computed(() =>
  pendingInvites.value.filter((invite) => {
    if (!isInviteOpen(invite)) return true
    const email = invite.email.trim().toLowerCase()
    return email === '' || !existingMemberEmails.value.has(email)
  }),
)

const pendingInvitesAccordionOpen = ref(false)
const pendingJoinRequestsAccordionOpen = ref(false)
const membersAccordionOpen = ref(props.initialOpenSection === 'members')

function onMembersAccordionToggle(event: Event) {
  membersAccordionOpen.value = (event.target as HTMLDetailsElement).open
}

function applyInitialOpenSection() {
  const section = props.initialOpenSection
  if (!section) return
  membersAccordionOpen.value = section === 'members'
  pendingInvitesAccordionOpen.value = section === 'invites'
}

function onPendingInvitesAccordionToggle(event: Event) {
  pendingInvitesAccordionOpen.value = (event.target as HTMLDetailsElement).open
}

function onPendingJoinRequestsAccordionToggle(event: Event) {
  pendingJoinRequestsAccordionOpen.value = (event.target as HTMLDetailsElement).open
}

watch(openPendingInviteCount, (count, previous) => {
  if (count > 0 && (previous === undefined || previous === 0)) {
    pendingInvitesAccordionOpen.value = true
  } else if (count === 0) {
    pendingInvitesAccordionOpen.value = false
  }
})

watch(
  () => visiblePendingJoinRequests.value.length,
  (count, previous) => {
    if (count > 0 && (previous === undefined || previous === 0)) {
      pendingJoinRequestsAccordionOpen.value = true
    } else if (count === 0) {
      pendingJoinRequestsAccordionOpen.value = false
    }
  },
)

function isInviteAccepted(invite: PendingInvite): boolean {
  return invite.status === 'accepted'
}

function isInviteDeclined(invite: PendingInvite): boolean {
  return invite.status === 'declined'
}

function isInviteOpen(invite: PendingInvite): boolean {
  return (invite.status ?? 'pending') === 'pending'
}

const hierarchicalGroupsForAdd = computed(() => {
  if (isGrossanlassDept.value) {
    return flattenGrossanlassGroupsWithLevel(departmentGroups.value as GrossanlassGroup[])
  }

  const all = departmentGroups.value as Group[]
  const rootGroups = all.filter((g) => !g.parent_id)

  function flatten(nodes: Group[], level: number): (Group & { _level: number })[] {
    const result: (Group & { _level: number })[] = []
    for (const node of nodes) {
      result.push({ ...node, _level: level })
      const children = all.filter((g) => g.parent_id === node.id)
      if (children.length > 0) {
        result.push(...flatten(children, level + 1))
      }
    }
    return result
  }

  return flatten(rootGroups, 0)
})

function isGrossanlassBauprojekt(group: Group & { _level: number } | GrossanlassGroupWithLevel): boolean {
  return isGrossanlassDept.value && isBauprojektGroup(group as GrossanlassGroup)
}

function gaNodeType(group: Group & { _level: number } | GrossanlassGroupWithLevel): string {
  return 'node_type' in group ? String(group.node_type || '') : ''
}

/** Grossanlass: Benutzer direkt als Tabelle mit Filtern (statt Accordions). */
const gaTable = computed(() => isGrossanlassDept.value)

/** Bauprojekt-Knoten zählen zum nächsten übergeordneten Ressort/Bereich. */
function ressortNodeOf(group: GrossanlassGroup, byId: Map<string, GrossanlassGroup>): GrossanlassGroup {
  let node = group
  while (node.node_type === 'bauprojekt' && node.parent_id && byId.has(node.parent_id)) {
    node = byId.get(node.parent_id) as GrossanlassGroup
  }
  return node
}

/** user_id → Ressorts/Bereiche, in denen die Person Mitglied ist (nur Grossanlass). */
const ressortNamesByUser = computed(() => {
  const map = new Map<string, string[]>()
  if (!gaTable.value) return map
  const all = departmentGroups.value as GrossanlassGroup[]
  const byId = new Map(all.map((g) => [g.id, g]))
  for (const g of all) {
    const node = ressortNodeOf(g, byId)
    for (const m of g.members ?? []) {
      const list = map.get(m.user_id) ?? []
      if (!list.includes(node.name)) list.push(node.name)
      map.set(m.user_id, list)
    }
  }
  return map
})

function memberRessortLabel(userId: string): string {
  return (ressortNamesByUser.value.get(userId) ?? []).join(', ')
}

const roleFilterItems = computed(() =>
  [...new Set(members.value.map((m) => normalizeDeptRole(m.role)))].map((role) => ({
    title: getRoleLabel(role),
    value: role,
  })),
)

const ressortFilterItems = computed(() =>
  (departmentGroups.value as GrossanlassGroup[])
    .filter((g) => g.node_type !== 'bauprojekt' && g.node_type !== 'auftrag')
    .map((g) => ({ title: g.name, value: g.id })),
)

const driverUserIds = ref<Set<string>>(new Set())

async function loadDrivers() {
  if (!departmentId.value || !isGrossanlassDept.value) return
  try {
    const cards = await getGrossanlassUserCards(departmentId.value)
    driverUserIds.value = new Set(cards.filter((c) => c.may_drive).map((c) => c.user_id))
  } catch {
    driverUserIds.value = new Set()
  }
}

/** Leitung eines Ressorts/Bereichs/Projekts (Stern). */
const leaderUserIds = computed(() => {
  const ids = new Set<string>()
  for (const g of departmentGroups.value as GrossanlassGroup[]) {
    for (const m of g.members ?? []) if (m.is_leader) ids.add(m.user_id)
  }
  return ids
})

/** Helfer = Rolle `h` oder Flag `is_helper` (interne Person); GA-Personen = alle ausser reinen Helfern (Rolle `h`). */
function isHelperMember(m: DepartmentMember): boolean {
  return normalizeDeptRole(m.role) === 'h' || !!m.is_helper
}

function isGaPersonMember(m: DepartmentMember): boolean {
  return normalizeDeptRole(m.role) !== 'h'
}

const filteredMembers = computed(() => {
  let result = [...members.value]

  if (gaTable.value && props.memberScope === 'ga-persons') result = result.filter(isGaPersonMember)
  if (gaTable.value && props.memberScope === 'helpers') result = result.filter(isHelperMember)

  if (gaTable.value && roleFilter.value) {
    result = result.filter((m) => normalizeDeptRole(m.role) === roleFilter.value)
  }
  if (gaTable.value && ressortFilter.value) {
    const all = departmentGroups.value as GrossanlassGroup[]
    const byId = new Map(all.map((g) => [g.id, g]))
    const ids = new Set<string>()
    for (const g of all) {
      if (ressortNodeOf(g, byId).id !== ressortFilter.value) continue
      for (const m of g.members ?? []) ids.add(m.user_id)
    }
    result = result.filter((m) => ids.has(m.user_id))
  }

  // Suche
  if (searchQuery.value.trim()) {
    const q = searchQuery.value.toLowerCase()
    result = result.filter(m => 
      m.name.toLowerCase().includes(q) ||
      (m.nickname || '').toLowerCase().includes(q) ||
      (m.first_name || '').toLowerCase().includes(q) ||
      (m.last_name || '').toLowerCase().includes(q) ||
      m.email.toLowerCase().includes(q)
    )
  }

  // Sortierung
  result.sort((a, b) => {
    let cmp = 0
    if (sortBy.value === 'name') {
      cmp = a.name.localeCompare(b.name)
    } else if (sortBy.value === 'ressort') {
      cmp = memberRessortLabel(a.user_id).localeCompare(memberRessortLabel(b.user_id)) || a.name.localeCompare(b.name)
    } else if (sortBy.value === 'role') {
      const roleOrder = hierarchyForDepartment(isGrossanlassDept.value)
      cmp = roleOrder.indexOf(normalizeDeptRole(a.role) as DeptRoleKey)
        - roleOrder.indexOf(normalizeDeptRole(b.role) as DeptRoleKey)
    }
    return sortDir.value === 'asc' ? cmp : -cmp
  })

  return result
})

const firstEditableMemberId = computed(
  () => filteredMembers.value.find((m) => canManageMember(m))?.user_id ?? null,
)

/** Tour: Add-Dialog schliessen ↔ weiter; Edit-Accordions öffnen. */
watch(showAddModal, (open, wasOpen) => {
  if (wasOpen && !open && isInviteUsersTourStep('6')) {
    void advanceTourStep()
  }
})

watch(
  () => route.query[ONBOARDING_TOUR_STEP_QUERY],
  (stepId, prevStepId) => {
    const tourId = route.query[ONBOARDING_TOUR_QUERY]
    if (tourId === 'invite-users') {
      if (prevStepId === '6' && stepId === '7' && showAddModal.value) {
        closeAddModal()
      }
      if (stepId === '9') {
        editAddressAccordionOpen.value = true
      }
      if (prevStepId === '9' && stepId === '10' && showEditModal.value) {
        closeEditModal()
      }
    }
    if (tourId === 'default-coach') {
      if (stepId === '4') {
        editMembershipAccordionOpen.value = true
      }
      if (prevStepId === '4' && stepId === '5' && showEditModal.value) {
        closeEditModal()
      }
    }
  },
)

// === Helpers ===

function ariaSort(field: 'name' | 'role' | 'ressort'): 'ascending' | 'descending' | 'none' {
  if (sortBy.value !== field) return 'none'
  return sortDir.value === 'asc' ? 'ascending' : 'descending'
}

function toggleSort(field: 'name' | 'role' | 'ressort') {
  if (sortBy.value === field) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortBy.value = field
    sortDir.value = 'asc'
  }
}

// === Data Loading ===

async function loadMembers() {
  if (!departmentId.value) return
  isLoading.value = true
  error.value = null
  try {
    members.value = await getDepartmentMembers(departmentId.value)
  } catch (err: any) {
    error.value = err.response?.data?.error || t('settings.departmentUsers.errLoadMembers')
  } finally {
    isLoading.value = false
  }
}

function formatInviteDate(iso: string): string {
  if (!iso) return ''
  try {
    return new Date(iso).toLocaleString(undefined, {
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    })
  } catch {
    return iso
  }
}

async function loadPendingInvites() {
  if (!departmentId.value || !canManagePendingInvites.value) {
    pendingInvites.value = []
    pendingInvitesError.value = ''
    return
  }
  isLoadingPendingInvites.value = true
  pendingInvitesError.value = ''
  try {
    pendingInvites.value = await getPendingInvites(departmentId.value)
    await loadMembers()
  } catch (err: any) {
    pendingInvites.value = []
    pendingInvitesError.value = err.response?.data?.error || t('settings.departmentUsers.errLoadPendingInvites')
  } finally {
    isLoadingPendingInvites.value = false
  }
}

async function loadPendingJoinRequests() {
  if (!departmentId.value || !canManagePendingInvites.value) {
    pendingJoinRequests.value = []
    pendingJoinRequestsError.value = ''
    return
  }
  isLoadingPendingJoinRequests.value = true
  pendingJoinRequestsError.value = ''
  try {
    pendingJoinRequests.value = await getPendingJoinRequests(departmentId.value)
  } catch (err: any) {
    pendingJoinRequests.value = []
    pendingJoinRequestsError.value = err.response?.data?.error || t('settings.departmentUsers.errLoadPendingInvites')
  } finally {
    isLoadingPendingJoinRequests.value = false
  }
}

async function decidePendingJoin(id: string, status: 'approved' | 'rejected') {
  try {
    await decideJoinRequest(id, status)
    toast.success(status === 'approved' ? t('settings.departmentUsers.pendingJoinApprove') : t('settings.departmentUsers.pendingJoinReject'))
    await Promise.all([loadPendingJoinRequests(), loadMembers()])
    if (status === 'approved') notifyMembersChanged()
  } catch (err: any) {
    toast.error(err.response?.data?.error || t('settings.departmentUsers.errLoadPendingInvites'))
  }
}

function excludeExistingDepartmentMembers(users: AvailableUser[]): AvailableUser[] {
  const ids = existingMemberUserIds.value
  if (ids.size === 0) return users
  return users.filter((u) => !ids.has(u.id))
}

async function loadAvailableUsers(query?: string) {
  if (!departmentId.value) return
  isLoadingAvailable.value = true
  try {
    const results = await getAvailableUsersForDepartment(departmentId.value, query)
    availableUsers.value = excludeExistingDepartmentMembers(results)
  } catch (err: any) {
    console.error(t('settings.departmentUsers.logErrorLoadAvailable'), err)
  } finally {
    isLoadingAvailable.value = false
  }
}

const userSearchTrimmed = computed(() => (userSearchQuery.value ?? '').trim())

/** Trefferliste — API + UND über alle Suchwörter (Name, E-Mail, Abteilung, …) */
const autocompleteUsers = computed(() => {
  if (userSearchTrimmed.value.length < 3) return []
  return filterAvailableUsersByQuery(
    excludeExistingDepartmentMembers(availableUsers.value),
    userSearchTrimmed.value,
  ).slice(0, 12)
})

const showInviteByEmail = computed(() => {
  if (selectedAvailableUser.value) return false
  if (userSearchTrimmed.value.length < 3) return false
  if (isLoadingAvailable.value) return false
  return autocompleteUsers.value.length === 0
})

/**
 * Autocomplete leert die Suche oft beim Blur (Fokus auf E-Mail-Feld) —
 * Panel einmal gezeigt → latched halten bis Modal zu / User gewählt / neue Treffer.
 */
const inviteByEmailLatched = ref(false)
const inviteByEmailSearchHint = ref('')

const showInviteByEmailPanel = computed(
  () => !selectedAvailableUser.value && (inviteByEmailLatched.value || showInviteByEmail.value),
)

watch(showInviteByEmail, (show) => {
  if (!show) return
  inviteByEmailLatched.value = true
  inviteByEmailSearchHint.value = userSearchTrimmed.value
})

watch([userSearchTrimmed, autocompleteUsers, isLoadingAvailable], () => {
  if (selectedAvailableUser.value || isLoadingAvailable.value) return
  if (userSearchTrimmed.value.length >= 3 && autocompleteUsers.value.length > 0) {
    inviteByEmailLatched.value = false
    inviteByEmailSearchHint.value = ''
  }
})

function shouldOpenUserSearchMenu(): boolean {
  if (selectedAvailableUser.value) return false
  if (userSearchTrimmed.value.length < 3) return false
  if (showInviteByEmailPanel.value) return false
  return isLoadingAvailable.value || autocompleteUsers.value.length > 0
}

/** Kontrolliertes Menü — zu früh geöffnet + Browser-Autofill sonst Doppel-Dropdown */
const userSearchMenuOpen = ref(false)
/** Spotlight nimmt Trefferliste mit (Teleport-Menu) */
const addUserAutocompleteMenuProps = {
  contentClass: 'settings-user-add-autocomplete-menu onboarding-tour-menu-union',
  maxHeight: 280,
  zIndex: 2800,
}

function onUserSearchMenuUpdate(open: boolean) {
  if (!open) {
    userSearchMenuOpen.value = false
    return
  }
  // Klick/Fokus bei < 3 Zeichen: Menü zu (Hinweis steht unter dem Feld)
  userSearchMenuOpen.value = shouldOpenUserSearchMenu()
}

watch(
  [userSearchTrimmed, selectedAvailableUser, isLoadingAvailable, autocompleteUsers, showInviteByEmailPanel],
  () => {
    userSearchMenuOpen.value = shouldOpenUserSearchMenu()
  },
)

const isInviteEmailValid = computed(() => isValidEmail(inviteEmail.value))

function isValidEmail(value: string): boolean {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim())
}

function setGroupSelected(groupId: string, checked: boolean) {
  if (checked) {
    if (!selectedGroupIds.value.includes(groupId)) {
      selectedGroupIds.value = [...selectedGroupIds.value, groupId]
    }
  } else {
    selectedGroupIds.value = selectedGroupIds.value.filter((id) => id !== groupId)
  }
}

async function loadDepartmentGroups() {
  if (!departmentId.value) return
  isLoadingGroups.value = true
  void loadDrivers()
  try {
    departmentGroups.value = isGrossanlassDept.value
      ? await getGrossanlassGroups(departmentId.value)
      : await getGroups(departmentId.value)
  } catch {
    departmentGroups.value = []
  } finally {
    isLoadingGroups.value = false
  }
}

// === Add Member ===

function openAddModal() {
  // Default-Rolle = niedrigste erlaubte Rolle (letzter Eintrag in assignableRoles)
  const allowedKeys = Object.keys(assignableRoles.value) as DeptRoleKey[]
  const defaultRole = allowedKeys.length > 0 ? allowedKeys[allowedKeys.length - 1] : 'u'
  addForm.value = { user_id: '', role: defaultRole, is_primary: false, is_js_coach: false }
  selectedAvailableUser.value = null
  userSearchQuery.value = ''
  inviteEmail.value = ''
  inviteByEmailLatched.value = false
  inviteByEmailSearchHint.value = ''
  selectedGroupIds.value = []
  showAddModal.value = true
  loadAvailableUsers()
  loadDepartmentGroups()
}

function closeAddModal() {
  showAddModal.value = false
  inviteByEmailLatched.value = false
  inviteByEmailSearchHint.value = ''
}

async function sendDepartmentInvite(email: string) {
  if (!departmentId.value || isSendingInvite.value) return
  isSendingInvite.value = true
  const userName = selectedAvailableUser.value?.name || email
  try {
    await createPendingInvite({
      departmentId: departmentId.value,
      email,
      userId: selectedAvailableUser.value?.id,
      role: toRoleCode(addForm.value.role, isGrossanlassDept.value),
      groupIds: [...selectedGroupIds.value],
      isPrimary: addForm.value.is_primary,
    })
    await loadPendingInvites()
    toast.success(t('settings.departmentUsers.toastInviteSent', { name: userName }))
    closeAddModal()
  } catch (err: any) {
    toast.error(err.response?.data?.error || t('settings.departmentUsers.errSendInvite'))
  } finally {
    isSendingInvite.value = false
  }
}

async function sendEmailInvite() {
  const email = inviteEmail.value.trim().toLowerCase()
  if (!isValidEmail(email)) return
  await sendDepartmentInvite(email)
}

async function handleAdd() {
  if (!selectedAvailableUser.value?.email || isSaving.value) return
  isSaving.value = true
  try {
    await sendDepartmentInvite(selectedAvailableUser.value.email.trim().toLowerCase())
  } finally {
    isSaving.value = false
  }
}

// === Edit Member ===

function openEditModal(member: DepartmentMember) {
  if (!canManageMember(member)) return
  editingMember.value = member
  editMembershipAccordionOpen.value = isDefaultCoachTourStep('4')
  editAddressAccordionOpen.value = isInviteUsersTourStep('9')
  showEditModal.value = true
}

function closeEditModal() {
  showEditModal.value = false
  editingMember.value = null
  editMembershipAccordionOpen.value = false
  editAddressAccordionOpen.value = false
}

async function onMemberDetailSaved() {
  closeEditModal()
  await loadMembers()
  notifyMembersChanged()
}

async function handleRemove(member: DepartmentMember) {
  const removed = await removeFromDepartment(member)
  if (removed) {
    await loadMembers()
    notifyMembersChanged()
  }
}

async function removePendingInviteItem(inviteId: string) {
  if (!departmentId.value) return
  const ok = await confirm.confirm({
    title: t('settings.departmentUsers.confirmDeleteInviteTitle'),
    message: t('settings.departmentUsers.confirmDeleteInviteMessage'),
    confirmText: t('common.delete'),
    cancelText: t('common.cancel'),
    variant: 'danger',
  })
  if (!ok) return

  try {
    await deletePendingInvite(departmentId.value, inviteId)
    pendingInvites.value = pendingInvites.value.filter((entry) => entry.id !== inviteId)
    toast.success(t('settings.departmentUsers.toastInviteDeleted'))
  } catch (err: any) {
    toast.error(err.response?.data?.error || t('settings.departmentUsers.errDeleteInvite'))
  }
}

async function resendPendingInviteItem(invite: PendingInvite) {
  if (!departmentId.value || !isInviteOpen(invite)) return
  const ok = await confirm.confirm({
    title: t('settings.departmentUsers.confirmResendInviteTitle'),
    message: t('settings.departmentUsers.confirmResendInviteMessage', { email: invite.email }),
    confirmText: t('settings.departmentUsers.resendInvite'),
    cancelText: t('common.cancel'),
  })
  if (!ok) return

  resendingInviteId.value = invite.id
  try {
    const created = await resendPendingInvite(departmentId.value, invite.id)
    pendingInvites.value = pendingInvites.value.map((entry) => (entry.id === invite.id ? created : entry))
    toast.success(t('settings.departmentUsers.toastInviteResent', { email: invite.email }))
  } catch (err: any) {
    toast.error(err.response?.data?.error || t('settings.departmentUsers.errResendInvite'))
  } finally {
    resendingInviteId.value = null
  }
}

// === Lifecycle ===

watch(departmentId, () => {
  loadMembers()
  loadPendingInvites()
  loadPendingJoinRequests()
  loadRoleLabels()
  if (isGrossanlassDept.value) void loadDepartmentGroups()
  applyInitialOpenSection()
})
watch(selectedAvailableUser, (user) => {
  addForm.value.user_id = user?.id ?? ''
  if (!user) {
    selectedGroupIds.value = []
    return
  }
  inviteByEmailLatched.value = false
  inviteByEmailSearchHint.value = ''
})

watch(userSearchQuery, (value) => {
  if (!showAddModal.value || selectedAvailableUser.value) return
  const trimmed = (value ?? '').trim()
  if (isValidEmail(trimmed)) {
    inviteEmail.value = trimmed.toLowerCase()
  }
  if (availableSearchTimer) clearTimeout(availableSearchTimer)
  if (trimmed.length < 3) return
  availableSearchTimer = setTimeout(() => {
    loadAvailableUsers(trimmed)
  }, 300)
})

watch(
  () => props.initialOpenSection,
  () => applyInitialOpenSection(),
)

watch(isLoading, (loading) => {
  if (!loading) applyInitialOpenSection()
})

onMounted(() => {
  loadMembers()
  loadPendingInvites()
  loadPendingJoinRequests()
  loadRoleLabels()
  if (isGrossanlassDept.value) void loadDepartmentGroups()
  applyInitialOpenSection()
})

onUnmounted(() => {
  if (availableSearchTimer) clearTimeout(availableSearchTimer)
})
</script>

<style scoped>
/* ========================================
   Layout & Header
   ======================================== */
.users-settings-error {
  margin-top: 8px;
}

.users-settings {
  padding: 0;
}

.users-settings--embedded {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.users-settings-content {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.users-settings-reveal-enter-active {
  transition: opacity 0.28s ease;
}

.users-settings-reveal-leave-active {
  transition: opacity 0.16s ease;
}

.users-settings-reveal-enter-from,
.users-settings-reveal-leave-to {
  opacity: 0;
}

.members-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 4px;
}

.users-settings--embedded .members-toolbar {
  margin-bottom: 0;
}

.members-count {
  font-size: 14px;
  color: #64748b;
}

.members-count strong {
  font-size: 16px;
  font-weight: 700;
  color: #1e293b;
  margin-right: 4px;
}

.page-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 16px;
}

.settings-title {
  font-size: 24px;
  font-weight: 600;
  margin-bottom: 4px;
  color: #1e293b;
}

.settings-description {
  color: #64748b;
  font-size: 14px;
  margin: 0;
}

/* ========================================
   Buttons
   ======================================== */
.btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 20px;
  border-radius: 8px;
  font-size: 14px;
  font-weight: 500;
  cursor: pointer;
  border: none;
  transition: all 0.2s;
}

/* Buttons use shared ui/buttons.css */

.members-accordion {
  margin: 0;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  background: #fafafa;
  overflow: hidden;
}

.members-accordion__summary {
  cursor: pointer;
  list-style: none;
  padding: 10px 14px;
  font-size: 13px;
  font-weight: 600;
  color: #334155;
  user-select: none;
  display: flex;
  align-items: center;
  gap: 8px;
}

.members-accordion__summary::-webkit-details-marker {
  display: none;
}

.members-accordion__summary::after {
  content: '▾';
  margin-left: auto;
  color: #94a3b8;
  transition: transform 0.15s ease;
}

.members-accordion[open] > .members-accordion__summary::after {
  transform: rotate(-180deg);
}

.members-accordion__body {
  padding: 0 14px 12px;
  background: #fff;
  border-top: 1px solid #e5e7eb;
}

.role-labels-hint {
  margin: 10px 0 8px;
  font-size: 12px;
  line-height: 1.4;
  color: #64748b;
}

.role-labels-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
}

.grossanlass-details-muted {
  margin: 0;
  color: #64748b;
  font-size: 0.9rem;
}

.grossanlass-details-error {
  margin: 0;
  color: #dc2626;
  font-size: 0.9rem;
}

.grossanlass-details-grid {
  margin: 0;
  display: grid;
  gap: 10px;
}

.grossanlass-details-row {
  display: grid;
  grid-template-columns: minmax(120px, 34%) 1fr;
  gap: 12px;
  align-items: baseline;
}

.grossanlass-details-row dt {
  margin: 0;
  font-size: 0.85rem;
  font-weight: 600;
  color: #64748b;
}

.grossanlass-details-row dd {
  margin: 0;
  font-size: 0.95rem;
  color: #1e293b;
}

@media (max-width: 720px) {
  .role-labels-grid {
    grid-template-columns: 1fr;
  }
}

/* ========================================
   Search
   ======================================== */
.search-bar {
  position: relative;
  margin-bottom: 4px;
}

.search-icon {
  position: absolute;
  left: 14px;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
}

/* Search input base uses shared ui/page-layout.css */

.pending-count {
  font-size: 12px;
  font-weight: 600;
  color: #475569;
  background: #e2e8f0;
  border-radius: 999px;
  padding: 2px 8px;
}

.pending-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.pending-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  font-size: 13px;
  color: #334155;
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  padding: 8px 10px;
}

.pending-item-main {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
  min-width: 0;
}

.pending-email {
  font-weight: 500;
  color: #1e293b;
  word-break: break-all;
}

.invite-status-badge {
  display: inline-block;
  font-size: 11px;
  font-weight: 600;
  border-radius: 999px;
  padding: 2px 8px;
}

.invite-status-badge--pending {
  color: #1d4ed8;
  background: #dbeafe;
}

.invite-status-badge--accepted {
  color: #166534;
  background: #dcfce7;
}

.invite-status-badge--declined {
  color: #991b1b;
  background: #fee2e2;
}

.pending-user-name {
  font-size: 12px;
  color: #64748b;
}

.invite-registered-hint {
  font-size: 11px;
  color: #64748b;
  font-style: italic;
}

.invite-accepted-at {
  font-size: 11px;
  color: #166534;
}

.pending-role {
  font-size: 12px;
  color: #64748b;
}

.invite-notifications {
  margin-bottom: 14px;
  padding-bottom: 12px;
  border-bottom: 1px solid #e5e7eb;
}

.invite-notifications-title {
  margin: 0 0 8px;
  font-size: 13px;
  font-weight: 600;
  color: #1e293b;
}

.notification-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.notification-item {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  padding: 8px 10px;
  cursor: pointer;
}

.notification-item.unread {
  border-color: #93c5fd;
  background: #eff6ff;
}

.notification-text {
  margin: 0 0 4px;
  font-size: 13px;
  color: #334155;
}

.notification-time {
  font-size: 11px;
  color: #94a3b8;
}

.pending-join-message {
  margin: 6px 0 0;
  font-size: 13px;
  color: #4b5563;
}

.pending-join-actions,
.pending-item-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  flex-shrink: 0;
}

.pending-muted {
  margin: 0;
  color: #64748b;
  font-size: 13px;
}

.pending-midata-badge {
  align-self: flex-start;
  padding: 2px 8px;
  border-radius: 999px;
  background: #dcfce7;
  color: #166534;
  font-size: 12px;
  font-weight: 600;
}

.pending-error {
  margin: 0;
  color: #b91c1c;
  font-size: 13px;
}

/* Small button size uses shared ui/buttons.css */

/* ========================================
   Loading / Error / Empty
   ======================================== */
/* Loading/error/empty base uses shared ui/states.css */

.error-message {
  color: #dc2626;
  margin-bottom: 12px;
}

/* Empty-state title/text typography uses shared ui/states.css */

/* ========================================
   Users Table
   ======================================== */
.members-list-section {
  margin-top: 20px;
  padding-top: 4px;
  border-top: 1px solid #e5e7eb;
}

.members-list-section--in-accordion {
  margin-top: 12px;
  padding-top: 0;
  border-top: none;
}

.members-toolbar--in-accordion {
  margin-bottom: 8px;
}

.members-flat {
  margin-top: 8px;
}

.members-flat .search-bar--in-accordion {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: flex-end; /* gleiche Unterkante; Rahmen sind alle 48 px hoch → gleiche Oberkante */
}

/* Suchfeld: nutzt den Restplatz. Die 10 px padding-top gehören dem schwebenden Label und liegen oberhalb des 48-px-Rahmens. */
.members-flat .search-box {
  flex: 1 1 260px;
  min-width: 220px;
  max-width: none;
  margin: 0;
}

.members-flat .search-box :deep(.search-field__frame) {
  height: 48px;
  min-height: 48px;
  box-sizing: border-box;
}

/* Rollen-/Ressortfilter: ESelect reicht die Klasse an das v-select weiter, daher wird der Wrapper (.e-form-field) als Flex-Element angesprochen. */
.members-flat .search-bar--in-accordion > .e-form-field {
  flex: 0 0 260px;
  width: 260px;
  min-width: 260px;
  max-width: 260px;
  margin: 0;
  padding: 0;
}

.members-flat .search-bar--in-accordion > .e-form-field :deep(.autosave-control),
.members-flat .search-bar--in-accordion > .e-form-field :deep(.autosave-field-frame) {
  margin: 0;
  padding: 0;
}

.members-flat .search-bar--in-accordion > .e-form-field :deep(.v-input) {
  --v-input-control-height: 48px;
  margin: 0;
  width: 100%;
}

.members-flat .search-bar--in-accordion > .e-form-field :deep(.v-input__details) {
  display: none;
}

.members-flat .search-bar--in-accordion > .e-form-field :deep(.v-field) {
  height: 48px;
  min-height: 48px;
  box-sizing: border-box;
}

.members-flat .search-bar--in-accordion > .e-form-field :deep(.v-field__field),
.members-flat .search-bar--in-accordion > .e-form-field :deep(.v-field__input) {
  min-height: 48px;
  height: 48px;
  padding-top: 0;
  padding-bottom: 0;
  align-items: center;
}

/* Zu wenig Platz: Felder brechen um; unter 640 px je volle Breite. */
@media (max-width: 640px) {
  .members-flat .search-box,
  .members-flat .search-bar--in-accordion > .e-form-field {
    flex: 1 1 100%;
    width: 100%;
    min-width: 0;
    max-width: none;
  }
}

.col-sortable {
  cursor: pointer;
}

.col-sortable:focus-visible {
  outline: 2px solid #059669;
  outline-offset: -2px;
}

.search-bar--in-accordion {
  margin: 8px 0 4px;
}

.members-list-section__title {
  margin: 0 0 12px;
  font-size: 0.95rem;
  font-weight: 700;
  color: #334155;
}

.table-wrapper {
  background: white;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  overflow: hidden;
}

.users-table {
  width: 100%;
  border-collapse: collapse;
}

.users-table thead th {
  padding: 12px 16px;
  text-align: left;
  font-size: 12px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #64748b;
  background: #f9fafb;
  border-bottom: 1px solid #e5e7eb;
  cursor: default;
  user-select: none;
}

.users-table thead th[onClick] {
  cursor: pointer;
}

.users-table thead th:hover {
  color: #374151;
}

.sort-indicator {
  margin-left: 4px;
  font-size: 11px;
}

.users-table tbody td {
  padding: 12px 16px;
  font-size: 14px;
  color: #1e293b;
  border-bottom: 1px solid #f3f4f6;
}

.user-row {
  transition: background 0.15s;
}

.user-row:hover {
  background: #f9fafb;
}

/* Name Cell */
.name-cell {
  display: flex;
  align-items: center;
  gap: 12px;
}

.name-info {
  display: flex;
  align-items: center;
  gap: 8px;
}

.user-name {
  font-weight: 500;
}

.state-badge {
  font-size: 11px;
  padding: 1px 6px;
  border-radius: 4px;
}

.state-badge.inactive {
  background: #fee2e2;
  color: #dc2626;
}

/* Email */
.email-text {
  color: #64748b;
  font-size: 13px;
}

/* Role Badge */
.role-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 10px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 500;
  white-space: nowrap;
}

.role-short {
  font-weight: 700;
  font-size: 10px;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.coach-flag-badge {
  display: inline-flex;
  margin-left: 6px;
  padding: 2px 8px;
  border-radius: 12px;
  font-size: 11px;
  font-weight: 600;
  color: #0f766e;
  background: #ccfbf1;
  vertical-align: middle;
}

/* Primary */
.primary-star {
  color: #d97706;
  font-size: 18px;
}

.text-muted {
  color: #9ca3af;
}

.col-actions {
  width: 148px;
}

.user-row:has(.onboarding-tour-target-active),
.user-row:has(.department-member-actions--tour-hover) {
  background: #f0fdf4;
}

/* ========================================
   Modal
   ======================================== */
/* Modal overlay base uses shared ui/modals.css */

.modal-container {
  background: white;
  border-radius: 12px;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
  display: flex;
  flex-direction: column;
  max-height: 85vh;
}

.modal-sm {
  width: 100%;
  max-width: 480px;
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 16px 24px;
  border-bottom: 1px solid #e5e7eb;
}

.modal-header h3 {
  font-size: 16px;
  font-weight: 600;
  color: #1e293b;
  margin: 0;
}

.close-btn {
  background: none;
  border: none;
  color: #9ca3af;
  cursor: pointer;
  padding: 4px;
  border-radius: 4px;
  display: flex;
}

.close-btn:hover {
  color: #374151;
  background: #f3f4f6;
}

.modal-body {
  padding: 24px;
  overflow-y: auto;
}

.modal-add-user {
  overflow: visible;
}

.modal-add-user-wide {
  max-width: 520px;
}

.add-user-modal-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  width: 100%;
  justify-content: flex-end;
  align-items: center;
}

.settings-user-add-search-spotlight {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.groups-hint {
  margin: 0 0 10px;
  font-size: 12px;
  color: #64748b;
}

.groups-empty {
  margin: 0;
  font-size: 13px;
  color: #94a3b8;
}

.group-picker {
  max-height: 200px;
  overflow-y: auto;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  background: #f9fafb;
}

.group-picker-item {
  margin: 0;
  padding: 8px 12px;
  border-bottom: 1px solid #f1f5f9;
}

.group-picker-item--level-0 { padding-left: 12px; }
.group-picker-item--level-1 { padding-left: 32px; }
.group-picker-item--level-2 { padding-left: 52px; }
.group-picker-item--level-3 { padding-left: 72px; }
.group-picker-item--level-4 { padding-left: 92px; }

.group-picker-item:last-child {
  border-bottom: none;
}

.group-picker-checkbox {
  width: 100%;
}

.group-picker-row {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.group-picker-name {
  font-size: 14px;
  color: #374151;
}

.kind-badge {
  font-size: 11px;
  font-weight: 600;
  line-height: 1;
  padding: 3px 8px;
  border-radius: 999px;
  white-space: nowrap;
}

.kind-badge--bauprojekt {
  background: #fef3c7;
  color: #b45309;
}

.invite-by-email-box {
  display: flex;
  flex-direction: column;
  gap: 14px;
  margin-top: 8px;
  padding: 16px;
  background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
}

.invite-by-email-box__hero {
  display: flex;
  gap: 12px;
  align-items: flex-start;
}

.invite-by-email-box__icon {
  flex-shrink: 0;
  margin-top: 2px;
  color: #94a3b8;
  opacity: 0.9;
}

.invite-by-email-box__hero-text {
  min-width: 0;
  flex: 1;
}

.invite-by-email-lead {
  margin: 0 0 6px;
  font-size: 14px;
  font-weight: 600;
  line-height: 1.4;
  color: #1e293b;
}

.invite-by-email-box__hint {
  margin: 0;
  font-size: 13px;
  line-height: 1.45;
  color: #64748b;
}

.invite-by-email-box__divider-label {
  margin: 0;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #94a3b8;
}

.add-user-modal-body {
  overflow: visible;
}

.add-user-autocomplete-no-data {
  padding: 10px 14px;
  font-size: 13px;
  color: #64748b;
  line-height: 1.4;
}

.add-user-search-hint {
  margin: 6px 0 0;
  font-size: 13px;
  color: #64748b;
  line-height: 1.35;
}

.add-user-groups-block__label {
  margin: 0 0 4px;
  font-size: 12px;
  font-weight: 600;
  color: #374151;
}

.modal-footer {
  position: relative;
  z-index: 1;
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  padding: 16px 24px;
  border-top: 1px solid #e5e7eb;
}

/* ========================================
   Form Elements
   ======================================== */
/* Form group/select base uses shared ui/forms.css */

.checkbox-label {
  display: flex !important;
  align-items: center;
  gap: 8px;
  cursor: pointer;
}

.checkbox-label input[type="checkbox"] {
  width: 18px;
  height: 18px;
  accent-color: var(--color-primary, #4f46e5);
}

.loading-inline {
  display: flex;
  align-items: center;
  gap: 10px;
  color: #64748b;
  font-size: 13px;
  padding: 12px 0;
}

.no-users-hint {
  color: #64748b;
  font-size: 13px;
  padding: 12px;
  background: #f9fafb;
  border-radius: 8px;
}

/* Form input base uses shared ui/forms.css */
</style>
