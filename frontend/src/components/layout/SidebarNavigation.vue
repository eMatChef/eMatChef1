<template>
  <v-navigation-drawer
    :key="mdAndUp ? 'nav-desktop' : 'nav-mobile'"
    v-model="drawerOpen"
    class="emc-sidebar-drawer sidebar"
    color="#26353b"
    disable-resize-watcher
    :permanent="mdAndUp"
    :temporary="!mdAndUp"
    :rail="mdAndUp"
    expand-on-hover
    width="240"
    rail-width="64"
    @mouseenter="isHovered = true"
    @mouseleave="isHovered = false"
  >
    <!-- Logo -->
    <div class="sidebar-logo">
      <router-link :to="homeLink" class="logo-link">
        <EmcLogoMark size="sm" />
        <span class="logo-text" :class="{ visible: showNavLabels }">eMatChef</span>
      </router-link>
    </div>
    
    <!-- Navigation Items -->
    <nav class="sidebar-nav" data-onboarding="sidebar-nav">
      <router-link
        v-if="isPendingAssignmentRoute"
        to="/pending-assignment"
        class="nav-item"
        :class="{ active: $route.path === '/pending-assignment' }"
      >
        <v-icon icon="mdi-clipboard-list" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.pendingNew') }}</span>
      </router-link>

      <!-- Home: Übersicht für alle (Department-Dashboard bzw. Admin-Übersicht) -->
      <router-link
        v-if="!isPendingAssignmentRoute"
        :to="mainDashboardLink"
        class="nav-item"
        :class="{ active: isMainDashboardNavActive }"
        data-onboarding="nav-dashboard"
        :title="!showNavLabels ? mainDashboardNavLabel : undefined"
      >
        <v-icon :icon="mainDashboardNavIcon" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ mainDashboardNavLabel }}</span>
      </router-link>

      <!-- Supplier-only: gleiche Top-Level-Icons wie die Abteilungs-App -->
      <template v-if="!isPendingAssignmentRoute && showMyCompanySection && authStore.isSupplierOnly">
        <router-link
          v-for="item in supplierNavItems"
          :key="item.id"
          :to="supplierLink(item.path)"
          class="nav-item"
          :class="{ active: item.active }"
          :title="!showNavLabels ? item.label : undefined"
        >
          <v-icon :icon="item.icon" class="nav-icon nav-icon--mdi" size="20" />
          <span class="nav-label" :class="{ visible: showNavLabels }">{{ item.label }}</span>
        </router-link>
      </template>

      <!-- Department + Supplier: «Meine Firma» mit Icons auch im Rail -->
      <div
        v-else-if="!isPendingAssignmentRoute && showMyCompanySection"
        class="nav-section"
      >
        <button
          type="button"
          class="nav-item nav-item--toggle"
          :class="{ active: isSupplierRoute }"
          :title="!showNavLabels ? t('sidebar.myCompany') : undefined"
          @click="toggleMyCompany"
        >
          <v-icon icon="mdi-package-variant" class="nav-icon nav-icon--mdi" size="20" />
          <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.myCompany') }}</span>
          <v-icon
            icon="mdi-chevron-down"
            class="nav-chevron nav-chevron--mdi"
            :class="{
              'nav-chevron--collapsed': !myCompanyExpanded,
              'nav-chevron--rail-hidden': !showNavLabels,
            }"
            size="14"
          />
        </button>
        <template v-if="myCompanyExpanded">
          <router-link
            v-for="item in mixedSupplierNavItems"
            :key="item.id"
            :to="supplierLink(item.path)"
            class="nav-item nav-item--sub"
            :class="{ active: item.active }"
            :title="!showNavLabels ? item.label : undefined"
          >
            <v-icon :icon="item.icon" class="nav-icon nav-icon--mdi" size="18" />
            <span class="nav-label nav-label--sub" :class="{ visible: showNavLabels }">
              {{ item.label }}
            </span>
          </router-link>
        </template>
      </div>

      <!-- Organisation & Abteilungen: Superadmin / Organisationschef / Suborgchef -->
      <router-link
        v-if="!isPendingAssignmentRoute && hasGlobalAdminAccess"
        :to="verwaltungEntryLink"
        class="nav-item"
        :class="{ active: isVerwaltungNavActive }"
        :title="!showNavLabels ? t('sidebar.siteAdmin') : undefined"
      >
        <v-icon icon="mdi-shield-account" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.siteAdmin') }}</span>
      </router-link>

      <!-- Öffentliche Webseite (Startseite, Blog, FAQ …): Superadmin / Webadmin -->
      <router-link
        v-if="!isPendingAssignmentRoute && canEditPublicWebsite"
        to="/site-inhalt"
        class="nav-item"
        :class="{ active: $route.path.startsWith('/site-inhalt') }"
        :title="!showNavLabels ? t('sidebar.website') : undefined"
      >
        <v-icon icon="mdi-web" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.website') }}</span>
      </router-link>

      <!-- Etikettenservice: Superadmin / Freigabe; Zahl = neue Bestellungen -->
      <router-link
        v-if="!isPendingAssignmentRoute && authStore.canRunLabelService"
        to="/etikettenservice"
        class="nav-item"
        :class="{ active: $route.path.startsWith('/etikettenservice') }"
        :title="labelServiceTitle"
      >
        <span class="nav-icon-wrap">
          <v-icon icon="mdi-qrcode" class="nav-icon nav-icon--mdi" size="20" />
          <span v-if="newLabelOrders > 0 && !showNavLabels" class="nav-badge nav-badge--rail">{{ newLabelOrders }}</span>
        </span>
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.labelService') }}</span>
        <span v-if="newLabelOrders > 0 && showNavLabels" class="nav-badge">{{ newLabelOrders }}</span>
      </router-link>

      <div
        v-if="!isPendingAssignmentRoute && hasGlobalAdminAccess && showStandardDeptSidebarLinks"
        class="nav-divider"
      />

      <!-- Grossanlass mit offener Ersteinrichtung: volle Navigation, gesperrte Bereiche sichtbar aber deaktiviert (Server sperrt verbindlich) -->
      <div
        v-if="!gaSetupPending || gaSetupRole"
        :class="{ 'nav-setup-locked': gaSetupPending }"
        :title="gaSetupPending ? t('sidebar.gaSetupLockedHint') : undefined"
        :aria-disabled="gaSetupPending ? 'true' : undefined"
        @click.capture="onSetupLockedClick"
      >
      <!-- Aktivitäten -->
      <router-link
        v-if="!isPendingAssignmentRoute && !isAdminDashboardRoute && showActivitiesMenu && hasDepartmentContext && !isGrossanlassDept"
        :to="getLink('/dep/activities')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('activities') }"
        data-onboarding="nav-activities"
      >
        <v-icon icon="mdi-calendar" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.activities') }}</span>
      </router-link>

      <!-- Grossanlass MW/CMW: gruppierte Master-Sicht (Anlass, Material, Logistik, Betrieb, Finanzen, Kommunikation) -->
      <template v-if="useGroupedGaNav && !isPendingAssignmentRoute">
      <div class="nav-group-label" :class="{ 'nav-group-label--rail': !showNavLabels }">
        <span v-if="showNavLabels">{{ t('sidebar.group.anlass') }}</span>
      </div>
      <router-link
        v-if="true"
        :to="getLink('/ga/my-unit')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('mein-ressort') }"
        :title="t('sidebar.ressortsHint')"
      >
        <v-icon icon="mdi-home-group" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.ressorts') }}</span>
      </router-link>
      <router-link
        v-if="showGrossanlassPlanungMenu"
        :to="getLink('/ga/planning')"
        class="nav-item"
        :class="{ active: isPlanungNavActive }"
        :title="t('sidebar.planungHint')"
      >
        <v-icon icon="mdi-calendar-clock" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.planung') }}</span>
      </router-link>
      <router-link
        v-if="showGrossanlassHelferpoolMenu"
        :to="getLink('/ga/helper-pool')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('helferpool') }"
        :title="t('sidebar.helferpoolHint')"
      >
        <v-icon icon="mdi-account-group-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.helferpool') }}</span>
      </router-link>
      <router-link
        v-if="true"
        :to="tasksLink"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('tasks') }"
        :title="tasksNavTitle"
      >
        <v-icon icon="mdi-clipboard-list" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.tasks') }}</span>
      </router-link>
      <div class="nav-group-label" :class="{ 'nav-group-label--rail': !showNavLabels }">
        <span v-if="showNavLabels">{{ t('sidebar.group.material') }}</span>
      </div>
      <router-link
        v-if="showGrossanlassBeschaffungMenu"
        :to="grossanlassBeschaffungLink"
        class="nav-item"
        :class="{ active: isGrossanlassBeschaffungNavActive }"
        :title="t('sidebar.beschaffungHint')"
      >
        <v-icon icon="mdi-cart-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.beschaffung') }}</span>
      </router-link>
      <router-link
        v-if="showGrossanlassUebersichtMenu"
        :to="getLink('/ga/material')"
        class="nav-item"
        :class="{ active: isGrossanlassMaterialNavActive }"
        :title="t('sidebar.materialHint')"
      >
        <v-icon icon="mdi-package-variant" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.material') }}</span>
      </router-link>
      <div class="nav-group-label" :class="{ 'nav-group-label--rail': !showNavLabels }">
        <span v-if="showNavLabels">{{ t('sidebar.group.logistik') }}</span>
      </div>
      <router-link
        v-if="showGrossanlassLogistikMenu"
        :to="getLink('/ga/logistics')"
        class="nav-item"
        :class="{ active: isGrossanlassLogistikNavActive }"
        :title="t('sidebar.logistikHint')"
      >
        <v-icon icon="mdi-truck-fast-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.logistik') }}</span>
      </router-link>
      <div class="nav-group-label" :class="{ 'nav-group-label--rail': !showNavLabels }">
        <span v-if="showNavLabels">{{ t('sidebar.group.betrieb') }}</span>
      </div>
      <router-link
        v-if="showGrossanlassWorkshopMenu"
        :to="getLink('/ga/workshop')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('werkstatt') }"
        :title="t('sidebar.grossanlassWorkshopHint')"
      >
        <v-icon icon="mdi-wrench" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.workshop') }}</span>
      </router-link>
      <div class="nav-group-label" :class="{ 'nav-group-label--rail': !showNavLabels }">
        <span v-if="showNavLabels">{{ t('sidebar.group.finanzen') }}</span>
      </div>
      <router-link
        v-if="showGrossanlassKostenMenu"
        :to="getLink('/ga/costs')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('kosten') }"
        :title="t('sidebar.kostenHint')"
      >
        <v-icon icon="mdi-cash-multiple" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.kosten') }}</span>
      </router-link>
      <router-link
        v-if="showGrossanlassClosureMenu"
        :to="getLink('/ga/closure')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('closure') }"
        :title="t('sidebar.closureHint')"
      >
        <v-icon icon="mdi-archive-lock-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.closure') }}</span>
      </router-link>
      <div class="nav-group-label" :class="{ 'nav-group-label--rail': !showNavLabels }">
        <span v-if="showNavLabels">{{ t('sidebar.group.kommunikation') }}</span>
      </div>
      <router-link
        v-if="true"
        :to="notificationsLink"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('notifications') }"
      >
        <v-icon icon="mdi-bell-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.nachrichten') }}</span>
      </router-link>
      <router-link
        v-if="showGrossanlassUebersichtMenu"
        :to="getLink('/ga/displays')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('displays') }"
        :title="t('sidebar.displaysHint')"
      >
        <v-icon icon="mdi-television" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.displays') }}</span>
      </router-link>
      </template>

      <template v-if="!useGroupedGaNav">
      <!-- Grossanlass: Einstellungen (Ressorts, Bauprojekte, Stammdaten) -->
      <router-link
        v-if="!isPendingAssignmentRoute && !gaSetupPending && isGrossanlassDept && showDeptContextSidebarLinks && !isUserRole && !isBereichsleitung"
        :to="getLink('/ga/activity-settings')"
        class="nav-item"
        :class="{ active: isGrossanlassEinstellungenNavActive }"
        :title="grossanlassEinstellungenNavTitle"
      >
        <v-icon icon="mdi-tune" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.grossanlassEinstellungen') }}</span>
      </router-link>

      <!-- Mein Ressort: jeder GA-Mensch gehört irgendwo hin (Helfer-Home bleibt der Dashboard-Link) -->
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showMeinRessortSidebarLink"
        :to="getLink('/ga/my-unit')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('mein-ressort') }"
        :title="meinRessortSidebarHint"
      >
        <v-icon icon="mdi-home-group" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.meinRessort') }}</span>
      </router-link>

      <!-- Meine Einsätze (Helfer) -->
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showMeineEinsaetzeSidebarLink"
        :to="getLink('/ga/my-assignments')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('meine-einsaetze') }"
        :title="t('sidebar.meineEinsaetzeHint')"
      >
        <v-icon icon="mdi-truck-delivery-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.meineEinsaetze') }}</span>
      </router-link>

      <!-- Planung: Wünsche, Aufträge, Belegung — gleiche Tabs für MW, CMW, OK und Bereichsleitung -->
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassPlanungMenu"
        :to="getLink('/ga/planning')"
        class="nav-item"
        :class="{ active: isPlanungNavActive }"
        :title="t('sidebar.planungHint')"
      >
        <v-icon icon="mdi-calendar-clock" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.planung') }}</span>
      </router-link>

      <!-- Beschaffung (Grossanlass, MW/CMW oder Ressort-Delegierte) -->
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassBeschaffungMenu"
        :to="grossanlassBeschaffungLink"
        class="nav-item"
        :class="{ active: isGrossanlassBeschaffungNavActive }"
        :title="t('sidebar.beschaffungHint')"
      >
        <v-icon icon="mdi-cart-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.beschaffung') }}</span>
      </router-link>

      <!-- Anfragen (Komm/Spon; MW/CMW über Beschaffung) -->
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassAnfragenSidebarLink"
        :to="getLink('/ga/procurement/inquiries')"
        class="nav-item"
        :class="{ active: isGrossanlassBeschaffungNavActive }"
        :title="t('sidebar.anfragenHint')"
      >
        <v-icon icon="mdi-email-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.anfragen') }}</span>
      </router-link>

      <!-- Kosten (Grossanlass, MW/DC) — nicht Pfadi-Buchhaltung -->
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassKostenMenu"
        :to="getLink('/ga/costs')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('kosten') }"
        :title="t('sidebar.kostenHint')"
      >
        <v-icon icon="mdi-cash-multiple" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.kosten') }}</span>
      </router-link>
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassClosureMenu"
        :to="getLink('/ga/closure')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('closure') }"
        :title="t('sidebar.closureHint')"
      >
        <v-icon icon="mdi-archive-lock-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.closure') }}</span>
      </router-link>

      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassMaterialsMenu"
        :to="getLink('/ga/vehicles')"
        class="nav-item"
        :class="{ active: isGrossanlassFahrzeugeNavActive }"
        :title="t('sidebar.fahrzeugeHint')"
      >
        <v-icon icon="mdi-truck-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.fahrzeuge') }}</span>
      </router-link>

      <!-- Materialübersicht: Bestand, Wareneingang, was weg ist -->
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassUebersichtSidebarLink"
        :to="getLink('/ga/material')"
        class="nav-item"
        :class="{ active: isGrossanlassMaterialNavActive }"
        :title="t('sidebar.materialHint')"
      >
        <v-icon icon="mdi-truck-delivery-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.material') }}</span>
      </router-link>

      <!-- Werkstatt (Grossanlass): eigene Fälle, nicht Pfadi-workshop_ticket -->
      <router-link
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassWorkshopMenu"
        :to="getLink('/ga/workshop')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('werkstatt') }"
        :title="t('sidebar.grossanlassWorkshopHint')"
      >
        <v-icon icon="mdi-wrench" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.workshop') }}</span>
      </router-link>

      <div
        v-if="!isPendingAssignmentRoute && isGrossanlassDept && showDeptContextSidebarLinks && showGrossanlassBeschaffungMenu"
        class="nav-divider"
      />
      </template>


      <!-- Materialien -->
      <router-link
        v-if="!isPendingAssignmentRoute && !isAdminDashboardRoute && showMaterialsMenu && hasDepartmentContext && !isGrossanlassDept"
        :to="getLink('/dep/materials')"
        class="nav-item"
        :class="{ active: $route.path.includes('/materials') }"
        data-onboarding="nav-materials"
      >
        <v-icon icon="mdi-package-variant" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.materials') }}</span>
      </router-link>

      <!-- Buchhaltung (nur Materialchef / Departmentchef) -->
      <router-link
        v-if="!isPendingAssignmentRoute && !isAdminDashboardRoute && showAccountingMenu && hasDepartmentContext && !isGrossanlassDept"
        :to="getLink('/dep/accounting')"
        class="nav-item"
        :class="{ active: isAccountingNavActive }"
      >
        <v-icon icon="mdi-cash" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.accounting') }}</span>
      </router-link>

      <!-- Kontakte -->
      <router-link
        v-if="!isPendingAssignmentRoute && showStandardDeptSidebarLinks"
        :to="getLink('/dep/contacts')"
        class="nav-item"
        :class="{ active: $route.path.includes('/contacts') }"
        data-onboarding="nav-contacts"
      >
        <v-icon icon="mdi-account-group" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.contacts') }}</span>
      </router-link>

      <!-- Aufgaben -->
      <router-link
        v-if="!isPendingAssignmentRoute && !useGroupedGaNav && (showGrossanlassHelperNav ? showGrossanlassHelperSidebarLinks : showDeptContextSidebarLinks)"
        :to="tasksLink"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('tasks') }"
        data-onboarding="nav-tasks"
        :title="tasksNavTitle"
      >
        <span class="nav-icon-wrap">
          <v-icon icon="mdi-clipboard-list" class="nav-icon nav-icon--mdi" size="20" />
          <span v-if="printCartCount > 0 && canManageQrContact && !showNavLabels" class="nav-badge nav-badge--rail">
            {{ printCartCount > 99 ? '99+' : printCartCount }}
          </span>
        </span>
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.tasks') }}</span>
        <span v-if="printCartCount > 0 && canManageQrContact && showNavLabels" class="nav-badge">
          {{ printCartCount > 99 ? '99+' : printCartCount }}
        </span>
      </router-link>

      <!-- Nachrichtenzentrale (unter Aufgaben) -->
      <router-link
        v-if="!isPendingAssignmentRoute && !useGroupedGaNav && showDeptContextSidebarLinks && !showGrossanlassHelperNav"
        :to="notificationsLink"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('notifications') }"
        data-onboarding="nav-notifications"
      >
        <v-icon icon="mdi-bell-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.notifications') }}</span>
      </router-link>

      <!-- Horizontaler Balken (Divider) -->
      <div
        v-if="!isPendingAssignmentRoute && !useGroupedGaNav && (showStandardDeptSidebarLinks || (isGrossanlassDept && showDeptContextSidebarLinks))"
        class="nav-divider"
      />

      <!-- Werkstatt -->
      <router-link
        v-if="!isPendingAssignmentRoute && !isAdminDashboardRoute && showWorkshopMenu && hasDepartmentContext && !isGrossanlassDept"
        :to="getLink('/dep/workshop')"
        class="nav-item"
        :class="{ active: isDeptSectionNavActive('workshop') }"
      >
        <v-icon icon="mdi-wrench" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.workshop') }}</span>
      </router-link>

      <!-- Statistik -->
      <router-link
        v-if="!isPendingAssignmentRoute && showStandardDeptSidebarLinks && showStatisticsMenu"
        :to="getLink('/dep/statistics')"
        class="nav-item"
        :class="{ active: $route.path.includes('/statistics') }"
      >
        <v-icon icon="mdi-chart-bar" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.statistics') }}</span>
      </router-link>

      <!-- Shop (MW/DC, nur wenn Firmen Artikel oder eMatChef Etiketten anbieten) -->
      <router-link
        v-if="!isPendingAssignmentRoute && !isAdminDashboardRoute && showSupplierShopNav && hasDepartmentContext && !isGrossanlassDept"
        :to="getLink('/dep/supplier-shop')"
        class="nav-item"
        :class="{ active: $route.path.includes('/supplier-shop') }"
      >
        <v-icon icon="mdi-store" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.supplierShop') }}</span>
      </router-link>

      </div>

      <router-link
        v-if="gaSetupPending && gaSetupRole && !isPendingAssignmentRoute"
        :to="getLink('/ga/activity-settings')"
        class="nav-item"
        :class="{ active: isGrossanlassEinstellungenNavActive }"
        :title="grossanlassEinstellungenNavTitle"
        data-onboarding="nav-ga-verwalten"
      >
        <v-icon icon="mdi-tune" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.grossanlassVerwalten') }}</span>
      </router-link>

      <template v-if="useGroupedGaNav && !isPendingAssignmentRoute && !gaSetupPending">
        <div class="nav-divider" />
        <router-link
          :to="getLink('/ga/activity-settings')"
          class="nav-item"
          :class="{ active: isGrossanlassEinstellungenNavActive }"
          :title="grossanlassEinstellungenNavTitle"
          data-onboarding="nav-ga-verwalten"
        >
          <v-icon icon="mdi-tune" class="nav-icon nav-icon--mdi" size="20" />
          <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.grossanlassVerwalten') }}</span>
        </router-link>
      </template>

      <!-- Konfiguration: im Grossanlass vor der Freigabe der Ersteinrichtung gesperrt (sichtbar, ausgegraut) -->
      <div
        :class="['nav-setup-wrap', { 'nav-setup-locked': gaSettingsLocked }]"
        :title="gaSettingsLocked ? t('sidebar.gaSetupLockedHint') : undefined"
        :aria-disabled="gaSettingsLocked ? 'true' : undefined"
        @click.capture="onSettingsLockedClick"
      >
      <router-link
        v-if="!isPendingAssignmentRoute && (!gaSetupPending || gaSetupRole) && (showGrossanlassHelperNav ? showGrossanlassHelperSidebarLinks : showDeptContextSidebarLinks)"
        :to="getLink(isGrossanlassDept ? '/ga/settings' : '/dep/settings')"
        class="nav-item"
        :class="{ active: $route.path.includes('/settings') }"
        data-onboarding="nav-settings"
      >
        <v-icon icon="mdi-cog-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.settings') }}</span>
        <v-icon v-if="gaSettingsLocked" icon="mdi-lock-outline" class="nav-lock-icon" size="16" />
      </router-link>
      </div>

      <router-link
        v-if="!isPendingAssignmentRoute && showDevSandboxLink"
        :to="getLink('/dep/dev/ui-playground')"
        class="nav-item"
        :class="{ active: isDevPlaygroundNavActive }"
      >
        <v-icon icon="mdi-flask-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.devUiPlayground') }}</span>
      </router-link>

      <!-- Grossanlass: eigene GA-Hilfe statt Department-Hilfe -->
      <router-link
        v-if="!isPendingAssignmentRoute && showDeptContextSidebarLinks && isGrossanlassDept"
        :to="getLink('/ga/help/ga')"
        class="nav-item"
        :class="{ active: $route.name === 'GrossanlassHilfe' }"
      >
        <v-icon icon="mdi-help-circle-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.help') }}</span>
      </router-link>

      <router-link
        v-if="!isPendingAssignmentRoute && showStandardDeptSidebarLinks"
        :to="helpNavLink"
        class="nav-item"
        :class="{ active: isHelpNavActive }"
      >
        <v-icon icon="mdi-help-circle-outline" class="nav-icon nav-icon--mdi" size="20" />
        <span class="nav-label" :class="{ visible: showNavLabels }">{{ t('sidebar.help') }}</span>
        <span
          v-if="helpOnboardingBadgeCount > 0 && showNavLabels"
          class="nav-badge"
        >
          {{ helpOnboardingBadgeCount }}
        </span>
      </router-link>

    </nav>
    
    <!-- Bottom Actions -->
    <div class="sidebar-footer">
      
    </div>
  </v-navigation-drawer>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useDisplay } from 'vuetify'
import { useAuthStore } from '@/stores/auth'
import { isDepartmentBasicMemberRole, useDepartmentMemberRole } from '@/composables/useDepartmentMemberRole'
import {
  DepartmentPermission as DP,
  GrossanlassPermission as GP,
  useDepartmentPermissions,
  type PermissionKey,
} from '@/composables/useDepartmentPermissions'
import {
  gaIsBereichsleitung,
  gaIsGrossanlassHelper,
} from '@/utils/grossanlassAccess'
import { gaHomePath, gaHomeKind, gaIsRoleHomePath } from '@/utils/grossanlassHome'
import { resolveVerwaltungLandingPath } from '@/utils/verwaltungNavigation'
import { usePrintCart } from '@/composables/usePrintCart'
import { canUseDepartmentOnboarding, canUseGrossanlassSetupTour, canUseHelpEinrichtung } from '@/utils/onboardingGate'
import { countOpenChecklistItems } from '@/utils/onboardingChecklist'
import {
  isOnboardingDone,
  readOnboardingState,
} from '@/utils/departmentOnboarding'
import EmcLogoMark from '@/components/brand/EmcLogoMark.vue'
import { isDevToolsEnvironment } from '@/utils/devEnvironmentBanner'
import { getSupplierShopAvailability } from '@/api/supplierShop'
import { countNewLabelOrders } from '@/api/labelShop'
const route = useRoute()
const { t } = useI18n()
const authStore = useAuthStore()
const { isUserRole, canManageQrContact } = useDepartmentMemberRole()
const { can: canIn, canAny: canAnyIn } = useDepartmentPermissions()
const { count: printCartCount, refresh: refreshPrintCart } = usePrintCart()
const { mdAndUp } = useDisplay()
const drawerOpen = defineModel<boolean>({ default: false })
const isHovered = ref(false)

const showNavLabels = computed(() => !mdAndUp.value || isHovered.value)

/** Desktop: Rail immer sichtbar (drawerOpen=true). Mobile: zu bei Resize, sonst bleibt translateX(-width) hängen. */
watch(
  mdAndUp,
  (desktop) => {
    drawerOpen.value = desktop
  },
  { immediate: true },
)

watch(
  () => route.fullPath,
  () => {
    if (!mdAndUp.value) {
      drawerOpen.value = false
    }
  },
)
const myCompanyExpanded = ref(false)

// Department-ID aus Route oder Store
/** Recht im angezeigten Department laut Session (nur Menü; das Backend autorisiert). */
const can = (key: PermissionKey) => canIn(key, departmentId.value)
const canAny = (keys: PermissionKey[]) => canAnyIn(keys, departmentId.value)

const departmentId = computed(() => {
  return (route.params.departmentId as string) || authStore.activeDepartmentId || ''
})

const isSupplierRoute = computed(() => route.path.startsWith('/supplier/'))
const supplierCompanyId = computed(
  () =>
    (route.params.companyId as string) ||
    authStore.activeSupplierCompanyId ||
    authStore.activeSupplierCompanies[0]?.id ||
    ''
)
const showMyCompanySection = computed(() => authStore.hasSupplierAccess)
const hasDepartmentContext = computed(
  () => !authStore.isSupplierOnly && !!(departmentId.value || authStore.departments.length)
)
const isCurrentSupplierAdmin = computed(() => {
  const id = supplierCompanyId.value
  const company = authStore.activeSupplierCompanies.find((c) => c.id === id)
  return company?.role === 'admin'
})

const showSupplierCatalogLink = computed(() => {
  const id = supplierCompanyId.value
  const company = authStore.activeSupplierCompanies.find((c) => c.id === id)
  return company?.capabilities?.includes('catalog') ?? false
})

const showSupplierDeliveryLink = computed(() => {
  const id = supplierCompanyId.value
  const company = authStore.activeSupplierCompanies.find((c) => c.id === id)
  return company?.capabilities?.includes('delivery') ?? false
})

const showSupplierTemplatesLink = computed(() => {
  const id = supplierCompanyId.value
  const company = authStore.activeSupplierCompanies.find((c) => c.id === id)
  return company?.capabilities?.includes('templates') ?? false
})

const showSupplierRepairsLink = computed(() => {
  const id = supplierCompanyId.value
  const company = authStore.activeSupplierCompanies.find((c) => c.id === id)
  return company?.capabilities?.includes('repairs') ?? false
})

watch(
  isSupplierRoute,
  (active) => {
    if (active) myCompanyExpanded.value = true
  },
  { immediate: true }
)

function toggleMyCompany() {
  myCompanyExpanded.value = !myCompanyExpanded.value
}

function supplierLink(subpath: string): string {
  const id = supplierCompanyId.value
  if (!id) return '/pending-assignment'
  return `/supplier/${id}${subpath}`
}

type SupplierNavItem = {
  id: string
  path: string
  icon: string
  label: string
  active: boolean
}

const isSupplierDashboardActive = computed(
  () => isSupplierRoute.value && /\/dashboard\/?$/.test(route.path),
)
const isSupplierProfileActive = computed(
  () => isSupplierRoute.value && route.path.includes('/profile'),
)
const isSupplierTeamActive = computed(() => isSupplierRoute.value && route.path.includes('/team'))
const isSupplierCatalogActive = computed(() => isSupplierRoute.value && route.path.includes('/catalog'))
const isSupplierDeliveriesActive = computed(() => isSupplierRoute.value && route.path.includes('/deliveries'))
const isSupplierTemplatesActive = computed(
  () =>
    isSupplierRoute.value &&
    route.path.includes('/templates') &&
    !route.path.includes('/repair-templates'),
)
const isSupplierRepairsActive = computed(
  () => isSupplierRoute.value && /\/repairs(\/|$)/.test(route.path) && !route.path.includes('/repair-templates'),
)
const isSupplierRepairOrdersActive = computed(() => isSupplierRoute.value && route.path.includes('/repair-orders'))
const isSupplierRepairTemplatesActive = computed(
  () => isSupplierRoute.value && route.path.includes('/repair-templates'),
)

/** Lieferanten-Menü ohne Dashboard (das sitzt oben). */
const supplierNavItems = computed((): SupplierNavItem[] => {
  const items: SupplierNavItem[] = []
  if (showSupplierCatalogLink.value) {
    items.push({
      id: 'catalog',
      path: '/catalog',
      icon: 'mdi-storefront',
      label: t('sidebar.myCompanyCatalog'),
      active: isSupplierCatalogActive.value,
    })
  }
  if (showSupplierDeliveryLink.value) {
    items.push({
      id: 'deliveries',
      path: '/deliveries',
      icon: 'mdi-truck-delivery',
      label: t('sidebar.myCompanyDeliveries'),
      active: isSupplierDeliveriesActive.value,
    })
  }
  if (showSupplierTemplatesLink.value) {
    items.push({
      id: 'templates',
      path: '/templates',
      icon: 'mdi-file-document-multiple',
      label: t('sidebar.myCompanyTemplates'),
      active: isSupplierTemplatesActive.value,
    })
  }
  if (showSupplierRepairsLink.value) {
    items.push({
      id: 'repairs',
      path: '/repairs',
      icon: 'mdi-hammer-wrench',
      label: t('sidebar.myCompanyRepairs'),
      active: isSupplierRepairsActive.value,
    })
    items.push({
      id: 'repair-orders',
      path: '/repair-orders',
      icon: 'mdi-truck-delivery-outline',
      label: t('sidebar.myCompanyRepairOrders'),
      active: isSupplierRepairOrdersActive.value,
    })
    items.push({
      id: 'repair-templates',
      path: '/repair-templates',
      icon: 'mdi-clipboard-text',
      label: t('sidebar.myCompanyRepairTemplates'),
      active: isSupplierRepairTemplatesActive.value,
    })
  }
  items.push({
    id: 'profile',
    path: '/profile',
    icon: 'mdi-card-account-details',
    label: t('sidebar.myCompanyProfile'),
    active: isSupplierProfileActive.value,
  })
  if (isCurrentSupplierAdmin.value) {
    items.push({
      id: 'team',
      path: '/team',
      icon: 'mdi-account-group',
      label: t('sidebar.myCompanyTeam'),
      active: isSupplierTeamActive.value,
    })
  }
  return items
})

/** Mit Department: Dashboard der Firma als erster Unterpunkt. */
const mixedSupplierNavItems = computed((): SupplierNavItem[] => [
  {
    id: 'dashboard',
    path: '/dashboard',
    icon: 'mdi-view-grid',
    label: t('sidebar.dashboard'),
    active: isSupplierDashboardActive.value,
  },
  ...supplierNavItems.value,
])

const isPendingAssignmentRoute = computed(() => route.path === '/pending-assignment')
const isAdminDashboardRoute = computed(() => route.path.startsWith('/admin-dashboard'))
/** Unter /admin-dashboard ist die zweite Sidebar (Verwaltung) aktiv — Standard-Links würden sonst ausgeblendet. */
const showAppNavInAdminShell = computed(() => !isAdminDashboardRoute.value || isSuperAdmin.value)
/** Kontakte/Aufgaben/Statistik/Konfiguration sind Abteilungs-App — Superadmin braucht sie nicht (nur Verwaltung/Dashboard). */
const showDeptContextSidebarLinks = computed(
  () => showAppNavInAdminShell.value && !isSuperAdmin.value && hasDepartmentContext.value
)
const showDevSandboxLink = computed(
  () =>
    isDevToolsEnvironment() &&
    showAppNavInAdminShell.value &&
    !isPendingAssignmentRoute.value &&
    !isSupplierRoute.value
)
const isDevPlaygroundNavActive = computed(() => {
  const p = route.path
  return p.includes('/dev/ui-playground')
})
/** Einstieg Verwaltung: erste erreichbare Seite (nicht leere /verwaltung — die ist SA-only Global Addresses). */
const verwaltungEntryLink = computed(() => {
  if (isAdminDashboardRoute.value) {
    return resolveVerwaltungLandingPath(authStore, { isAdminDashboard: true })
  }
  if (!departmentId.value && isSuperAdmin.value) {
    return resolveVerwaltungLandingPath(authStore, { isAdminDashboard: true })
  }
  if (!departmentId.value) return '/pending-assignment'
  return resolveVerwaltungLandingPath(authStore, { departmentId: departmentId.value })
})

const isVerwaltungNavActive = computed(() => {
  const p = route.path
  if (p === '/admin-dashboard' || p.startsWith('/admin-dashboard/')) return true
  if (!p.includes('/verwaltung')) return false
  if (p.endsWith('/verwaltung/dashboard')) return false
  return true
})

/** Home = Department-Dashboard; Supplier-only → Firmen-Dashboard; Superadmin → /dashboard */
const mainDashboardLink = computed(() => {
  if (isPendingAssignmentRoute.value) return '/pending-assignment'
  if (authStore.isSupplierOnly && supplierCompanyId.value) {
    return `/supplier/${supplierCompanyId.value}/dashboard`
  }
  if (isSuperAdmin.value) return '/dashboard'
  const id = departmentId.value || authStore.activeDepartmentId
  if (id) {
    if (authStore.isDepartmentGrossanlass(id)) {
      return gaHomePath(id, authStore.currentDepartmentRole, {
        isBereichsleitung: isBereichsleitung.value,
      })
    }
    return `/${id}`
  }
  if (isAdminDashboardRoute.value) return '/admin-dashboard/verwaltung'
  return '/pending-assignment'
})

const isMainDashboardNavActive = computed(() => {
  const p = route.path
  if (authStore.isSupplierOnly && isSupplierDashboardActive.value) return true
  const id = departmentId.value || authStore.activeDepartmentId
  if (id && authStore.isDepartmentGrossanlass(id)) {
    return gaIsRoleHomePath(id, authStore.currentDepartmentRole, p, {
      isBereichsleitung: isBereichsleitung.value,
    })
  }
  if (id && (p === `/${id}` || p === `/${id}/dep/dashboard` || p === `/${id}/ga/dashboard`)) return true
  if (p === '/dashboard') return true
  return false
})

const grossanlassHomeKind = computed(() => {
  const id = departmentId.value || authStore.activeDepartmentId
  if (!id || !authStore.isDepartmentGrossanlass(id)) return null
  return gaHomeKind(authStore.currentDepartmentRole, {
    isBereichsleitung: isBereichsleitung.value,
  })
})

const mainDashboardNavLabel = computed(() => {
  switch (grossanlassHomeKind.value) {
    case 'mein-bereich':
      return t('sidebar.meinRessort')
    case 'mailbox':
      return t('sidebar.anfragen')
    case 'uebersicht':
      return t('sidebar.material')
    default:
      return t('sidebar.dashboard')
  }
})

const mainDashboardNavIcon = computed(() => {
  switch (grossanlassHomeKind.value) {
    case 'mein-bereich':
      return 'mdi-home-group'
    case 'mailbox':
      return 'mdi-email-outline'
    case 'uebersicht':
      return 'mdi-truck-delivery-outline'
    default:
      return 'mdi-view-grid'
  }
})

/** Rollen-Heimat ist schon der Dashboard-Link — kein zweiter identischer Eintrag darunter. */
const showMeinRessortSidebarLink = computed(() => grossanlassHomeKind.value !== 'mein-bereich')

const homeLink = computed(() => {
  if (isPendingAssignmentRoute.value) return '/pending-assignment'
  return mainDashboardLink.value
})
// SA/ORG/SUB kommen ausschließlich aus profile.roles, nicht aus Department-Membership.
// «isSuperAdmin» gilt nur im globalen Systemkontext: Ein Superadmin, der ein Department als normales Mitglied
// gewählt hat, sieht die Navigation dieses Departments (seine ausdrücklich zugewiesene Rolle).
const isSuperAdmin = computed(
  () => authStore.userRoles.includes('ROLE_SUPERADMIN') && authStore.isAdminContextActive
)
const canEditPublicWebsite = computed(
  () =>
    authStore.userRoles.includes('ROLE_SUPERADMIN') ||
    authStore.userRoles.includes('ROLE_WEBADMIN')
)
const hasGlobalAdminAccess = computed(() =>
  authStore.userRoles.includes('ROLE_SUPERADMIN') ||
  authStore.userRoles.includes('ROLE_ORGANISATIONSCHEF') ||
  authStore.userRoles.includes('ROLE_SUBORGCHEF') ||
  authStore.currentDepartmentRole === 'sa' ||
  authStore.currentDepartmentRole === 'org' ||
  authStore.currentDepartmentRole === 'sub'
)

const showActivitiesMenu = computed(() => !isSuperAdmin.value)

const isGrossanlassDept = computed(() => authStore.isDepartmentGrossanlass(departmentId.value))

/** Offene Ersteinrichtung des Grossanlasses: die Navigation zeigt nur die Einrichtung (Server sperrt unabhängig davon). */
const gaSetupPending = computed(() => authStore.isGrossanlassSetupPending(departmentId.value))
/** MW, Co-MW, OK-Leitung: dürfen einrichten und sehen deshalb «Grossanlass verwalten» und die Einstellungen. */
/** Konfiguration (/ga/settings) bleibt bis zur Freigabe der Ersteinrichtung gesperrt. */
const gaSettingsLocked = computed(() => gaSetupPending.value && isGrossanlassDept.value)

function onSettingsLockedClick(event: Event) {
  if (!gaSettingsLocked.value) return
  if ((event.target as HTMLElement | null)?.closest('a')) {
    event.preventDefault()
    event.stopPropagation()
  }
}

const gaSetupRole = computed(() => canUseGrossanlassSetupTour(authStore, departmentId.value))

/** Gesperrte Bereiche während der offenen Ersteinrichtung: Klick abfangen, nichts navigieren. */
function onSetupLockedClick(event: Event) {
  if (!gaSetupPending.value) return
  if ((event.target as HTMLElement | null)?.closest('a')) {
    event.preventDefault()
    event.stopPropagation()
  }
}

const showGrossanlassHelperNav = computed(
  () =>
    isGrossanlassDept.value
    && gaIsGrossanlassHelper(authStore.currentDepartmentRole)
    && !isBereichsleitung.value,
)

const meinRessortSidebarHint = computed(() =>
  showGrossanlassHelperNav.value
    ? t('sidebar.meinRessortHintHelper')
    : t('sidebar.meinRessortHint'),
)

/** Helfer: nur Mein Ressort, Meine Einsätze, Aufgaben, Konfiguration (gefiltert). */
const showGrossanlassHelperSidebarLinks = computed(
  () => showDeptContextSidebarLinks.value && showGrossanlassHelperNav.value,
)

const showMeineEinsaetzeSidebarLink = computed(() => can(GP.OWN_ASSIGNMENTS_VIEW))

const grossanlassEinstellungenNavTitle = computed(() => t('sidebar.grossanlassEinstellungenHint'))

const isGrossanlassEinstellungenNavActive = computed(() => {
  const path = route.path
  if (path.includes('/settings')) return false
  return path.includes('/activity-settings')
})

const isPlanungNavActive = computed(() => {
  const path = route.path
  if (path.includes('/settings') || path.includes('/activity-settings')) return false
  return path.includes('/planning')
})

/** MW/CMW: gruppierte Master-Navigation; übrige GA-Rollen behalten vorerst die bisherige Sidebar. */
const useGroupedGaNav = computed(
  () =>
    isGrossanlassDept.value
    && showDeptContextSidebarLinks.value
    && !isSuperAdmin.value
    && can(GP.STRUKTUR_MANAGE),
)

/** Logistik-Shell: gleiches Recht wie die Route `logistics` (Anlass-Überblick). */
const showGrossanlassLogistikMenu = computed(() => showGrossanlassUebersichtMenu.value && can(GP.OVERVIEW_VIEW))

const isGrossanlassFahrzeugeNavActive = computed(() => route.path.includes('/vehicles'))

/** Hauptnavigation ist kompakt: Beschaffung (inkl. Anfragen, Zusagen, Bestellungen, Budget) und Logistik (inkl. Fahrzeuge) sind je ein Eintrag. */
const isGrossanlassBeschaffungNavActive = computed(() => route.path.includes('/ga/procurement'))
const isGrossanlassLogistikNavActive = computed(
  () => /\/ga\/logistics(\/|$)/.test(route.path) || isGrossanlassFahrzeugeNavActive.value,
)

const isGrossanlassMaterialNavActive = computed(() =>
  /\/material(\/|$)/.test(route.path),
)

/** Phase 1 Grossanlass: nur Dashboard, Konfiguration (+ Sandbox in Dev) — Ressorts/Planung, Aufgaben, Nachrichten */
const showStandardDeptSidebarLinks = computed(
  () => showDeptContextSidebarLinks.value && !isGrossanlassDept.value,
)
const showMaterialsMenu = computed(() => !isSuperAdmin.value)
/** Werkstatt: nicht für Basissicht (u, l1–l3) — nur MW/DC */
const showWorkshopMenu = computed(() => {
  if (isSuperAdmin.value) return false
  return can(DP.WORKSHOP_MANAGE)
})

/** Statistik: wie Werkstatt — nicht für Basissicht */
const showStatisticsMenu = computed(() => !isDepartmentBasicMemberRole(authStore.currentDepartmentRole))

/** Buchhaltung: MW/DC voller Zugriff; L1–L3 nur Gruppenkosten */
const showAccountingMenu = computed(() => !isSuperAdmin.value && can(DP.ACCOUNTING_VIEW))

const isBereichsleitung = computed(() => gaIsBereichsleitung(authStore.currentDepartmentRole))
/** Beschaffung im eigenen Ressort-Zweig (`can_procure`), ohne volles Beschaffungsrecht. */
const isProcurementDelegate = computed(() => !can(GP.PROCUREMENT_MANAGE) && can(GP.PROCUREMENT_DELEGATE))

/** Grossanlass-Beschaffung: MW/CMW oder freigegebene Ressort-Delegierte (gleiche Rechte wie die Routen). */
const showGrossanlassBeschaffungMenu = computed(() => {
  if (isSuperAdmin.value || !isGrossanlassDept.value) return false
  return can(GP.PROCUREMENT_MANAGE) || can(GP.PROCUREMENT_DELEGATE)
})

const showGrossanlassMailboxOnlyMenu = computed(() => {
  if (isSuperAdmin.value || !isGrossanlassDept.value) return false
  if (showGrossanlassBeschaffungMenu.value) return false
  return can(GP.COMPANY_CONTACTS_VIEW)
})

const showGrossanlassClosureMenu = computed(() => !isSuperAdmin.value && isGrossanlassDept.value && can(GP.CLOSURE_VIEW))

const showGrossanlassKostenMenu = computed(() => {
  if (isSuperAdmin.value || !isGrossanlassDept.value) return false
  // gleiche Rechte wie die Route `costs` (Entscheid PO, 2026-12-21; Delegierte sehen ihren Zweig)
  return canAny([GP.PROCUREMENT_MANAGE, GP.PROCUREMENT_DELEGATE])
})

const grossanlassBeschaffungLink = computed(() =>
  getLink(isProcurementDelegate.value ? '/ga/procurement/offers' : '/ga/procurement'),
)

/** Stammdaten-Materialien: MW/CMW, Beschaffungs-Delegierte oder Bereichsleitung (Ansicht). */
const showGrossanlassMaterialsMenu = computed(
  () => showGrossanlassBeschaffungMenu.value || isBereichsleitung.value,
)

const showGrossanlassUebersichtMenu = computed(() => {
  if (isSuperAdmin.value || !isGrossanlassDept.value) return false
  return can(GP.MATERIAL_VIEW)
})

const showGrossanlassHelferpoolMenu = computed(() => {
  if (isSuperAdmin.value || !isGrossanlassDept.value) return false
  return can(GP.STAFFING_VIEW)
})

const showGrossanlassAnfragenSidebarLink = computed(
  () => showGrossanlassMailboxOnlyMenu.value && grossanlassHomeKind.value !== 'mailbox',
)

const showGrossanlassUebersichtSidebarLink = computed(
  () => showGrossanlassUebersichtMenu.value && grossanlassHomeKind.value !== 'uebersicht',
)

const showGrossanlassPlanungMenu = computed(() => showGrossanlassUebersichtMenu.value)

const showGrossanlassWorkshopMenu = computed(() => {
  if (isSuperAdmin.value || !isGrossanlassDept.value) return false
  return can(GP.PROCUREMENT_MANAGE)
})

/** Lieferanten-Shop: Materialwart / Departmentchef */
const showSupplierShopLink = computed(() => !isSuperAdmin.value && can(DP.SUPPLIER_SHOP_USE))

const supplierShopHasArticles = ref(false)

const showSupplierShopNav = computed(
  () => showSupplierShopLink.value && supplierShopHasArticles.value,
)

async function refreshSupplierShopAvailability() {
  const depId = departmentId.value
  if (!depId || !showSupplierShopLink.value || isGrossanlassDept.value) {
    supplierShopHasArticles.value = false
    return
  }
  try {
    const result = await getSupplierShopAvailability(depId)
    supplierShopHasArticles.value = result.has_articles || result.has_labels
  } catch {
    supplierShopHasArticles.value = false
  }
}

watch(
  [departmentId, showSupplierShopLink, isGrossanlassDept],
  () => {
    void refreshSupplierShopAvailability()
  },
  { immediate: true },
)

/** Neue Etikettenbestellungen: beim Laden, beim Öffnen und beim Verlassen des Etikettenservice. */
const newLabelOrders = ref(0)
const labelServiceTitle = computed(() =>
  newLabelOrders.value > 0 ? t('sidebar.labelServiceNew', { count: newLabelOrders.value }) : t('sidebar.labelService'),
)
watch(
  [() => authStore.canRunLabelService, () => route.path.startsWith('/etikettenservice')],
  async ([allowed]) => {
    newLabelOrders.value = allowed ? await countNewLabelOrders().catch(() => 0) : 0
  },
  { immediate: true },
)

const helpNavLink = computed(() => {
  const depId = departmentId.value
  if (!depId) return getLink('/dep/help/department')
  if (canUseDepartmentOnboarding(authStore, depId) && helpOnboardingBadgeCount.value > 0) {
    return getLink('/dep/help/tours')
  }
  if (canUseHelpEinrichtung(authStore, depId)) {
    return getLink('/dep/help/tours')
  }
  return getLink('/dep/help/department')
})

const isHelpNavActive = computed(() => route.path.includes('/help') && route.name !== 'GrossanlassHilfe')

const helpOnboardingBadgeCount = computed(() => {
  const depId = departmentId.value
  if (!depId || !canUseDepartmentOnboarding(authStore, depId)) return 0
  const profId = authStore.profileId
  if (!profId) return 0
  if (isOnboardingDone(profId, depId)) return 0
  const state = readOnboardingState(profId, depId)
  return countOpenChecklistItems(state.completed, state.skipped || {})
})

/** Sidebar: Buchhaltung aktiv bei allen Unterpfaden /accounting/… */
const isAccountingNavActive = computed(() => route.path.includes('/accounting'))

/** Hauptnav-Abschnitt aktiv — nicht wenn gleicher Name unter /settings/… (z. B. settings/workshop). */
function isDeptSectionNavActive(section: string): boolean {
  const path = route.path
  if (path.includes('/settings')) return false
  return path.includes(`/${section}`)
}

/** GA-Aufgaben liegen unter /ga/tasks, die allgemeine Aufgabenverwaltung bleibt unter /dep/tasks. */
const tasksLink = computed(() => {
  const id = (route.params.departmentId as string) || authStore.activeDepartmentId || ''
  return getLink(id && authStore.isDepartmentGrossanlass(id) ? '/ga/tasks' : '/dep/tasks')
})

/** Nachrichtenzentrale: Grossanlass unter /ga/notifications, sonst /dep/notifications. */
const notificationsLink = computed(() => {
  const id = (route.params.departmentId as string) || authStore.activeDepartmentId || ''
  return getLink(id && authStore.isDepartmentGrossanlass(id) ? '/ga/notifications' : '/dep/notifications')
})

const tasksNavTitle = computed(() => {
  const n = printCartCount.value
  if (canManageQrContact.value && n > 0) return `${t('sidebar.tasks')} · ${n}`
  return t('sidebar.tasks')
})

watch(
  departmentId,
  (id) => {
    if (canManageQrContact.value) void refreshPrintCart(id)
  },
  { immediate: true },
)

// Mit Department-Kontext immer /{id}/… — auch wenn die Route gerade /admin-dashboard ist (Store/Primär-Dept)

function getLink(path: string): string {
  let id = (route.params.departmentId as string) || authStore.activeDepartmentId || ''
  if (!id && authStore.departments?.length) {
    const d = authStore.departments.find((x) => x.is_primary) || authStore.departments[0]
    id = d.department_id
  }
  if (id) {
    if (path === '/dashboard') {
      return authStore.isDepartmentGrossanlass(id) ? `/${id}/ga/dashboard` : `/${id}/dep/dashboard`
    }
    if (
      hasGlobalAdminAccess.value &&
      (path === '/jobs' || path === '/support-requests')
    ) {
      return `/${id}/dep/verwaltung${path}`
    }
    return `/${id}${path}`
  }
  if (isAdminDashboardRoute.value) {
    if (path === '/dashboard' && isSuperAdmin.value) return '/dashboard'
    if (path === '/dashboard') return '/admin-dashboard/verwaltung'
    return `/admin-dashboard/verwaltung${path}`
  }
  if (isSuperAdmin.value) return '/dashboard'
  return '/pending-assignment'
}
</script>

<style scoped>
@import '@/styles/sidebar.css';

.nav-setup-wrap,
.nav-setup-locked {
  display: contents;
}
.nav-lock-icon {
  margin-left: auto;
  opacity: 0.8;
}
.nav-setup-locked .nav-item {
  opacity: 0.45;
  cursor: not-allowed;
}
.nav-setup-locked .nav-item:hover {
  background: transparent;
}
</style>
