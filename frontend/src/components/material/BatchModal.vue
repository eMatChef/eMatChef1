<template>
  <EDialog
    v-model="dialogOpen"
    :max-width="dialogMaxWidth"
    :title="isEditMode ? t('components.batchModal.editTitle') : t('components.batchModal.addTitle')"
    scrollable
    persistent
    card-class="batch-modal-card"
  >
    <div class="batch-modal-body batch-modal-body--dialog">
          <!-- Charge hinzufügen serialisiert: gleiches UI wie Material-Erstellwizard -->
          <div v-if="isSerializedAddMode" class="batch-serial-wizard">
              <div class="form-row mb-2">
                <label class="toggle-label">
                  <span class="toggle-wrapper">
                    <input v-model="serialLocationSameForAll" type="checkbox" class="toggle-input" />
                    <span class="toggle-slider toggle-slider--blue"></span>
                  </span>
                  <span class="toggle-text">
                    <span class="toggle-title">{{ t('components.batchModal.sameLocationTitle') }}</span>
                    <span class="toggle-desc">{{ t('components.batchModal.sameLocationDesc') }}</span>
                  </span>
                </label>
              </div>

              <div v-if="serialLocationSameForAll" class="form-group">
                <div class="stock-location-mode mb-2">
                  <label class="form-label-sm">{{ t('components.batchModal.mainStorageLabel') }}</label>
                  <div class="lagerung-switch" role="tablist">
                    <button
                      type="button"
                      class="lagerung-btn"
                      :class="{ active: stockLocationMode === 'slot' }"
                      @click="setStockLocationMode('slot')"
                    >
                      {{ t('components.batchModal.storageModeSlot') }}
                    </button>
                    <button
                      type="button"
                      class="lagerung-btn"
                      :class="{ active: stockLocationMode === 'kiste' }"
                      @click="setStockLocationMode('kiste')"
                    >
                      {{ t('components.batchModal.storageModeBox') }}
                    </button>
                    <button
                      type="button"
                      class="lagerung-btn"
                      :class="{ active: stockLocationMode === 'loose' }"
                      @click="setStockLocationMode('loose')"
                    >
                      {{ t('components.materialCreateWizard.tabLooseStorage') }}
                    </button>
                  </div>
                </div>
                <template v-if="stockLocationMode === 'slot'">
                  <StorageLocationPicker
                    :show-storage-address="true"
                    :storage-address-id="form.storage_address_id"
                    :storage-address-options="storageAddressOptions"
                    :rack-id="form.rack_id"
                    :slot-id="form.slot_id"
                    :racks="filteredRacks"
                    :slot-list="mainSlots"
                    :rack-label-formatter="formatRackOptionLabel"
                    :rack-option-title-formatter="(r) => rackPreviewTitles[r.id] || ''"
                    :slot-label-formatter="(slot) => formatSlotOptionLabel(form.rack_id, slot)"
                    :slot-option-title-formatter="(s) => slotPreviewTitles[`${String(form.rack_id || '')}:${String(s.id)}`] || ''"
                    :storage-address-label="t('components.batchModal.storageAddressLabel')"
                    :rack-label="t('components.batchModal.rackLabel')"
                    :slot-label="t('components.batchModal.slotLabel')"
                    :storage-address-placeholder="t('components.batchModal.storageAddressPlaceholder')"
                    :rack-placeholder="t('components.batchModal.rackPlaceholder')"
                    :slot-placeholder="t('components.batchModal.slotPlaceholder')"
                    @rackListMouseenter="prefetchVisibleRackPreviews(filteredRacks)"
                    @slotListMouseenter="prefetchSlotPreviewsForRack(String(form.rack_id || ''))"
                    @update:storageAddressId="form.storage_address_id = $event"
                    @storageAddressChange="onStorageAddressChange"
                    @update:rackId="onMainRackIdUpdate"
                    @update:slotId="form.slot_id = $event"
                    @slotChange="onSlotChange"
                  />
                </template>
                <template v-else-if="stockLocationMode === 'loose'">
                  <p class="batch-field-hint">{{ t('components.materialCreateWizard.looseStorageHint') }}</p>
                </template>
                <template v-else>
                  <label class="form-label-sm">{{ t('components.batchModal.storageModeBox') }}</label>
                  <select
                    v-model="form.container_batch_id"
                    class="batch-form-input form-select--sm"
                    @mouseenter="prefetchContainerPreviews()"
                    :title="getContainerPreviewTitle(form.container_batch_id)"
                  >
                    <option value="">{{ t('components.batchModal.selectBox') }}</option>
                    <option
                      v-for="cb in containerBatches"
                      :key="cb.id"
                      :value="cb.id"
                      :title="formatContainerBatchOptionFullLabel(cb)"
                    >
                      {{ formatContainerBatchOptionFullLabel(cb) }}
                    </option>
                  </select>
                </template>
              </div>

              <div class="serial-numbers-section">
                <div class="serial-header">
                  <label>{{ t('components.batchModal.serialNumbersHeading', { count: serializedQty }) }}</label>
                  <div class="serial-header-actions">
                    <button type="button" class="add-serial-btn" @click="addSerialNumber">
                      <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <line x1="12" y1="5" x2="12" y2="19"/>
                        <line x1="5" y1="12" x2="19" y2="12"/>
                      </svg>
                      {{ t('components.batchModal.addRow') }}
                    </button>
                    <button type="button" class="add-serial-btn" @click="toggleSerialScanner()">
                      {{ serialScannerActive ? t('components.batchModal.stopScan') : t('components.batchModal.scan') }}
                    </button>
                  </div>
                </div>
                <div class="slider-toggle-group">
                  <label class="toggle-label">
                    <span class="toggle-wrapper">
                      <input v-model="serialAutoGenerateEnabled" type="checkbox" class="toggle-input" />
                      <span class="toggle-slider toggle-slider--blue"></span>
                    </span>
                    <span class="toggle-text">
                      <span class="toggle-title">{{ t('components.batchModal.autoGenTitle') }}</span>
                      <span class="toggle-desc">{{ t('components.batchModal.autoGenDesc') }}</span>
                    </span>
                  </label>
                  <transition name="slide-down">
                    <div v-if="serialAutoGenerateEnabled" class="slider-details">
                      <div class="serial-auto-generate-row">
                        <div class="serial-auto-field serial-auto-field-prefix">
                          <label>{{ t('components.batchModal.prefix') }}</label>
                          <input
                            v-model="autoGenPrefix"
                            type="text"
                            class="form-input form-input-sm"
                            :placeholder="suggestedSerialPrefix || ''"
                          />
                        </div>
                        <div class="serial-auto-field">
                          <label>{{ t('components.batchModal.startNumber') }}</label>
                          <input v-model.number="autoGenStart" type="number" min="1" class="form-input form-input-sm" />
                        </div>
                        <div class="serial-auto-field">
                          <label>{{ t('components.batchModal.digits') }}</label>
                          <input v-model.number="autoGenPad" type="number" min="1" max="6" class="form-input form-input-sm" />
                        </div>
                        <div class="serial-auto-field">
                          <label>{{ t('components.batchModal.count') }}</label>
                          <input v-model.number="autoGenCount" type="number" min="1" class="form-input form-input-sm" />
                        </div>
                        <button type="button" class="add-serial-btn add-serial-btn-secondary" @click="generateSerialNumbers">
                          {{ t('components.batchModal.generateList') }}
                        </button>
                        <span class="serial-auto-preview">{{ autoGenPreview }}</span>
                      </div>
                    </div>
                  </transition>
                </div>
                <BarcodeScannerPanel
                  v-if="serialScannerActive"
                  :active="serialScannerActive"
                  mode="all"
                  :hint="t('components.batchModal.scannerHint')"
                  @detected="onSerialDetected"
                  @error="onSerialScannerError"
                />

                <div v-if="serialRows.length > 0" class="serial-list">
                  <div
                    v-for="(entry, index) in serialRows"
                    :key="entry.id"
                    class="serial-row"
                    :class="{ 'serial-row--shared-location': serialLocationSameForAll }"
                  >
                    <div class="serial-block serial-block--identity">
                      <label class="form-label-sm">{{ getSerialRowTitle(entry, index) }}</label>
                      <input
                        v-model="entry.serial_number"
                        type="text"
                        class="form-input serial-input"
                        :placeholder="t('components.batchModal.serialNumberPlaceholder')"
                        @keydown.enter.prevent="addSerialNumber"
                      />
                      <label class="form-label-sm">{{ t('components.batchModal.labelField') }}</label>
                      <input
                        v-model="entry.label"
                        type="text"
                        class="form-input notes-input"
                        :placeholder="t('components.batchModal.labelPlaceholder')"
                      />
                    </div>

                    <div v-if="!serialLocationSameForAll" class="serial-block serial-block--art">
                      <label class="form-label-sm">{{ t('components.batchModal.kind') }}</label>
                      <select
                        v-model="entry.location_mode"
                        class="form-select form-select--sm"
                        @change="entry.rack_id = ''; entry.slot_id = ''; entry.container_batch_id = ''"
                      >
                        <option value="slot">{{ t('components.batchModal.typeSlotRack') }}</option>
                        <option value="kiste">{{ t('components.batchModal.typeBox') }}</option>
                      </select>
                    </div>

                    <div v-if="!serialLocationSameForAll" class="serial-block serial-block--location">
                      <div class="serial-location-cell">
                        <template v-if="entry.location_mode === 'slot'">
                          <label class="form-label-sm">{{ t('components.batchModal.storageLocationShort') }}</label>
                          <select
                            v-model="entry.storage_address_id"
                            class="form-select form-select--sm"
                            @change="onSerialEntryStorageAddressChange(entry)"
                          >
                            <option v-for="addr in storageAddresses" :key="addr.id" :value="addr.id">
                              {{ addr.name || addr.street_line }}
                            </option>
                          </select>
                          <label class="form-label-sm">{{ t('components.batchModal.rackLabel') }}</label>
                          <select
                            v-model="entry.rack_id"
                            class="form-select form-select--sm"
                            @change="onSerialEntryRackChange(entry)"
                            @mouseenter="prefetchRackPreview(entry.rack_id)"
                            :title="getRackPreviewTitle(entry.rack_id)"
                          >
                            <option value="" disabled>{{ t('components.batchModal.selectRackOption') }}</option>
                            <option
                              v-for="rack in getRacksForSerialEntry(entry)"
                              :key="rack.id"
                              :value="String(rack.id)"
                              :title="getRackPreviewTitle(rack.id)"
                            >
                              {{ rack.name }}
                            </option>
                          </select>
                          <label class="form-label-sm">{{ t('components.batchModal.slotLabel') }}</label>
                          <select
                            v-model="entry.slot_id"
                            class="form-select form-select--sm"
                            :disabled="!entry.rack_id"
                            @mouseenter="prefetchSlotPreview(entry.rack_id, entry.slot_id)"
                            :title="getSlotPreviewTitle(entry.rack_id, entry.slot_id)"
                          >
                            <option value="" disabled>{{ t('components.batchModal.selectSlotOption') }}</option>
                            <option
                              v-for="slot in (entry.rack_id ? getSlots(entry.rack_id) : [])"
                              :key="slot.id"
                              :value="String(slot.id)"
                              :title="getSlotPreviewTitle(entry.rack_id, slot.id)"
                            >
                              {{ formatSlotOptionLabel(entry.rack_id, slot) }}
                            </option>
                          </select>
                        </template>
                        <template v-else>
                          <label class="form-label-sm">{{ t('components.batchModal.boxShort') }}</label>
                          <select
                            v-model="entry.container_batch_id"
                            class="form-select form-select--sm"
                            @mouseenter="prefetchContainerPreviews()"
                            :title="getContainerPreviewTitle(entry.container_batch_id)"
                          >
                            <option value="">{{ t('components.batchModal.selectBox') }}</option>
                            <option
                              v-for="cb in containerBatches"
                              :key="cb.id"
                              :value="cb.id"
                              :title="formatContainerBatchOptionFullLabel(cb)"
                            >
                              {{ formatContainerBatchOptionFullLabel(cb) }}
                            </option>
                          </select>
                        </template>
                      </div>
                    </div>

                    <div class="serial-block serial-block--notes">
                      <label class="form-label-sm">{{ t('components.batchModal.noteRow') }}</label>
                      <input
                        v-model="entry.notes"
                        type="text"
                        class="form-input notes-input"
                        :placeholder="t('components.batchModal.noteShortPlaceholder')"
                      />
                    </div>

                    <div class="serial-block serial-block--actions">
                      <button
                        type="button"
                        class="remove-serial-btn"
                        @click="openSerialScannerFor(entry.id)"
                        :title="t('components.batchModal.scanSerialTitle')"
                      >
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <rect x="3" y="5" width="18" height="14" rx="2"/>
                          <line x1="7" y1="9" x2="17" y2="9"/>
                          <line x1="7" y1="13" x2="12" y2="13"/>
                        </svg>
                      </button>
                      <button type="button" class="remove-serial-btn" @click="removeSerialNumber(entry.id)" :title="t('common.remove')">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <line x1="18" y1="6" x2="6" y2="18"/>
                          <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                      </button>
                    </div>
                  </div>
                </div>
                <div v-else class="empty-serials">
                  <p>{{ t('components.batchModal.emptySerials') }}</p>
                  <button type="button" class="add-first-btn" @click="addSerialNumber">{{ t('components.batchModal.addFirstSerial') }}</button>
                </div>
                <p v-if="!serialLocationSameForAll && hasInvalidSerialLocations" class="field-hint is-invalid">
                  {{ t('components.batchModal.invalidSerialRowLocations') }}
                </p>
                <p v-if="serialDuplicateHint" class="field-hint is-invalid">{{ serialDuplicateHint }}</p>
              </div>

              <div class="form-row mt-3">
                <div class="form-group">
                  <label>{{ t('components.batchModal.purchaseDate') }} <span class="required">*</span></label>
                  <input
                    v-model="form.acquired_on"
                    type="date"
                    class="batch-form-input"
                    :class="{ 'is-invalid': submitted && !form.acquired_on }"
                    required
                  />
                </div>
                <div class="form-group">
                  <label>{{ t('components.batchModal.unitPriceChf') }}</label>
                  <div class="batch-price-input">
                    <span class="batch-currency">{{ t('components.batchModal.currency') }}</span>
                    <input v-model="form.unit_price" type="text" class="batch-form-input" :placeholder="t('components.batchModal.pricePlaceholder')" />
                  </div>
                </div>
              </div>
          </div>

          <div v-else class="batch-wizard-stock">
          <!-- Wie Material-Wizard „Initialer Bestand“: Menge, Kaufdatum, Preis in einer Zeile -->
          <div class="form-row mb-2">
            <div v-if="showBatchStockUnitReadonly" class="form-group span-full">
              <label>{{ t('components.materialCreateWizard.labelStockUnit') }}</label>
              <div class="stock-unit-options stock-unit-options--readonly" role="group" aria-readonly="true">
                <span
                  v-for="opt in batchStockUnitOptions"
                  :key="opt.value"
                  class="qty-entry-mode-btn"
                  :class="{ active: readonlyStockUnit === opt.value }"
                >
                  {{ opt.label }}
                </span>
              </div>
              <p class="batch-field-hint">{{ batchStockUnitDetailHint }}</p>
              <p v-if="isEditMode" class="batch-field-hint">{{ t('components.batchModal.unitChangeInMaterialHint') }}</p>
            </div>
            <div v-else-if="showBatchStockUnitSelector" class="form-group span-full">
              <label>{{ t('components.materialCreateWizard.labelStockUnit') }}</label>
              <div class="stock-unit-options" role="tablist">
                <button
                  v-for="opt in batchStockUnitOptions"
                  :key="opt.value"
                  type="button"
                  class="qty-entry-mode-btn"
                  :class="{ active: batchStockUnit === opt.value }"
                  @click="setBatchStockUnit(opt.value)"
                >
                  {{ opt.label }}
                </button>
              </div>
              <p class="batch-field-hint">{{ batchStockUnitHint }}</p>
            </div>
            <div
              v-if="(isMeterStockUnit(packUnit) || batchStockUnit === 'm') && !isSerializedAddMode"
              class="form-group span-full"
            >
              <label>{{ t('components.batchModal.labelBatchLengthM') }}</label>
              <input
                v-model.number="batchLengthMeters"
                type="number"
                min="0.01"
                step="0.01"
                class="form-input"
                :placeholder="t('components.batchModal.phBatchLengthM')"
              />
              <p class="batch-field-hint">{{ t('components.batchModal.hintBatchLengthM') }}</p>
            </div>
            <div class="form-group">
              <label>{{ quantityLabel }} <span class="required" v-if="!isEditMode">*</span></label>
              <p v-if="batchMeterLengthHint" class="batch-field-hint">{{ batchMeterLengthHint }}</p>
              <div v-if="showQtyEntryModes" class="qty-entry-modes" role="tablist">
                <button
                  type="button"
                  class="qty-entry-mode-btn"
                  :class="{ active: qtyEntryMode === 'base' }"
                  @click="setQtyEntryMode('base')"
                >
                  {{ stockUnitLabel }}
                </button>
                <button
                  v-if="canUsePackEntry"
                  type="button"
                  class="qty-entry-mode-btn"
                  :class="{ active: qtyEntryMode === 'pack' }"
                  @click="setQtyEntryMode('pack')"
                >
                  {{ effectivePackUnitName }}
                </button>
                <button
                  v-if="canUseContentEntry"
                  type="button"
                  class="qty-entry-mode-btn"
                  :class="{ active: qtyEntryMode === 'content' }"
                  @click="setQtyEntryMode('content')"
                >
                  m
                </button>
              </div>
              <input
                v-model.number="displayQty"
                type="number"
                :min="qtyInputMin"
                :step="qtyInputStep"
                class="form-input"
                :class="{ 'is-invalid': submitted && form.qty < qtyInputMin }"
                :placeholder="qtyPlaceholder"
              />
              <p v-if="qtyEntryHint" class="batch-field-hint">{{ qtyEntryHint }}</p>
            </div>
            <div v-if="qtyChanged" class="form-group">
              <label for="batch-qty-reason">{{ t('components.batchModal.qtyReason') }} <span class="required">*</span></label>
              <input
                id="batch-qty-reason"
                v-model="qtyReason"
                type="text"
                class="form-input"
                :class="{ 'is-invalid': submitted && !qtyReason.trim() }"
                :placeholder="t('components.batchModal.qtyReasonPlaceholder')"
              />
            </div>
            <div class="form-group">
              <label>{{ t('components.batchModal.purchaseDate') }} <span class="required" v-if="!isEditMode">*</span></label>
              <input
                v-if="!isEditMode"
                v-model="form.acquired_on"
                type="date"
                class="form-input"
                :class="{ 'is-invalid': submitted && !form.acquired_on }"
                required
              />
              <div v-else class="batch-readonly-value">
                {{ formatDate(form.acquired_on) }}
                <span class="batch-readonly-hint">{{ t('components.batchModal.acquiredOnLockedHint') }}</span>
              </div>
            </div>
            <div v-if="isFood || form.expiry_date || showExpiryForEdit" class="form-group">
              <label>
                {{ t('materialsView.colExpiry') }}
                <span v-if="isFood" class="required">*</span>
              </label>
              <input
                v-model="form.expiry_date"
                type="date"
                class="form-input"
                :class="{ 'is-invalid': submitted && isFood && !form.expiry_date }"
              />
            </div>
            <div class="form-group">
              <label>
                {{ unitPriceLabel }}
                <span v-if="unitPriceOptional && !isEditMode" class="optional-label">({{ t('common.optional') }})</span>
              </label>
              <div class="price-input">
                <span class="currency">{{ t('components.batchModal.currency') }}</span>
                <input v-model="form.unit_price" type="text" class="form-input" :placeholder="t('components.batchModal.pricePlaceholder')" />
              </div>
              <p v-if="unitPriceOptional && !isEditMode" class="batch-field-hint">{{ unitPriceOptionalHint }}</p>
            </div>
          </div>

          <template v-if="!isEditMode && batchAddPurchasePriceVisible">
            <div class="slider-toggle-group pack-toggle-inline mt-2 mb-2">
              <label class="toggle-label">
                <span class="toggle-wrapper">
                  <input
                    type="checkbox"
                    class="toggle-input"
                    :checked="purchasePriceInputMode === 'total'"
                    @change="onBatchPurchasePriceModeToggle"
                  />
                  <span class="toggle-slider toggle-slider--blue"></span>
                </span>
                <span class="toggle-text">
                  <span class="toggle-title">{{ t('components.materialCreateWizard.toggleDistributeTotalTitle') }}</span>
                  <span class="toggle-desc">{{ t('components.materialCreateWizard.toggleDistributeTotalDesc') }}</span>
                </span>
              </label>
              <transition name="slide-down">
                <div v-if="purchasePriceInputMode === 'unit'" key="batch-pp-unit" class="form-row mt-2">
                  <div class="form-group">
                    <label>{{ t('components.materialCreateWizard.labelPurchaseShippingChf') }}</label>
                    <div class="price-input">
                      <span class="currency">{{ t('components.batchModal.currency') }}</span>
                      <input
                        v-model="purchaseShippingChf"
                        type="text"
                        inputmode="decimal"
                        class="form-input"
                        :placeholder="t('components.batchModal.pricePlaceholder')"
                      />
                    </div>
                  </div>
                </div>
                <div v-else key="batch-pp-total" class="slider-details pack-details mt-2">
                  <div class="form-row">
                    <div class="form-group">
                      <label>{{ t('components.materialCreateWizard.labelPurchaseTotalWaresChf') }}</label>
                      <div class="price-input">
                        <span class="currency">{{ t('components.batchModal.currency') }}</span>
                        <input
                          v-model="purchaseTotalWaresChf"
                          type="text"
                          inputmode="decimal"
                          class="form-input"
                          :placeholder="t('components.batchModal.pricePlaceholder')"
                        />
                      </div>
                    </div>
                    <div class="form-group">
                      <label>{{ t('components.materialCreateWizard.labelPurchaseShippingChf') }}</label>
                      <div class="price-input">
                        <span class="currency">{{ t('components.batchModal.currency') }}</span>
                        <input
                          v-model="purchaseShippingChf"
                          type="text"
                          inputmode="decimal"
                          class="form-input"
                          :placeholder="t('components.batchModal.pricePlaceholder')"
                        />
                      </div>
                    </div>
                  </div>
                  <p v-if="batchPurchasePriceContextQty > 0" class="batch-field-hint">
                    {{
                      t('components.materialCreateWizard.hintDerivedUnitPrice', {
                        price: batchEffectivePurchaseUnitPrice.toFixed(2),
                        qty: batchPurchasePriceContextQty,
                      })
                    }}
                  </p>
                </div>
              </transition>
            </div>

            <div v-if="departmentHasAccountingRole(departmentId)" class="form-row mt-2">
              <div class="form-group full-width">
                <PurchaseReceiptFileInput
                  v-model="purchaseReceiptFile"
                  :label="t('components.purchaseReceipt.label')"
                  :hint="t('components.purchaseReceipt.hint')"
                />
              </div>
            </div>
          </template>

          <!-- Seriennummer(n) bei serialisierten Materialien (nur Bearbeiten) -->
          <template v-if="isSerializedMaterial && isEditMode">
            <div class="batch-form-row">
              <div class="batch-form-group full-width">
                <label>{{ t('common.serialNumber') }}</label>
                <input 
                  v-model="form.serial_number" 
                  type="text" 
                  class="batch-form-input"
                  :placeholder="t('components.batchModal.serialNumberPlaceholder')"
                />
              </div>
            </div>
            <div class="batch-form-row">
              <div class="batch-form-group full-width">
                <label>{{ t('components.batchModal.labelOptional') }}</label>
                <input 
                  v-model="form.label" 
                  type="text" 
                  class="batch-form-input"
                  :placeholder="t('components.batchModal.labelPlaceholderEdit')"
                />
                <p class="batch-field-hint">{{ t('components.batchModal.labelFieldHint') }}</p>
              </div>
            </div>
                    </template>

          <!-- EAN / Fremdbarcode an der Charge -->
          <div class="batch-form-stack">
            <div class="batch-form-group full-width">
              <label>
                {{ t('components.materialDetail.labelCode') }}
                <span class="optional-label">({{ t('common.optional') }})</span>
              </label>
              <div
                class="batch-scan-shell"
                :class="{ 'batch-scan-shell--active': codeScannerTarget === 'barcode_tag' }"
              >
                <button
                  type="button"
                  class="batch-scan-btn"
                  :class="{ 'batch-scan-btn--active': codeScannerTarget === 'barcode_tag' }"
                  :title="
                    codeScannerTarget === 'barcode_tag'
                      ? t('components.batchModal.stopScan')
                      : t('components.batchModal.scanCodeTitle')
                  "
                  :aria-label="
                    codeScannerTarget === 'barcode_tag'
                      ? t('components.batchModal.stopScan')
                      : t('components.batchModal.scanCodeTitle')
                  "
                  @click="toggleCodeScanner('barcode_tag')"
                >
                  <v-icon icon="mdi-barcode-scan" size="20" />
                </button>
                <input
                  v-model="form.barcode_tag"
                  type="text"
                  class="batch-scan-shell__input"
                  :placeholder="t('components.materialDetail.codePlaceholder')"
                />
              </div>
            </div>
            <div class="batch-form-group full-width">
              <label>
                {{ t('components.materialDetail.labelEan') }}
                <span class="optional-label">({{ t('common.optional') }})</span>
              </label>
              <div
                class="batch-scan-shell"
                :class="{ 'batch-scan-shell--active': codeScannerTarget === 'ean' }"
              >
                <button
                  type="button"
                  class="batch-scan-btn"
                  :class="{ 'batch-scan-btn--active': codeScannerTarget === 'ean' }"
                  :title="
                    codeScannerTarget === 'ean'
                      ? t('components.batchModal.stopScan')
                      : t('components.batchModal.scanEanTitle')
                  "
                  :aria-label="
                    codeScannerTarget === 'ean'
                      ? t('components.batchModal.stopScan')
                      : t('components.batchModal.scanEanTitle')
                  "
                  @click="toggleCodeScanner('ean')"
                >
                  <v-icon icon="mdi-barcode-scan" size="20" />
                </button>
                <input
                  v-model="form.ean"
                  type="text"
                  class="batch-scan-shell__input"
                  :placeholder="t('components.batchModal.eanPlaceholder')"
                />
              </div>
            </div>
          </div>
          <BarcodeScannerPanel
            v-if="codeScannerTarget"
            :active="Boolean(codeScannerTarget)"
            mode="1d"
            :hint="
              codeScannerTarget === 'ean'
                ? t('components.batchModal.scanEanHint')
                : t('components.batchModal.scanCodeHint')
            "
            class="batch-code-scanner"
            @detected="onCodeDetected"
            @error="onSerialScannerError"
          />

          <!-- Auf mehrere Lagerplätze aufteilen (nur bei Bulk) -->
          <div v-if="!isSerializedMaterial" class="form-row mb-2">
            <label class="toggle-label">
              <span class="toggle-wrapper">
                <input v-model="form.split_allocations" type="checkbox" class="toggle-input" />
                <span class="toggle-slider toggle-slider--blue"></span>
              </span>
              <span class="toggle-text">
                <span class="toggle-title">{{ t('components.batchModal.splitTitle') }}</span>
                <span class="toggle-desc">{{ t('components.batchModal.splitDesc') }}</span>
              </span>
            </label>
          </div>

          <!-- Allokations-Tabelle -->
          <div v-if="!isSerializedMaterial && form.split_allocations" class="batch-form-row">
            <div class="batch-form-group full-width">
              <div class="allocations-header">
                <div>
                  <label>{{ t('components.batchModal.allocationsLabel', { qty: form.qty, unit: stockUnitLabel }) }}</label>
                  <p class="batch-field-hint">{{ t('components.materialCreateWizard.allocationsModeHint') }}</p>
                </div>
                <button type="button" class="add-serial-btn" @click="addAllocationRow">
                  <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                    <line x1="12" y1="5" x2="12" y2="19"/>
                    <line x1="5" y1="12" x2="19" y2="12"/>
                  </svg>
                  {{ t('components.batchModal.addRow') }}
                </button>
              </div>
              <div class="allocations-table-wrap">
                <table class="allocations-table">
                  <thead>
                    <tr>
                      <th>{{ t('components.batchModal.allocThQty') }}</th>
                      <th>{{ t('components.batchModal.allocThKind') }}</th>
                      <th>{{ t('components.batchModal.allocThLocation') }}</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="row in allocationRows"
                      :key="row.id"
                      :class="{ 'allocation-row--duplicate-crate': allocationRowHasDuplicateKiste(row, allocationRows) }"
                    >
                      <td>
                        <input
                          v-model.number="row.qty"
                          type="number"
                          min="1"
                          class="batch-form-input form-input--sm"
                          :placeholder="t('components.batchModal.allocPlaceholder0')"
                        />
                      </td>
                      <td class="alloc-mode-cell">
                        <div class="lagerung-switch lagerung-switch--compact" role="tablist">
                          <button
                            type="button"
                            class="lagerung-btn"
                            :class="{ active: row.mode === 'slot' }"
                            @click="setAllocationRowMode(row, 'slot')"
                          >
                            {{ t('components.batchModal.storageModeSlot') }}
                          </button>
                          <button
                            type="button"
                            class="lagerung-btn"
                            :class="{ active: row.mode === 'kiste' }"
                            @click="setAllocationRowMode(row, 'kiste')"
                          >
                            {{ t('components.batchModal.storageModeBox') }}
                          </button>
                        </div>
                      </td>
                      <td>
                        <template v-if="row.mode === 'slot'">
                          <StorageLocationPicker
                            variant="compact"
                            :show-storage-address="true"
                            :storage-address-id="row.storage_address_id"
                            :storage-address-options="storageAddressOptions"
                            :rack-id="row.rack_id"
                            :slot-id="row.slot_id"
                            :racks="getAllocationRacks(row)"
                            :slot-list="row.rack_id ? getSlots(row.rack_id) : []"
                            :rack-label-formatter="formatRackOptionLabel"
                            :rack-option-title-formatter="(r) => rackPreviewTitles[r.id] || ''"
                            :slot-label-formatter="(slot) => formatSlotOptionLabel(row.rack_id, slot)"
                            :slot-option-title-formatter="(s) => slotPreviewTitles[`${String(row.rack_id || '')}:${String(s.id)}`] || ''"
                            :storage-address-label="t('components.batchModal.storageAddressLabel')"
                            :rack-label="t('components.batchModal.rackLabel')"
                            :slot-label="t('components.batchModal.slotLabel')"
                            :storage-address-placeholder="t('components.batchModal.storagePhDash')"
                            :rack-placeholder="t('components.batchModal.rackPhDash')"
                            :slot-placeholder="t('components.batchModal.slotPhOptional')"
                            @rackListMouseenter="prefetchVisibleRackPreviews(getAllocationRacks(row))"
                            @slotListMouseenter="prefetchSlotPreviewsForRack(String(row.rack_id || ''))"
                            @update:storageAddressId="row.storage_address_id = $event"
                            @storageAddressChange="onAllocationStorageAddressChange(row)"
                            @update:rackId="onAllocationRackIdUpdate(row, $event)"
                            @update:slotId="row.slot_id = $event"
                          />
                        </template>
                        <select
                          v-else
                          v-model="row.container_batch_id"
                          class="batch-form-input form-select--sm"
                        >
                          <option value="">{{ t('components.batchModal.selectBox') }}</option>
                          <option
                            v-for="cb in containerBatches"
                            :key="cb.id"
                            :value="cb.id"
                            :disabled="isContainerBatchUsedInOtherRow(allocationRows, cb.id, row.id)"
                            :title="
                              isContainerBatchUsedInOtherRow(allocationRows, cb.id, row.id)
                                ? t('components.batchModal.allocCrateAlreadyUsedInRow')
                                : formatContainerBatchOptionFullLabel(cb)
                            "
                          >
                            {{ formatContainerBatchOptionFullLabel(cb) }}
                          </option>
                        </select>
                      </td>
                      <td>
                        <button type="button" class="remove-row-btn" @click="removeAllocationRow(row.id)" :title="t('common.remove')">×</button>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <p
                v-if="hasDuplicateKisteContainers(allocationRows)"
                class="batch-field-hint allocation-duplicate-crate-hint"
                role="status"
              >
                {{ t('components.batchModal.allocDuplicateCrateHint') }}
              </p>
              <p v-if="allocationRows.length > 0 && !allocationSumValid" class="batch-field-hint is-invalid">
                {{ t('components.batchModal.allocationSumInvalid', { qty: form.qty, current: allocationSum, unit: stockUnitLabel }) }}
              </p>
            </div>
          </div>

          <!-- Einzelner Lagerplatz (Bulk ohne Split-Allokationen, oder Charge bearbeiten serialisiert) -->
          <div
            v-if="!isSerializedAddMode && ((!isSerializedMaterial && !form.split_allocations) || (isSerializedMaterial && isEditMode))"
            class="batch-form-row"
          >
            <div
              v-if="isEditMode && comboStorageContext?.parentMaterialId"
              class="batch-combo-storage-context"
            >
              <p class="batch-combo-storage-context-title">
                {{ t('components.batchModal.comboStorageContextTitle') }}
              </p>
              <p class="batch-combo-storage-context-line">
                <template v-if="comboStorageContext.containerDisplayName">
                  {{ t('components.batchModal.comboStorageInContainer', { container: comboStorageContext.containerDisplayName }) }}
                </template>
                <template v-else>{{ t('components.batchModal.comboStoragePartOf') }}</template>
                <RouterLink :to="comboDetailRoute" class="batch-combo-storage-link">
                  {{ comboStorageContext.parentName }}
                </RouterLink>
              </p>
              <p v-if="comboStorageContext.locationLabel" class="batch-field-hint">
                {{ t('components.batchModal.comboStorageLocationDefault', { place: comboStorageContext.locationLabel }) }}
              </p>
            </div>
            <div class="batch-form-group full-width">
              <div class="stock-location-mode mb-2">
                <div class="lagerung-switch" role="tablist">
                  <button
                    type="button"
                    class="lagerung-btn"
                    :class="{ active: stockLocationMode !== 'loose' }"
                    @click="setStockLocationMode('slot')"
                  >
                    {{ t('components.batchModal.storageModeSlot') }}
                  </button>
                  <button
                    type="button"
                    class="lagerung-btn"
                    :class="{ active: stockLocationMode === 'loose' }"
                    @click="setStockLocationMode('loose')"
                  >
                    {{ t('components.materialCreateWizard.tabLooseStorage') }}
                  </button>
                </div>
              </div>
              <p v-if="stockLocationMode === 'loose'" class="batch-field-hint">
                {{ t('components.materialCreateWizard.looseStorageHint') }}
              </p>
              <StorageLocationPicker
                v-else
                :show-storage-address="true"
                :storage-address-id="form.storage_address_id"
                :storage-address-options="storageAddressOptions"
                :rack-id="form.rack_id"
                :slot-id="form.slot_id"
                :racks="filteredRacks"
                :slot-list="mainSlots"
                :rack-label-formatter="formatRackOptionLabel"
                :rack-option-title-formatter="(r) => rackPreviewTitles[r.id] || ''"
                :slot-label-formatter="(slot) => formatSlotOptionLabel(form.rack_id, slot)"
                :slot-option-title-formatter="(s) => slotPreviewTitles[`${String(form.rack_id || '')}:${String(s.id)}`] || ''"
                :storage-address-label="t('components.batchModal.storageAddressLabel')"
                :rack-label="t('components.batchModal.rackLabel')"
                :slot-label="t('components.batchModal.slotLabel')"
                :storage-address-placeholder="t('components.batchModal.storageAddressPlaceholder')"
                :rack-placeholder="t('components.batchModal.rackPlaceholder')"
                :slot-placeholder="t('components.batchModal.slotPlaceholder')"
                @rackListMouseenter="prefetchVisibleRackPreviews(filteredRacks)"
                @slotListMouseenter="prefetchSlotPreviewsForRack(String(form.rack_id || ''))"
                @update:storageAddressId="form.storage_address_id = $event"
                @storageAddressChange="onStorageAddressChange"
                @update:rackId="onMainRackIdUpdate"
                @update:slotId="form.slot_id = $event"
                @slotChange="onSlotChange"
              />
            </div>
          </div>

          </div>

          <BatchOwnershipFields
            v-model="ownership"
            :department-id="departmentId"
            :owner-name="batch?.owner_name"
            :ownership-locked="isEditMode && !can(DepartmentPermission.MATERIAL_OWNERSHIP_CHANGE, departmentId)"
          />

          <!-- Lieferant (Autocomplete) -->
          <div class="batch-form-row">
            <div class="batch-form-group full-width">
              <label>{{ t('components.batchModal.boughtFrom') }}</label>
              <div class="batch-autocomplete-wrapper">
                <input 
                  v-model="supplierSearch" 
                  type="text" 
                  class="batch-form-input"
                  :placeholder="t('components.batchModal.searchSupplier')"
                  @input="filterSuppliers"
                  @focus="showSupplierDropdown = true"
                  @blur="hideSupplierDropdownDelayed"
                />
                <button type="button" class="batch-add-inline-btn" @click="openAddSupplierModal" :title="t('components.batchModal.addNewSupplier')">+</button>
                <div v-if="showSupplierDropdown && supplierSearch.length >= 1" class="batch-autocomplete-dropdown">
                  <div 
                    v-for="addr in filteredSuppliers" 
                    :key="addr.id"
                    class="batch-autocomplete-item"
                    @mousedown="selectSupplier(addr)"
                  >
                    <span class="batch-ac-name">{{ addr.name || addr.company }}</span>
                    <span v-if="addr.city" class="batch-ac-city">{{ addr.city }}</span>
                  </div>
                  <!-- Keine Ergebnisse → Neu erstellen -->
                  <div 
                    v-if="filteredSuppliers.length === 0" 
                    class="batch-autocomplete-item batch-ac-create"
                    @mousedown="openAddSupplierModal"
                  >
                    <span class="batch-ac-name">{{ t('components.batchModal.createSupplier', { term: supplierSearch }) }}</span>
                  </div>
                </div>
              </div>
              <p v-if="selectedSupplier" class="batch-selected-supplier">
                ✓ {{ selectedSupplier.name || selectedSupplier.company }}
                <button type="button" class="batch-clear-btn" @click="clearSupplier">×</button>
              </p>
            </div>
          </div>

          <!-- Notizen -->
          <div class="batch-form-row">
            <div class="batch-form-group full-width">
              <label>{{ t('components.batchModal.notes') }}</label>
              <textarea 
                v-model="form.notes" 
                class="batch-form-textarea"
                rows="2"
                :placeholder="t('components.batchModal.notesPlaceholder')"
              ></textarea>
            </div>
          </div>

          <!-- Verlauf der Charge -->
          <details v-if="isEditMode && props.batch?.id" class="batch-history" @toggle="batchHistoryOpen = ($event.target as HTMLDetailsElement).open">
            <summary>{{ t('components.batchModal.historyTitle') }}</summary>
            <div class="history-card">
              <LogHistoryPanel v-if="batchHistoryOpen" :subject="`batch:${props.batch.id}`" />
            </div>
          </details>

          <!-- Fehlermeldung -->
          <div v-if="errorMsg" class="batch-error">
            {{ errorMsg }}
          </div>
    </div>

    <template #actions>
      <div class="batch-footer-actions-wrap">
        <div v-if="missingFields.length > 0" class="batch-missing">
          <span class="batch-missing-icon">⚠️</span>
          <span>{{ missingFields[0] }}</span>
        </div>
        <div class="batch-footer-actions">
          <EButton variant="secondary" size="small" @click="closeDialog">{{ t('common.cancel') }}</EButton>
          <EButton
            variant="primary"
            size="small"
            :disabled="!canSubmit || isSaving"
            :loading="isSaving"
            @click="handleSubmit"
          >
            {{
              isSaving
                ? t('common.saving')
                : (isEditMode ? t('common.save') : t('common.add'))
            }}
          </EButton>
        </div>
      </div>
    </template>
  </EDialog>

  <!-- Adress-Modal für neuen Lieferanten -->
  <AddressModal
    v-if="showAddressModal"
    :department-id="departmentId"
    default-type="supplier"
    :default-name="supplierSearch"
    @close="showAddressModal = false"
    @saved="handleAddressSaved"
  />
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import { useConfirm } from '@/composables/useConfirm'
import {
  departmentHasAccountingRole,
  enqueuePendingCostBookingAfterPurchase,
} from '@/composables/useCostBookingFollowUp'
import BatchOwnershipFields from '@/components/material/BatchOwnershipFields.vue'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { batchOwnerMissing, batchOwnershipForm, batchOwnershipPayload, changedBatchOwnership } from '@/utils/batchOwnership'
import PurchaseReceiptFileInput from '@/components/material/PurchaseReceiptFileInput.vue'
import {
  addBatch,
  updateBatch,
  updateMaterial,
  type MaterialBatch,
  type AddBatchRequest,
  type UpdateBatchRequest,
  type AddBatchMultiResponse,
} from '@/api/materials'
import { getAddresses, type Address } from '@/api/addresses'
import {
  getContainerBatches,
  getRackContents,
  getStorageOverview,
  type StorageRack,
  type StorageSlot,
  type StorageOverviewResponse,
} from '@/api/storageLocations'
import { formatContainerBatchOptionFullLabel } from '@/utils/containerBatchLabel'
import {
  allocationRowHasDuplicateKiste,
  hasDuplicateKisteContainers,
  isContainerBatchUsedInOtherRow,
} from '@/utils/allocationStorageHints'
import { usePhysicalComboWarningStore } from '@/stores/physicalComboWarning'
import {
  formatFachSelectPreviewLine,
  formatRackSlotsDirectPreview,
  summarizeMaterialsForPreview,
} from '@/utils/storageSlotContentPreview'
import { localizedBarcodeScannerError } from '@/utils/barcodeScannerErrors'
import AddressModal from '@/components/AddressModal.vue'
import StorageLocationPicker from '@/components/storage/StorageLocationPicker.vue'
import { EButton, EDialog } from '@/components/form/base'
import LogHistoryPanel from '@/components/log/LogHistoryPanel.vue'
import BarcodeScannerPanel from '@/components/common/BarcodeScannerPanel.vue'
import { useStorageStructure } from '@/composables/useStorageStructure'
import { useHeaderNotificationsStore } from '@/stores/headerNotifications'
import '@/styles/material-wizard.css'
import type { ContainerBatch } from '@/api/storageLocations'
import {
  displayMeterStockUnitPrice,
  getStockUnitKind,
  getStockUnitLabel,
  hasContentPerPiece,
  hasMeterPackaging,
  isMeterStockUnit,
  isPackagingUnit,
  parseMaterialChfInput,
  resolveStoredMeterStockUnitPrice,
  sizeLengthCmToMeters,
} from '@/utils/materialStockUnit'
import type { BatchComboStorageContext } from '@/utils/batchComboStorageContext'

interface Props {
  materialId: string
  departmentId: string
  batch?: MaterialBatch | null // null = Add-Modus, batch = Edit-Modus
  initialContainerBatchId?: string
  /** Explizit aus Material.tracking_type setzen – zuverlässiger als nur boolean */
  trackingType?: string | null
  isSerialized?: boolean
  materialName?: string
  existingBatches?: MaterialBatch[]
  packUnit?: string | null
  packSize?: number | null
  /** VE-Bezeichnung bei Meterware (pack_unit=m) */
  packagingUnit?: string | null
  sizeLengthCm?: string | number | null
  referencePurchaseUnitChf?: string | number | null
  /** Reparaturteile / Abschreibung: Preis nicht erzwingen */
  unitPriceOptional?: boolean
  /** Esswaren: Ablaufdatum Pflicht */
  isFood?: boolean
  /** Physische Kombi: Sack/Kiste + Gestell der Kombination als Standard-Lagerort */
  comboStorageContext?: BatchComboStorageContext | null
}

const props = withDefaults(defineProps<Props>(), {
  batch: null,
  initialContainerBatchId: '',
  comboStorageContext: null,
  trackingType: undefined,
  isSerialized: false,
  materialName: '',
  existingBatches: () => [],
  packUnit: null,
  packSize: null,
  packagingUnit: null,
  sizeLengthCm: null,
  referencePurchaseUnitChf: null,
  unitPriceOptional: false,
  isFood: false,
})

const emit = defineEmits<{
  close: []
  saved: [result: MaterialBatch | AddBatchMultiResponse]
}>()

const { t } = useI18n()
const toast = useToast()
const { confirm: confirmDialog } = useConfirm()
const headerNotificationsStore = useHeaderNotificationsStore()
const physicalComboWarningStore = usePhysicalComboWarningStore()
const isEditMode = computed(() => !!props.batch)
const batchHistoryOpen = ref(false)

const comboDetailRoute = computed(() => {
  const id = props.comboStorageContext?.parentMaterialId
  if (!id) return { path: '/' }
  return { path: `/${props.departmentId}/dep/materials/${id}` }
})

const dialogOpen = ref(true)
const dialogMaxWidth = computed(() => (isEditMode.value ? 520 : 920))

watch(dialogOpen, (open) => {
  if (!open) emit('close')
})

function closeDialog() {
  serialScannerActive.value = false
  codeScannerTarget.value = null
  dialogOpen.value = false
}

/** Material ist serialisiert (tracking_type oder Fallback über Chargen mit Seriennummer) */
const isSerializedMaterial = computed(() => {
  const raw = props.trackingType
  if (raw !== undefined && raw !== null && String(raw).trim() !== '') {
    return String(raw).toLowerCase().trim() === 'serialized'
  }
  if (props.isSerialized === true) return true
  if (props.isSerialized === false) return false
  // Fallback: API liefert tracking_type manchmal nicht – aktive Chargen haben Seriennummern
  const active = (props.existingBatches || []).filter((b) => (b.status || 'active') === 'active')
  if (active.length > 0 && active.every((b) => (b.serial_number || '').trim() !== '')) {
    return true
  }
  return false
})

/** Serialisiert + Charge hinzufügen: gleiches UI wie Material-Erstellwizard */
const isSerializedAddMode = computed(() => isSerializedMaterial.value && !isEditMode.value)
const isSaving = ref(false)
const submitted = ref(false)
const errorMsg = ref('')

// Lieferant Autocomplete
const allSuppliers = ref<Address[]>([])
const filteredSuppliers = ref<Address[]>([])
const supplierSearch = ref('')
const showSupplierDropdown = ref(false)
const selectedSupplier = ref<Address | null>(null)
const storageAddresses = ref<Address[]>([])
const {
  racks,
  loadRacks,
  loadSlotsEnsuringDefault: fetchSlotsEnsuringDefault,
  getSlots,
} = useStorageStructure(() => props.departmentId)
const mainSlots = computed<StorageSlot[]>(() => getSlots(form.rack_id))
const rackPreviewTitles = ref<Record<string, string>>({})
const slotPreviewTitles = ref<Record<string, string>>({})
const storageOverviewCache = ref<StorageOverviewResponse | null>(null)

const form = reactive({
  acquired_on: '',
  expiry_date: '',
  qty: 1,
  unit_price: '',
  serial_number: '',
  label: '',
  ean: '',
  barcode_tag: '',
  storage_address_id: '',
  rack_id: '',
  slot_id: '',
  container_batch_id: '',
  supplier_id: '',
  notes: '',
  split_allocations: false
})

const { can } = useDepartmentPermissions()
const ownership = ref(batchOwnershipForm(props.batch))
/** Nur bei einem Kauf fällt ein Einkaufspreis an; sonst ist der Wert freiwillig. */
const isPurchase = computed(() => ownership.value.origin === 'purchase')
/** Unveränderte Angaben blockieren das Speichern nicht (z. B. wenn die Adresse des Eigentümers gelöscht wurde). */
const ownerMissing = computed(
  () =>
    batchOwnerMissing(ownership.value) &&
    !(props.batch && Object.keys(changedBatchOwnership(ownership.value, props.batch)).length === 0),
)

const purchasePriceInputMode = ref<'unit' | 'total'>('unit')
const purchaseTotalWaresChf = ref('')
const purchaseShippingChf = ref('')
const purchaseReceiptFile = ref<File | null>(null)

function parseBatchChfInput(s: string): number {
  const n = parseFloat(String(s ?? '').replace(/\s/g, '').replace(',', '.'))
  return Number.isFinite(n) ? n : 0
}

const qtyEntryMode = ref<'base' | 'pack' | 'content'>('base')
const batchStockUnit = ref<'Stk' | 'm'>('Stk')
/** Länge dieser Charge in m (Meterware) — kann vom Stamm abweichen */
const batchLengthMeters = ref<number | null>(null)

const batchStockUnitOptions = computed(() => [
  { value: 'Stk' as const, label: t('workshop.repairPartsList.unitStkShort') },
  { value: 'm' as const, label: 'm' },
])

const meterPieceLengthM = computed(() => {
  if (batchLengthMeters.value != null && batchLengthMeters.value > 0) return batchLengthMeters.value
  return sizeLengthCmToMeters(props.sizeLengthCm)
})

const batchMeterLengthHint = computed(() => {
  const per = meterPieceLengthM.value
  if (!isMeterStockUnit(effectivePackUnit.value) || per == null) return ''
  return t('components.batchModal.meterQtyByCountHint', { per })
})

function initBatchLengthFromProps() {
  const fromBatch = props.batch?.size_length
  const fromMaterial = props.sizeLengthCm
  const m = sizeLengthCmToMeters(fromBatch ?? fromMaterial)
  batchLengthMeters.value = m
}

function initBatchStockUnitFromProps() {
  const pu = (props.packUnit || '').trim()
  batchStockUnit.value = pu === 'm' ? 'm' : 'Stk'
}

function setBatchStockUnit(unit: 'Stk' | 'm') {
  batchStockUnit.value = unit
  qtyEntryMode.value = 'base'
}

function setQtyEntryMode(mode: 'base' | 'pack' | 'content') {
  qtyEntryMode.value = mode
}

const effectivePackUnit = computed((): string | null => {
  if (isEditMode.value) {
    if (isMeterStockUnit(props.packUnit) && (props.batch?.pack_unit || props.packagingUnit)) {
      return props.batch?.pack_unit || props.packagingUnit || 'm'
    }
    return props.packUnit ?? null
  }
  if (batchStockUnit.value === 'm' || isMeterStockUnit(props.packUnit)) {
    if (hasMeterPackaging(props.packUnit || 'm', props.packagingUnit, props.packSize)) {
      return props.packagingUnit ?? 'm'
    }
    return 'm'
  }
  if (isPackagingUnit(props.packUnit)) return props.packUnit ?? 'Stk'
  return 'Stk'
})

const effectivePackSize = computed((): number | null => {
  if (isEditMode.value) {
    const batchSize = props.batch?.pack_size
    if (batchSize && batchSize >= 2) return batchSize
    return props.packSize && props.packSize >= 2 ? props.packSize : null
  }
  if (isMeterStockUnit(props.packUnit) || batchStockUnit.value === 'm') {
    if (hasMeterPackaging(props.packUnit || 'm', props.packagingUnit, props.packSize)) {
      return props.packSize && props.packSize >= 2 ? props.packSize : null
    }
    return null
  }
  if (isPackagingUnit(props.packUnit) && props.packSize && props.packSize >= 2) {
    return props.packSize
  }
  return null
})

const canUsePackEntry = computed(
  () => isPackagingUnit(effectivePackUnit.value) && !!effectivePackSize.value,
)

const useMeterQtyByCount = computed(
  () =>
    isMeterStockUnit(props.packUnit || (batchStockUnit.value === 'm' ? 'm' : null)) &&
    meterPieceLengthM.value != null &&
    !canUsePackEntry.value,
)

const effectivePackUnitName = computed(() => effectivePackUnit.value || '')

const materialHasFixedStockUnit = computed(() => {
  const pu = (props.packUnit || '').trim()
  return pu === 'm' || pu === 'm²'
})

const showBatchStockUnitSelector = computed(
  () => !isEditMode.value && !isSerializedAddMode.value && !materialHasFixedStockUnit.value,
)

const showBatchStockUnitReadonly = computed(
  () => (isEditMode.value || materialHasFixedStockUnit.value) && !isSerializedAddMode.value,
)

const readonlyStockUnit = computed((): 'Stk' | 'm' => {
  const pu = (props.packUnit || '').trim()
  if (pu === 'm') return 'm'
  if (!isEditMode.value) return batchStockUnit.value
  return 'Stk'
})

const batchStockUnitDetailHint = computed(() => {
  const pu = props.packUnit
  const ps = props.packSize
  if (isMeterStockUnit(pu)) {
    const per = meterPieceLengthM.value
    if (per != null) {
      return t('components.batchModal.unitHintMeterWithLength', { per })
    }
    return t('components.materialDetail.stockUnitLengthRequired')
  }
  if (isPackagingUnit(pu) && ps && ps >= 2) {
    return t('components.batchModal.unitHintPackaging', { pack: pu, size: ps })
  }
  return t('components.materialCreateWizard.stockUnitHintStk')
})

const batchStockUnitHint = computed(() => {
  if (!showBatchStockUnitSelector.value) return ''
  if (batchStockUnit.value === 'm') return t('components.materialDetail.stockUnitHintMeterWithLength')
  return t('components.materialCreateWizard.stockUnitHintStk')
})

const stockUnitLabel = computed(() =>
  isMeterStockUnit(props.packUnit) || batchStockUnit.value === 'm'
    ? 'm'
    : getStockUnitLabel(effectivePackUnit.value),
)

const canUseContentEntry = computed(() =>
  hasContentPerPiece(effectivePackUnit.value, effectivePackSize.value),
)
const showQtyEntryModes = computed(
  () => canUsePackEntry.value || canUseContentEntry.value,
)

const quantityLabel = computed(() => {
  if (useMeterQtyByCount.value) return t('components.batchModal.quantityCountLabel')
  return t('components.batchModal.quantityWithUnit', { unit: stockUnitLabel.value })
})

const unitPriceLabel = computed(() => {
  if (ownership.value.origin === 'loan') return t('components.batchOwnership.valueLoan')
  if (ownership.value.origin === 'donation') return t('components.batchOwnership.valueGift')
  const per = meterPieceLengthM.value
  if (useMeterQtyByCount.value && per != null) {
    return t('components.batchModal.unitPricePerPiece', { per })
  }
  return t('components.batchModal.unitPricePerUnit', { unit: stockUnitLabel.value })
})

const unitPriceOptionalHint = computed(() => {
  const per = meterPieceLengthM.value
  if (useMeterQtyByCount.value && per != null) {
    return t('components.batchModal.unitPricePerPieceHint', { per })
  }
  return t('components.batchModal.unitPriceOptionalHint', { unit: stockUnitLabel.value })
})

function resolveBatchUnitPriceForPayload(): string | null {
  return resolveStoredMeterStockUnitPrice(
    form.unit_price,
    useMeterQtyByCount.value,
    meterPieceLengthM.value,
  )
}

/** Beim Bearbeiten ist 0 erlaubt: Charge aufgebraucht bzw. nichts mehr gezählt. */
const qtyInputMin = computed(() => (isEditMode.value ? 0 : 1))
const qtyReason = ref('')
const qtyChanged = computed(() => !!props.batch && form.qty !== props.batch.qty)
const qtyInputStep = computed(() =>
  qtyEntryMode.value === 'content' || getStockUnitKind(effectivePackUnit.value) !== 'piece' ? 1 : 1,
)

const qtyPlaceholder = computed(() => {
  if (useMeterQtyByCount.value) {
    return t('components.batchModal.qtyPlaceholderCount')
  }
  if (qtyEntryMode.value === 'pack' && effectivePackUnitName.value) {
    return t('components.batchModal.qtyPlaceholderPack', { unit: effectivePackUnitName.value })
  }
  if (qtyEntryMode.value === 'content' || isMeterStockUnit(effectivePackUnit.value)) {
    return t('components.batchModal.qtyPlaceholderMeters')
  }
  return t('components.batchModal.qtyPlaceholderMin')
})

const displayQty = computed({
  get(): number {
    const per = meterPieceLengthM.value
    if (useMeterQtyByCount.value && per) {
      return form.qty > 0 ? Math.max(1, Math.round(form.qty / per)) : qtyInputMin.value
    }
    const size = effectivePackSize.value || 0
    if (qtyEntryMode.value === 'pack' && canUsePackEntry.value && size > 0) {
      return form.qty > 0 ? Math.max(1, Math.round(form.qty / size)) : qtyInputMin.value
    }
    if (qtyEntryMode.value === 'content' && canUseContentEntry.value && size > 0) {
      return form.qty * size
    }
    return form.qty
  },
  set(raw: number) {
    const n = Number(raw)
    if (isEditMode.value && n === 0) {
      form.qty = 0
      return
    }
    const per = meterPieceLengthM.value
    if (useMeterQtyByCount.value && per) {
      if (!Number.isFinite(n) || n < 1) {
        form.qty = Math.max(1, Math.round(per))
        return
      }
      form.qty = Math.max(1, Math.round(n * per))
      return
    }
    const size = effectivePackSize.value || 0
    if (!Number.isFinite(n) || n < 1) {
      form.qty = 1
      return
    }
    if (qtyEntryMode.value === 'pack' && canUsePackEntry.value && size > 0) {
      form.qty = Math.max(1, Math.round(n * size))
      return
    }
    if (qtyEntryMode.value === 'content' && canUseContentEntry.value && size > 0) {
      form.qty = Math.max(1, Math.round(n / size))
      return
    }
    form.qty = Math.max(1, Math.round(n))
  },
})

const qtyEntryHint = computed(() => {
  const per = meterPieceLengthM.value
  if (useMeterQtyByCount.value && per) {
    return t('components.batchModal.meterQtyTotalHint', {
      count: displayQty.value,
      per,
      total: form.qty,
    })
  }
  const size = effectivePackSize.value || 0
  const packName = effectivePackUnitName.value
  if (qtyEntryMode.value === 'pack' && canUsePackEntry.value && packName) {
    return t('components.batchModal.qtyHintPack', {
      count: displayQty.value,
      unit: packName,
      total: form.qty,
      stockUnit: stockUnitLabel.value,
    })
  }
  if (qtyEntryMode.value === 'content' && canUseContentEntry.value && size > 0) {
    return t('components.batchModal.qtyHintContent', {
      meters: displayQty.value,
      per: size,
      pieces: form.qty,
    })
  }
  if (canUseContentEntry.value && qtyEntryMode.value === 'base') {
    return t('components.batchModal.qtyHintPerPiece', { per: size, unit: 'm' })
  }
  if (canUsePackEntry.value && qtyEntryMode.value === 'base' && packName) {
    return t('components.batchModal.qtyHintPackSize', { per: size, unit: packName })
  }
  return ''
})

function resolveBatchPackFieldsForSave(): { pack_unit: string | null; pack_size: number | null } {
  if (isEditMode.value) {
    return { pack_unit: props.packUnit || null, pack_size: props.packSize ?? null }
  }
  if (batchStockUnit.value === 'm') {
    return { pack_unit: 'm', pack_size: null }
  }
  if (isPackagingUnit(props.packUnit || '') && props.packSize && props.packSize >= 2) {
    return { pack_unit: props.packUnit || null, pack_size: props.packSize }
  }
  return { pack_unit: 'Stk', pack_size: null }
}

function batchPackFieldsChanged(): boolean {
  const next = resolveBatchPackFieldsForSave()
  const curUnit = (props.packUnit || '').trim() || null
  const curSize = props.packSize && props.packSize >= 2 ? props.packSize : null
  return next.pack_unit !== curUnit || next.pack_size !== curSize
}

/** Nur „Charge hinzufügen“ serialisiert: gleiche Logik wie Wizard */
const stockLocationMode = ref<'slot' | 'kiste' | 'loose'>('slot')
const showExpiryForEdit = computed(
  () => isEditMode.value && !!(props.isFood || props.batch?.expiry_date),
)
const serialLocationSameForAll = ref(true)
const serialAutoGenerateEnabled = ref(false)
const autoGenPrefix = ref('')
const autoGenStart = ref(1)
const autoGenPad = ref(3)
const autoGenCount = ref(5)
const serialScannerActive = ref(false)
const serialScannerTargetId = ref<number | null>(null)
type CodeScannerTarget = 'barcode_tag' | 'ean'
const codeScannerTarget = ref<CodeScannerTarget | null>(null)

interface SerialNumberEntry {
  id: number
  serial_number: string
  label: string
  notes: string
  location_mode: 'slot' | 'kiste'
  storage_address_id: string
  rack_id: string
  slot_id: string
  container_batch_id: string
}
const serialRows = ref<SerialNumberEntry[]>([])
let serialIdCounter = 0

const batchAddPurchasePriceVisible = computed(() => {
  if (isEditMode.value || !isPurchase.value) return false
  if (isSerializedAddMode.value) {
    return serialRows.value.some((e) => (e.serial_number || '').trim())
  }
  return (form.qty || 0) > 0
})

const batchPurchasePriceContextQty = computed(() => {
  if (useMeterQtyByCount.value) {
    return Math.max(0, displayQty.value)
  }
  if (isSerializedAddMode.value) {
    return serialRows.value.filter((e) => (e.serial_number || '').trim()).length
  }
  return Math.max(0, Math.floor(Number(form.qty) || 0))
})

const batchEffectivePurchaseUnitPrice = computed(() => {
  const qty = batchPurchasePriceContextQty.value
  if (qty <= 0) return 0
  const shipping = parseBatchChfInput(purchaseShippingChf.value)
  if (purchasePriceInputMode.value === 'unit') {
    const up = parseMaterialChfInput(form.unit_price)
    if (up <= 0 && shipping <= 0) return 0
    return Math.round((up + shipping / qty) * 100) / 100
  }
  const sum = parseBatchChfInput(purchaseTotalWaresChf.value) + shipping
  if (sum <= 0) return 0
  return Math.round((sum / qty) * 100) / 100
})

function onBatchPurchasePriceModeToggle(event: Event) {
  const el = event.target as HTMLInputElement | null
  purchasePriceInputMode.value = el?.checked ? 'total' : 'unit'
}

watch(
  [purchasePriceInputMode, purchaseTotalWaresChf, purchaseShippingChf, batchPurchasePriceContextQty],
  () => {
    if (purchasePriceInputMode.value !== 'total') return
    const qty = batchPurchasePriceContextQty.value
    if (qty <= 0) return
    const sum = parseBatchChfInput(purchaseTotalWaresChf.value) + parseBatchChfInput(purchaseShippingChf.value)
    if (sum > 0) {
      form.unit_price = (sum / qty).toFixed(2)
    }
  },
)

watch(purchasePriceInputMode, (m, prev) => {
  if (m === 'total' && prev === 'unit') {
    const qty = batchPurchasePriceContextQty.value
    const up = parseMaterialChfInput(form.unit_price)
    if (qty > 0 && up > 0 && !purchaseTotalWaresChf.value.trim()) {
      purchaseTotalWaresChf.value = (up * qty).toFixed(2)
    }
  }
  if (m === 'unit' && prev === 'total') {
    purchaseTotalWaresChf.value = ''
    purchaseShippingChf.value = ''
  }
})

const filteredRacks = computed(() => {
  if (!form.storage_address_id) return racks.value
  return racks.value.filter((rack) => rack.storage_address_id === form.storage_address_id)
})

const storageAddressOptions = computed(() =>
  storageAddresses.value.map((addr) => ({
    id: addr.id,
    label: addr.name || addr.street_line || addr.full_address || addr.id,
  }))
)

const suggestedSerialPrefix = computed(() => {
  const name = (props.materialName || '').trim()
  if (!name) return ''
  return `${name.replace(/[^a-zA-Z0-9äöüÄÖÜß]/g, '').slice(0, 12)}-`
})

const serializedQty = computed(
  () => serialRows.value.filter((e) => (e.serial_number || '').trim().length > 0).length
)

const autoGenPreview = computed(() => {
  const prefix = (autoGenPrefix.value || '').trim() || suggestedSerialPrefix.value || t('components.batchModal.defaultSerialPrefix')
  const start = Math.max(1, autoGenStart.value)
  const pad = Math.max(1, Math.min(6, autoGenPad.value || 3))
  const count = Math.max(1, Math.min(100, autoGenCount.value || 1))
  if (count <= 2) {
    return Array.from({ length: count }, (_, i) => prefix + String(start + i).padStart(pad, '0')).join(', ')
  }
  const first = prefix + String(start).padStart(pad, '0')
  const last = prefix + String(start + count - 1).padStart(pad, '0')
  return t('components.batchModal.autoGenRange', { first, last, count })
})

function getPreferredStorageAddressIdForBatch(): string {
  return form.storage_address_id || storageAddresses.value[0]?.id || ''
}

function createEmptySerialRow(): SerialNumberEntry {
  return {
    id: ++serialIdCounter,
    serial_number: '',
    label: '',
    notes: '',
    location_mode: 'slot',
    storage_address_id: getPreferredStorageAddressIdForBatch(),
    rack_id: '',
    slot_id: '',
    container_batch_id: ''
  }
}

function addSerialNumber() {
  serialRows.value.push(createEmptySerialRow())
}

function removeSerialNumber(id: number) {
  serialRows.value = serialRows.value.filter((r) => r.id !== id)
  if (serialScannerTargetId.value === id) serialScannerTargetId.value = null
}

function getRacksForSerialEntry(entry: SerialNumberEntry): StorageRack[] {
  if (!entry.storage_address_id) return racks.value
  return racks.value.filter((rack) => rack.storage_address_id === entry.storage_address_id)
}

function onSerialEntryStorageAddressChange(entry: SerialNumberEntry) {
  entry.rack_id = ''
  entry.slot_id = ''
}

async function onSerialEntryRackChange(entry: SerialNumberEntry) {
  entry.slot_id = ''
  if (entry.rack_id) {
    await fetchSlotsEnsuringDefault(entry.rack_id)
    await prefetchSlotPreviewsForRack(entry.rack_id)
  }
}

function getSerialRowTitle(entry: SerialNumberEntry, index: number): string {
  const sn = (entry.serial_number || '').trim()
  const n = index + 1
  return sn
    ? t('components.batchModal.serialRowNWithValue', { n, sn })
    : t('components.batchModal.serialRowN', { n })
}

async function prefetchContainerPreviews() {
  await prefetchStorageOverview()
}

function getContainerPreviewTitle(containerBatchId: string): string {
  if (!containerBatchId) return ''
  const cb = containerBatches.value.find((c) => c.id === containerBatchId)
  return cb ? formatContainerBatchOptionFullLabel(cb) : ''
}

function formatSlotOptionLabel(rackId: string, slot: StorageSlot): string {
  const key = `${rackId}:${String(slot.id)}`
  const preview = (slotPreviewTitles.value[key] || '').trim()
  const base = slot.name
  if (preview) {
    return `${base} · ${preview}`
  }
  return base
}

function formatRackOptionLabel(rack: StorageRack): string {
  // Nur Gestellname — Inhaltsvorschau bleibt im title-Tooltip
  return rack.name
}

function setStockLocationMode(mode: 'slot' | 'kiste' | 'loose') {
  stockLocationMode.value = mode
  if (mode === 'slot') {
    form.container_batch_id = ''
  } else if (mode === 'kiste') {
    form.rack_id = ''
    form.slot_id = ''
  } else {
    form.container_batch_id = ''
    form.rack_id = ''
    form.slot_id = ''
  }
}

function toggleSerialScanner() {
  codeScannerTarget.value = null
  if (serialScannerActive.value) {
    serialScannerActive.value = false
    return
  }
  const firstEmpty = serialRows.value.find((s) => !s.serial_number.trim())
  serialScannerTargetId.value = firstEmpty?.id ?? serialRows.value[0]?.id ?? null
  if (!serialScannerTargetId.value) {
    addSerialNumber()
    serialScannerTargetId.value = serialRows.value[serialRows.value.length - 1]?.id ?? null
  }
  serialScannerActive.value = true
}

function openSerialScannerFor(id: number) {
  codeScannerTarget.value = null
  serialScannerTargetId.value = id
  serialScannerActive.value = true
}

function toggleCodeScanner(target: CodeScannerTarget) {
  serialScannerActive.value = false
  serialScannerTargetId.value = null
  codeScannerTarget.value = codeScannerTarget.value === target ? null : target
}

function onCodeDetected(payload: { text: string }) {
  const value = payload.text.trim()
  if (!value || !codeScannerTarget.value) return
  if (codeScannerTarget.value === 'ean') {
    form.ean = value
  } else {
    form.barcode_tag = value
  }
  codeScannerTarget.value = null
}

function onSerialDetected(payload: { text: string }) {
  const value = payload.text.trim()
  if (!value) return
  let target = serialRows.value.find((s) => s.id === serialScannerTargetId.value)
  if (!target) target = serialRows.value.find((s) => !s.serial_number.trim())
  if (!target) {
    addSerialNumber()
    target = serialRows.value[serialRows.value.length - 1]
  }
  target.serial_number = value
  const nextEmpty = serialRows.value.find((s) => !s.serial_number.trim())
  serialScannerTargetId.value = nextEmpty?.id ?? null
}

function onSerialScannerError(message: string) {
  toast.error(localizedBarcodeScannerError(message, t))
}

function generateSerialNumbers() {
  const prefix = (autoGenPrefix.value || '').trim() || suggestedSerialPrefix.value || t('components.batchModal.defaultSerialPrefix')
  const start = Math.max(1, autoGenStart.value)
  const pad = Math.max(1, Math.min(6, autoGenPad.value || 3))
  const count = Math.max(1, Math.min(100, autoGenCount.value || 1))
  serialRows.value = Array.from({ length: count }, (_, i) => ({
    id: ++serialIdCounter,
    serial_number: prefix + String(start + i).padStart(pad, '0'),
    label: '',
    notes: '',
    location_mode: 'slot',
    storage_address_id: getPreferredStorageAddressIdForBatch(),
    rack_id: '',
    slot_id: '',
    container_batch_id: ''
  }))
  form.qty = count
}

const suggestedStartNumber = computed(() => {
  const existing = (props.existingBatches || [])
    .filter((b) => b.serial_number)
    .map((b) => {
      const sn = b.serial_number || ''
      const match = sn.match(/(\d+)$/)
      return match ? parseInt(match[1], 10) : 0
    })
  const max = existing.length ? Math.max(...existing) : 0
  return max + 1
})

const hasInvalidSerialLocations = computed(
  () =>
    isSerializedAddMode.value &&
    !serialLocationSameForAll.value &&
    serialRows.value
      .filter((e) => e.serial_number.trim())
      .some((e) =>
        e.location_mode === 'kiste' ? !e.container_batch_id : !e.rack_id || !e.slot_id
      )
)

const serialDuplicateHint = computed(() => {
  if (!props.isSerialized) return ''
  if (isSerializedAddMode.value) {
    const existing = new Set(
      (props.existingBatches || []).map((b) => (b.serial_number || '').trim()).filter(Boolean)
    )
    const duplicates = serialRows.value
      .map((e) => e.serial_number.trim())
      .filter((sn) => sn && existing.has(sn))
    if (duplicates.length > 0) {
      const ell = t('components.batchModal.listTruncationEllipsis')
      return t('components.batchModal.serialNumbersTaken', {
        list: `${duplicates.slice(0, 3).join(', ')}${duplicates.length > 3 ? ell : ''}`,
      })
    }
    const seen = new Set<string>()
    for (const e of serialRows.value) {
      const sn = e.serial_number.trim()
      if (sn && seen.has(sn)) return t('components.batchModal.serialDupInList')
      if (sn) seen.add(sn)
    }
    return ''
  }
  return ''
})

// Allokationen für mehrere Lagerplätze
interface AllocationRow {
  id: number
  mode: 'slot' | 'kiste'
  storage_address_id: string
  rack_id: string
  slot_id: string
  container_batch_id: string
  qty: number
}
let allocationIdCounter = 0
const allocationRows = ref<AllocationRow[]>([])
const containerBatches = ref<ContainerBatch[]>([])
const prefilledContainerMode = ref(false)

function applyComboStorageDefaults(): void {
  const ctx = props.comboStorageContext
  if (!ctx?.rackId || form.rack_id) return
  form.rack_id = ctx.rackId
  form.slot_id = ctx.slotId || ''
  const rack = racks.value.find((r) => r.id === ctx.rackId)
  if (rack?.storage_address_id) {
    form.storage_address_id = rack.storage_address_id
  }
}

/** Edit-Modus: bestehende Allokationen in Split-Zeilen bzw. Einzel-Picker übernehmen. */
function applyBatchAllocationsToForm(batch: MaterialBatch): void {
  const allocs = Array.isArray(batch.allocations) ? batch.allocations : []
  if (allocs.length === 0) return

  const rows: AllocationRow[] = allocs.map((alloc) => {
    const containerId = String(alloc.container_batch_id || alloc.container_batch?.id || '').trim()
    if (containerId) {
      return {
        id: ++allocationIdCounter,
        mode: 'kiste',
        storage_address_id: '',
        rack_id: '',
        slot_id: '',
        container_batch_id: containerId,
        qty: Math.max(0, Number(alloc.qty || 0)),
      }
    }
    const rackId = String(alloc.rack_id || alloc.rack?.id || '').trim()
    const slotId = String(alloc.slot_id || alloc.slot?.id || '').trim()
    const rack = racks.value.find((r) => String(r.id) === rackId)
    return {
      id: ++allocationIdCounter,
      mode: 'slot',
      storage_address_id: rack?.storage_address_id || '',
      rack_id: rackId,
      slot_id: slotId,
      container_batch_id: '',
      qty: Math.max(0, Number(alloc.qty || 0)),
    }
  })

  const allocSum = rows.reduce((sum, r) => sum + (r.qty || 0), 0)
  const hasContainer = rows.some((r) => r.mode === 'kiste')
  // Mehrere Plätze, Kiste/Tasche oder Restmenge → Split-UI (Einzel-Picker kann keine Kiste)
  const useSplit = rows.length > 1 || hasContainer || allocSum !== Number(batch.qty || 0)

  if (useSplit) {
    form.split_allocations = true
    allocationRows.value = rows
    form.rack_id = ''
    form.slot_id = ''
    form.storage_address_id = ''
    form.container_batch_id = ''
    return
  }

  const row = rows[0]
  form.split_allocations = false
  form.rack_id = row.rack_id
  form.slot_id = row.slot_id
  form.storage_address_id = row.storage_address_id
  form.container_batch_id = ''
}

function getTodayIsoDate(): string {
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

/** Haupt-Lagerplatz nach höchster Bestandsmenge (Slot vs. Kiste/Tasche). */
function pickPreferredLocation(): void {
  const slotScores = new Map<string, { qty: number; storageAddressId: string; rackId: string; slotId: string }>()
  const upsertSlot = (rackId?: string | null, slotId?: string | null, qty = 0) => {
    const rid = String(rackId || '').trim()
    if (!rid) return
    const sid = String(slotId || '').trim()
    const rack = racks.value.find((r) => r.id === rid)
    const storageAddressId = rack?.storage_address_id || ''
    const key = `${rid}::${sid}`
    const prev = slotScores.get(key)
    if (prev) {
      prev.qty += Math.max(0, Number(qty || 0))
      return
    }
    slotScores.set(key, {
      qty: Math.max(0, Number(qty || 0)),
      storageAddressId,
      rackId: rid,
      slotId: sid,
    })
  }
  const containerScores = new Map<string, number>()
  const addContainer = (id: string | null | undefined, qty: number) => {
    const cid = String(id || '').trim()
    if (!cid) return
    containerScores.set(cid, (containerScores.get(cid) || 0) + Math.max(0, qty))
  }

  for (const batch of props.existingBatches || []) {
    if ((batch.status || '').toLowerCase() !== 'active') continue
    const batchQty = Math.max(0, Number(batch.qty || 0))
    if (Array.isArray(batch.allocations) && batch.allocations.length > 0) {
      for (const alloc of batch.allocations) {
        const allocQty = Math.max(0, Number(alloc.qty || 0))
        const cb = alloc.container_batch
        if (cb?.id) {
          addContainer(cb.id, allocQty)
          upsertSlot(cb.rack?.id || null, cb.slot?.id || null, allocQty)
        } else {
          upsertSlot(alloc.rack_id, alloc.slot_id, allocQty)
        }
      }
      continue
    }
    upsertSlot(batch.rack_id, batch.slot_id, batchQty)
  }

  let bestSlot: { qty: number; storageAddressId: string; rackId: string; slotId: string } | null = null
  for (const v of slotScores.values()) {
    if (!bestSlot || v.qty > bestSlot.qty) bestSlot = v
  }
  let bestContainer: { id: string; qty: number } | null = null
  for (const [id, qty] of containerScores.entries()) {
    if (!bestContainer || qty > bestContainer.qty) bestContainer = { id, qty }
  }

  const slotScore = bestSlot?.qty ?? 0
  const containerScore = bestContainer?.qty ?? 0

  if (!bestSlot && !bestContainer) return

  if (bestContainer && containerScore > slotScore) {
    stockLocationMode.value = 'kiste'
    form.container_batch_id = bestContainer.id
    form.rack_id = ''
    form.slot_id = ''
    form.storage_address_id = ''
    return
  }
  if (bestSlot?.rackId) {
    stockLocationMode.value = 'slot'
    form.storage_address_id = bestSlot.storageAddressId
    form.rack_id = bestSlot.rackId
    form.slot_id = bestSlot.slotId || ''
    form.container_batch_id = ''
  }
}

function setAllocationRowMode(row: AllocationRow, mode: 'slot' | 'kiste') {
  if (row.mode === mode) return
  row.mode = mode
  row.rack_id = ''
  row.slot_id = ''
  row.container_batch_id = ''
}

function addAllocationRow() {
  const lastRow = allocationRows.value[allocationRows.value.length - 1]
  const lastMode = lastRow?.mode ?? 'slot'
  allocationRows.value.push({
    id: ++allocationIdCounter,
    mode: lastMode,
    storage_address_id: lastRow?.storage_address_id ?? '',
    rack_id: '',
    slot_id: '',
    container_batch_id: '',
    qty: 0
  })
}

function removeAllocationRow(id: number) {
  allocationRows.value = allocationRows.value.filter((r) => r.id !== id)
}

async function loadSlotsForAllocationRack(rackId: string) {
  if (!rackId) return
  await fetchSlotsEnsuringDefault(rackId)
  await prefetchSlotPreviewsForRack(rackId)
}

function getAllocationRacks(row: AllocationRow): StorageRack[] {
  if (!row.storage_address_id) return racks.value
  return racks.value.filter((rack) => rack.storage_address_id === row.storage_address_id)
}

function onAllocationStorageAddressChange(row: AllocationRow) {
  row.rack_id = ''
  row.slot_id = ''
}

function resolveContainerBatchLabel(containerBatchId: string): string {
  const cb = containerBatches.value.find((c) => c.id === containerBatchId)
  if (!cb) return ''
  return (cb.label || cb.serial_number || cb.display_label || cb.material_name || '').trim()
}

async function prefetchStorageOverview() {
  if (storageOverviewCache.value) return
  storageOverviewCache.value = await getStorageOverview(props.departmentId).catch(() => null)
}

async function prefetchRackPreview(rackId: string) {
  if (!rackId || rackPreviewTitles.value[rackId]) return
  await prefetchStorageOverview()
  const rack = storageOverviewCache.value?.racks?.find((r) => r.id === rackId)
  const resolve = (id: string) => resolveContainerBatchLabel(id)

  let text = ''
  if (rack?.slots?.length) {
    text = formatRackSlotsDirectPreview(rack.slots, resolve).trim()
  }
  if (!text) {
    const data = await getRackContents(rackId).catch(() => null)
    const items = (data?.contents || []).map((c: { material_name: string; qty: number }) => ({
      material_name: c.material_name || t('common.material'),
      qty: Number(c.qty || 0),
    }))
    text = summarizeMaterialsForPreview(items)
  }
  if (!text.trim()) text = t('components.batchModal.previewEmpty')

  rackPreviewTitles.value = {
    ...rackPreviewTitles.value,
    [rackId]: text,
  }
}

async function prefetchSlotPreview(rackId: string, slotId: string) {
  if (!rackId || !slotId) return
  const key = `${rackId}:${slotId}`
  if (slotPreviewTitles.value[key]) return
  await prefetchStorageOverview()
  const rack = storageOverviewCache.value?.racks?.find((r) => r.id === rackId)
  const slot = rack?.slots?.find((s) => String(s.id) === String(slotId))
  const line = formatFachSelectPreviewLine(slot?.contents || [])
  slotPreviewTitles.value = {
    ...slotPreviewTitles.value,
    [key]: line,
  }
}

async function prefetchSlotPreviewsForRack(rackId: string) {
  if (!rackId) return
  await prefetchStorageOverview()
  const rack = storageOverviewCache.value?.racks?.find((r) => r.id === rackId)
  if (!rack?.slots?.length) return
  const next = { ...slotPreviewTitles.value }
  for (const slot of rack.slots) {
    const key = `${rackId}:${String(slot.id)}`
    if (next[key]) continue
    next[key] = formatFachSelectPreviewLine(slot.contents || [])
  }
  slotPreviewTitles.value = next
}

function getRackPreviewTitle(rackId: string): string {
  if (!rackId) return ''
  return rackPreviewTitles.value[rackId] || t('components.batchModal.previewLoading')
}

function getSlotPreviewTitle(rackId: string, slotId: string): string {
  if (!rackId || !slotId) return ''
  return slotPreviewTitles.value[`${rackId}:${slotId}`] || t('components.batchModal.previewLoading')
}

async function prefetchVisibleRackPreviews(list: StorageRack[]) {
  const sample = list.slice(0, 20)
  await Promise.all(sample.map((rack) => prefetchRackPreview(rack.id)))
}

const allocationSum = computed(() =>
  allocationRows.value.reduce((sum, r) => sum + (r.qty || 0), 0)
)
const allocationSumValid = computed(() =>
  form.qty > 0 && allocationSum.value === form.qty
)
const allocationLocationsValid = computed(() => {
  if (!allocationSumValid.value) return false
  const rows = allocationRows.value.filter((r) => r.qty > 0)
  if (rows.length === 0) return false
  return rows.every((row) => {
    if (row.mode === 'slot') return !!row.rack_id && !!row.slot_id
    if (!row.container_batch_id) return false
    return !allocationRowHasDuplicateKiste(row, allocationRows.value)
  })
})

// Form befüllen
onMounted(async () => {
  // Lieferanten laden
  try {
    const result = await getAddresses(props.departmentId, 'supplier')
    allSuppliers.value = result.addresses || []
  } catch (err) {
    console.error(t('components.batchModal.logErrorLoadSuppliers'), err)
  }

  try {
    const storageResult = await getAddresses(props.departmentId, 'storage')
    storageAddresses.value = storageResult.addresses || []
  } catch (err) {
    console.error(t('components.batchModal.logErrorLoadStorageAddresses'), err)
    storageAddresses.value = []
  }

  try {
    await loadRacks()
    containerBatches.value = await getContainerBatches(props.departmentId).catch(() => [])
    await prefetchVisibleRackPreviews(racks.value)
  } catch (err) {
    console.error(t('components.batchModal.logErrorLoadRacks'), err)
  }

  if (props.batch) {
    // Edit-Modus: Werte aus bestehendem Batch übernehmen
    initBatchStockUnitFromProps()
    initBatchLengthFromProps()
    form.acquired_on = props.batch.acquired_on || ''
    form.expiry_date = props.batch.expiry_date || ''
    form.qty = props.batch.qty
    qtyReason.value = ''
    form.unit_price = displayMeterStockUnitPrice(
      props.batch.unit_price,
      useMeterQtyByCount.value,
      meterPieceLengthM.value,
    )
    form.serial_number = props.batch.serial_number || ''
    form.label = (props.batch as any).label || ''
    form.ean = props.batch.ean || ''
    form.barcode_tag = props.batch.barcode_tag || ''
    form.rack_id = props.batch.rack_id || ''
    form.slot_id = props.batch.slot_id || ''
    form.notes = props.batch.notes || ''
    const hasAllocations = Array.isArray(props.batch.allocations) && props.batch.allocations.length > 0
    if (hasAllocations) {
      applyBatchAllocationsToForm(props.batch)
    } else if (form.rack_id) {
      const selectedRack = racks.value.find((rack) => rack.id === form.rack_id)
      form.storage_address_id = selectedRack?.storage_address_id || ''
    } else {
      applyComboStorageDefaults()
    }
    // Lieferant aus Batch vorbelegen (wenn vorhanden)
    if ((props.batch as any).supplier_id) {
      form.supplier_id = (props.batch as any).supplier_id
      const match = allSuppliers.value.find(s => s.id === form.supplier_id)
      if (match) {
        selectedSupplier.value = match
        supplierSearch.value = match.name || match.company || ''
      }
    }
  } else {
    form.acquired_on = getTodayIsoDate()
    form.expiry_date = ''
    form.serial_number = ''
    form.label = ''
    form.ean = ''
    form.barcode_tag = ''
    form.notes = ''
    pickPreferredLocation()
    initBatchStockUnitFromProps()
    initBatchLengthFromProps()
    purchasePriceInputMode.value = 'unit'
    purchaseTotalWaresChf.value = ''
    purchaseShippingChf.value = ''
    purchaseReceiptFile.value = null
    const refPrice = props.referencePurchaseUnitChf
    if (refPrice != null && String(refPrice).trim() !== '') {
      form.unit_price = displayMeterStockUnitPrice(
        refPrice,
        useMeterQtyByCount.value,
        meterPieceLengthM.value,
      )
    }
  }

  if (isSerializedAddMode.value) {
    addSerialNumber()
    serialLocationSameForAll.value = true
    autoGenStart.value = suggestedStartNumber.value
  } else if (!isEditMode.value && !props.isSerialized && props.initialContainerBatchId) {
    form.split_allocations = true
    const initialQty = Math.max(1, form.qty || 1)
    allocationRows.value = [{
      id: ++allocationIdCounter,
      mode: 'kiste',
      storage_address_id: '',
      rack_id: '',
      slot_id: '',
      container_batch_id: props.initialContainerBatchId,
      qty: initialQty,
    }]
    prefilledContainerMode.value = true
  }

  if (form.rack_id) {
    await fetchSlotsEnsuringDefault(form.rack_id)
    await prefetchSlotPreviewsForRack(form.rack_id)
  }
  for (const row of allocationRows.value) {
    if (row.mode === 'slot' && row.rack_id) {
      await fetchSlotsEnsuringDefault(row.rack_id)
      await prefetchSlotPreviewsForRack(row.rack_id)
    }
  }
})

watch(
  () => props.comboStorageContext,
  async (ctx) => {
    if (!isEditMode.value || !ctx || form.rack_id) return
    applyComboStorageDefaults()
    if (form.rack_id) {
      await fetchSlotsEnsuringDefault(form.rack_id)
      await prefetchSlotPreviewsForRack(form.rack_id)
    }
  },
)

watch(serialLocationSameForAll, async (same) => {
  if (same || !isSerializedAddMode.value) return
  const addr = form.storage_address_id
  const rack = form.rack_id
  const slot = form.slot_id
  const cb = form.container_batch_id
  const mode = stockLocationMode.value
  for (const entry of serialRows.value) {
    entry.location_mode = mode === 'kiste' ? 'kiste' : 'slot'
    entry.storage_address_id = addr
    entry.rack_id = mode === 'slot' ? rack : ''
    entry.slot_id = mode === 'slot' ? slot : ''
    entry.container_batch_id = mode === 'kiste' ? cb : ''
    if (entry.rack_id) await fetchSlotsEnsuringDefault(entry.rack_id)
  }
})

watch(() => form.qty, (qty) => {
  if (!prefilledContainerMode.value) return
  if (allocationRows.value.length !== 1) return
  const row = allocationRows.value[0]
  if (row.mode !== 'kiste' || !row.container_batch_id) return
  row.qty = Math.max(1, qty || 1)
})

async function loadSlotsForMainRack(rackId: string) {
  if (!rackId) {
    form.slot_id = ''
    return
  }
  try {
    await fetchSlotsEnsuringDefault(rackId)
    await prefetchSlotPreviewsForRack(rackId)
  } catch (err) {
    console.error(t('components.batchModal.logErrorLoadSlots'), err)
  }
}

async function onMainRackIdUpdate(rackId: string) {
  form.rack_id = rackId
  form.slot_id = ''
  const selectedRack = racks.value.find((r) => String(r.id) === String(rackId))
  form.storage_address_id = selectedRack?.storage_address_id || form.storage_address_id
  await loadSlotsForMainRack(rackId)
}

async function onAllocationRackIdUpdate(row: AllocationRow, rackId: string) {
  row.rack_id = rackId
  row.slot_id = ''
  await loadSlotsForAllocationRack(rackId)
}

function onStorageAddressChange() {
  form.rack_id = ''
  form.slot_id = ''
}

function onSlotChange() {
  // v-model already updates form.slot_id; this hook keeps template API stable.
}

// Lieferant Suche
function filterSuppliers() {
  const query = supplierSearch.value.toLowerCase().trim()
  if (!query) {
    filteredSuppliers.value = allSuppliers.value.slice(0, 10)
    return
  }
  filteredSuppliers.value = allSuppliers.value
    .filter(a => (a.name?.toLowerCase().includes(query)) || (a.company?.toLowerCase().includes(query)))
    .slice(0, 10)
}

function selectSupplier(addr: Address) {
  selectedSupplier.value = addr
  form.supplier_id = addr.id
  supplierSearch.value = addr.name || addr.company || ''
  showSupplierDropdown.value = false
}

function clearSupplier() {
  selectedSupplier.value = null
  form.supplier_id = ''
  supplierSearch.value = ''
}

function hideSupplierDropdownDelayed() {
  setTimeout(() => {
    showSupplierDropdown.value = false
  }, 200)
}

// Adress-Modal
const showAddressModal = ref(false)

function openAddSupplierModal() {
  showSupplierDropdown.value = false
  showAddressModal.value = true
}

async function handleAddressSaved() {
  const savedName = supplierSearch.value.toLowerCase().trim()
  showAddressModal.value = false

  // Lieferanten neu laden
  try {
    const result = await getAddresses(props.departmentId, 'supplier')
    allSuppliers.value = result.addresses || []
  } catch (err) {
    console.error(t('components.batchModal.logErrorReloadSuppliers'), err)
  }

  // Neu erstellten Lieferanten automatisch auswählen
  if (savedName) {
    const newAddr = allSuppliers.value.find(a =>
      (a.name?.toLowerCase() === savedName) ||
      (a.company?.toLowerCase() === savedName)
    )
    if (newAddr) {
      selectSupplier(newAddr)
    }
  }
}

function batchAddUnitPricePositive(): boolean {
  return parseMaterialChfInput(form.unit_price) > 0
}

function batchAddUnitPriceValid(): boolean {
  if (props.unitPriceOptional || !isPurchase.value) return true
  return batchAddUnitPricePositive()
}

const canSubmit = computed(() => {
  if (ownerMissing.value) return false
  if (isEditMode.value) {
    if (qtyChanged.value && !qtyReason.value.trim()) return false
    if (props.isFood && !form.expiry_date) return false
    return true
  }
  if (!batchAddUnitPriceValid()) return false
  if (!form.acquired_on) return false
  if (props.isFood && !form.expiry_date) return false
  if (isSerializedAddMode.value) {
    if (serializedQty.value < 1) return false
    if (serialDuplicateHint.value) return false
    if (hasInvalidSerialLocations.value) return false
    if (serialLocationSameForAll.value) {
      if (stockLocationMode.value === 'kiste') return !!form.container_batch_id
      if (stockLocationMode.value === 'loose') return true
      return !!(form.rack_id && form.slot_id)
    }
    return true
  }
  if (form.qty < 1) return false
  if (form.split_allocations && !allocationLocationsValid.value) return false
  return true
})

const missingFields = computed(() => {
  const missing: string[] = []
  if (ownerMissing.value) {
    missing.push(t('components.batchOwnership.ownerMissing'))
  }
  if (!isEditMode.value && !batchAddUnitPriceValid()) {
    missing.push(t('components.batchModal.valUnitPrice'))
  }
  if (!isEditMode.value && !form.acquired_on) {
    missing.push(t('components.batchModal.valPurchaseDate'))
  }
  if (props.isFood && !form.expiry_date) {
    missing.push(t('materialsView.colExpiry'))
  }
  if (isSerializedAddMode.value) {
    if (serializedQty.value < 1) missing.push(t('components.batchModal.valAtLeastOneSerial'))
    if (serialDuplicateHint.value) missing.push(serialDuplicateHint.value)
    if (hasInvalidSerialLocations.value) {
      missing.push(t('components.batchModal.valPerSerialLocation'))
    }
    if (serialLocationSameForAll.value) {
      if (stockLocationMode.value === 'kiste' && !form.container_batch_id) missing.push(t('components.batchModal.valPickBox'))
      if (stockLocationMode.value === 'slot' && (!form.rack_id || !form.slot_id)) missing.push(t('components.batchModal.valPickRackSlot'))
    }
    return missing
  }
  if (form.qty < qtyInputMin.value) {
    missing.push(t('components.batchModal.valQtyMin'))
  }
  if (qtyChanged.value && !qtyReason.value.trim()) {
    missing.push(t('components.batchModal.valQtyReason'))
  }
  // Edit speichert Allokationen nicht (Verschieben über «Menge verschieben»)
  if (!isEditMode.value && form.split_allocations && !allocationLocationsValid.value) {
    missing.push(t('components.batchModal.valAllocationsSum', { qty: form.qty }))
  }
  return missing
})

function formatDate(dateStr: string): string {
  if (!dateStr) return '-'
  return new Date(dateStr).toLocaleDateString('de-CH')
}

function computeBatchAddPurchaseTotalChf(): number {
  if (isEditMode.value) return 0
  const shipping = parseBatchChfInput(purchaseShippingChf.value)
  if (purchasePriceInputMode.value === 'total') {
    const sum = parseBatchChfInput(purchaseTotalWaresChf.value) + shipping
    return sum > 0 ? sum : 0
  }
  const up = parseMaterialChfInput(form.unit_price)
  if (up <= 0 && shipping <= 0) return 0
  if (isSerializedAddMode.value) {
    const n = serialRows.value.filter((e) => (e.serial_number || '').trim()).length
    return up * n + shipping
  }
  if (useMeterQtyByCount.value) {
    return up * displayQty.value + shipping
  }
  return up * (form.qty || 0) + shipping
}

function batchIdFromAddBatchResult(r: MaterialBatch | AddBatchMultiResponse): string | undefined {
  if ('created_batches' in r && Array.isArray(r.created_batches) && r.created_batches.length > 0) {
    return r.created_batches[0].id
  }
  if ('id' in r && typeof (r as MaterialBatch).id === 'string') {
    return (r as MaterialBatch).id
  }
  return undefined
}

/** Kisten-IDs, in die bei diesem „Charge hinzufügen“ eingelagert wird (für Kombi-Warnung). */
function collectContainerBatchIdsForPendingAdd(): string[] {
  const ids: string[] = []
  if (isEditMode.value) return ids
  if (isSerializedAddMode.value) {
    const rows = serialRows.value.filter((e) => (e.serial_number || '').trim())
    const qty = rows.length
    if (qty <= 0) return ids
    if (qty <= 1) {
      const r = rows[0]
      if (serialLocationSameForAll.value) {
        if (stockLocationMode.value === 'kiste' && form.container_batch_id) {
          ids.push(String(form.container_batch_id))
        }
      } else if (r.location_mode === 'kiste' && r.container_batch_id) {
        ids.push(String(r.container_batch_id))
      }
      return ids
    }
    if (serialLocationSameForAll.value) {
      if (stockLocationMode.value === 'kiste' && form.container_batch_id) {
        ids.push(String(form.container_batch_id))
      }
    } else {
      for (const e of rows) {
        if (e.location_mode === 'kiste' && e.container_batch_id) {
          ids.push(String(e.container_batch_id))
        }
      }
    }
    return ids
  }
  if (form.split_allocations && allocationRows.value.length > 0 && allocationLocationsValid.value) {
    for (const r of allocationRows.value) {
      if (r.qty > 0 && r.mode === 'kiste' && r.container_batch_id) {
        ids.push(String(r.container_batch_id))
      }
    }
  }
  return ids
}

async function handleSubmit() {
  submitted.value = true
  errorMsg.value = ''
  
  if (!canSubmit.value) return

  if (!isEditMode.value) {
    const containerIds = collectContainerBatchIdsForPendingAdd()
    if (!(await physicalComboWarningStore.confirmContainerMove(containerIds))) return

    const hasLocation =
      form.split_allocations ||
      !!form.rack_id ||
      !!form.slot_id ||
      !!form.container_batch_id ||
      (isSerializedAddMode.value && !serialLocationSameForAll.value)
    if (!hasLocation || stockLocationMode.value === 'loose') {
      const ok = await confirmDialog({
        title: t('components.materialCreateWizard.looseStorageConfirmTitle'),
        message: t('components.materialCreateWizard.looseStorageConfirmMessage'),
        confirmText: t('components.materialCreateWizard.looseStorageConfirmOk'),
        variant: 'warning',
      })
      if (!ok) return
    }
  }
  
  isSaving.value = true
  
  try {
    let result: MaterialBatch | AddBatchMultiResponse

    if (isEditMode.value && props.batch) {
      // Update
      const payload: UpdateBatchRequest = {}
      if (qtyChanged.value) {
        payload.qty = form.qty
        payload.qty_reason = qtyReason.value.trim()
      }
      const resolvedUnitPrice = resolveBatchUnitPriceForPayload()
      if (resolvedUnitPrice !== (props.batch.unit_price || '')) payload.unit_price = resolvedUnitPrice
      if (form.notes !== (props.batch.notes || '')) payload.notes = form.notes || null
      if (form.serial_number !== (props.batch.serial_number || '')) payload.serial_number = form.serial_number || null
      if (form.ean !== (props.batch.ean || '')) payload.ean = form.ean.trim() || null
      if (form.barcode_tag !== (props.batch.barcode_tag || '')) payload.barcode_tag = form.barcode_tag.trim() || null
      if (form.expiry_date !== (props.batch.expiry_date || '')) payload.expiry_date = form.expiry_date || null
      if (form.rack_id !== (props.batch.rack_id || '')) payload.rack_id = form.rack_id || null
      if (form.slot_id !== (props.batch.slot_id || '')) payload.slot_id = form.slot_id || null
      if (form.label !== ((props.batch as any).label || '')) payload.label = form.label.trim() || null
      if (form.supplier_id) payload.supplier_id = form.supplier_id
      Object.assign(payload, changedBatchOwnership(ownership.value, props.batch))
      
      result = await updateBatch(props.materialId, props.batch.id, payload)
    } else {
      // Add
      if (isSerializedAddMode.value) {
        const rows = serialRows.value.filter((e) => (e.serial_number || '').trim())
        const qty = rows.length
        const base: Pick<AddBatchRequest, 'acquired_on' | 'expiry_date' | 'unit_price' | 'supplier_id' | 'notes' | 'ean' | 'barcode_tag'> & ReturnType<typeof batchOwnershipPayload> = {
          ...batchOwnershipPayload(ownership.value),
          acquired_on: form.acquired_on,
          expiry_date: form.expiry_date || null,
          unit_price: resolveBatchUnitPriceForPayload(),
          supplier_id: form.supplier_id || null,
          notes: form.notes || null,
          ean: form.ean.trim() || null,
          barcode_tag: form.barcode_tag.trim() || null,
        }
        const serial_entries = rows.map((e) => ({
          serial_number: e.serial_number.trim(),
          label: (e.label || '').trim() || undefined,
        }))

        if (qty <= 1) {
          const r = rows[0]
          const payload: AddBatchRequest = {
            qty: 1,
            ...base,
            serial_numbers: [r.serial_number.trim()],
          }
          const lab = (r.label || '').trim()
          if (lab) payload.label = lab
          if (serialLocationSameForAll.value) {
            if (stockLocationMode.value === 'kiste') {
              payload.allocations = [{ qty: 1, container_batch_id: form.container_batch_id }]
            } else {
              payload.rack_id = form.rack_id || null
              payload.slot_id = form.slot_id || null
            }
          } else {
            if (r.location_mode === 'kiste') {
              payload.allocations = [{ qty: 1, container_batch_id: r.container_batch_id }]
            } else {
              payload.rack_id = r.rack_id || null
              payload.slot_id = r.slot_id || null
            }
          }
          result = await addBatch(props.materialId, payload)
        } else {
          const payload: AddBatchRequest = {
            qty,
            ...base,
            serial_entries,
          }
          if (serialLocationSameForAll.value) {
            if (stockLocationMode.value === 'kiste') {
              payload.container_batch_id = form.container_batch_id
            } else {
              payload.rack_id = form.rack_id || null
              payload.slot_id = form.slot_id || null
            }
          } else {
            payload.serial_allocations = rows.map((e) => ({
              serial_number: e.serial_number.trim(),
              ...(e.location_mode === 'kiste'
                ? { container_batch_id: e.container_batch_id || undefined }
                : { rack_id: e.rack_id || undefined, slot_id: e.slot_id || undefined }),
            }))
          }
          result = await addBatch(props.materialId, payload)
        }
      } else {
        const payload: AddBatchRequest = {
          qty: form.qty,
          ...batchOwnershipPayload(ownership.value),
          acquired_on: form.acquired_on,
          expiry_date: form.expiry_date || null,
          unit_price: resolveBatchUnitPriceForPayload(),
          supplier_id: form.supplier_id || null,
          notes: form.notes || null,
          ean: form.ean.trim() || null,
          barcode_tag: form.barcode_tag.trim() || null,
          ...(isMeterStockUnit(props.packUnit) || batchStockUnit.value === 'm'
            ? {
                size_length:
                  batchLengthMeters.value != null && batchLengthMeters.value > 0
                    ? String(Math.round(batchLengthMeters.value * 100))
                    : props.sizeLengthCm != null
                      ? String(props.sizeLengthCm)
                      : null,
                packaging_unit: props.packagingUnit || null,
                pack_size:
                  props.packSize && props.packSize >= 2
                    ? props.packSize
                    : batchLengthMeters.value != null && batchLengthMeters.value >= 2
                      ? Math.round(batchLengthMeters.value)
                      : null,
              }
            : {}),
          ...(form.split_allocations && allocationRows.value.length > 0 && allocationSumValid.value
            ? {
                allocations: allocationRows.value
                  .filter((r) => r.qty > 0 && (r.mode === 'slot' ? r.rack_id : r.container_batch_id))
                  .map((r) =>
                    r.mode === 'kiste'
                      ? { container_batch_id: r.container_batch_id, qty: r.qty }
                      : { rack_id: r.rack_id, slot_id: r.slot_id || undefined, qty: r.qty }
                  ),
              }
            : stockLocationMode.value === 'loose' || (!form.rack_id && !form.slot_id)
              ? (form.container_batch_id
                  ? { container_batch_id: form.container_batch_id }
                  : {})
              : {
                rack_id: form.rack_id || null,
                slot_id: form.slot_id || null,
              }),
        }

        if (props.isSerialized && form.qty === 1 && form.serial_number) {
          payload.serial_numbers = [form.serial_number.trim()]
        }

        result = await addBatch(props.materialId, payload)
      }

      if (batchPackFieldsChanged()) {
        const packFields = resolveBatchPackFieldsForSave()
        await updateMaterial(props.materialId, {
          pack_unit: packFields.pack_unit,
          pack_size: packFields.pack_size,
          packaging_unit: props.packagingUnit ?? undefined,
        })
      }
    }

    if (!isEditMode.value && !props.isFood && isPurchase.value) {
      const batchId = batchIdFromAddBatchResult(result)
      if (
        await enqueuePendingCostBookingAfterPurchase({
          departmentId: props.departmentId,
          totalChf: computeBatchAddPurchaseTotalChf(),
          purchaseDateIso: form.acquired_on || undefined,
          receiptHint: props.materialName ? t('components.batchModal.receiptHint', { name: props.materialName }) : undefined,
          materialBatchId: batchId ?? null,
          materialItemId: props.materialId,
          receiptFile: purchaseReceiptFile.value,
        })
      ) {
        toast.info(t('components.batchModal.costBookingInfo'))
        headerNotificationsStore.requestRefresh()
      }
    }

    emit('saved', result)
  } catch (err: any) {
    const msg = err.response?.data?.error || t('components.batchModal.saveError')
    errorMsg.value = msg
    toast.error(msg)
  } finally {
    isSaving.value = false
  }
}
</script>

<style scoped>
.batch-history {
  margin-top: 12px;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
}

.batch-history summary {
  cursor: pointer;
  padding: 10px 14px;
  font-weight: 600;
}

.qty-entry-modes {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-bottom: 8px;
}

.qty-entry-mode-btn {
  border: 1px solid #d1d5db;
  background: #fff;
  color: #374151;
  border-radius: 6px;
  padding: 4px 10px;
  font-size: 12px;
  cursor: pointer;
}

.qty-entry-mode-btn.active {
  border-color: #2563eb;
  background: #eff6ff;
  color: #1d4ed8;
}

.batch-modal-body--dialog {
  padding: 0;
}

.batch-footer-actions-wrap {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 12px;
  width: 100%;
}

.batch-serial-wizard .serial-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.batch-serial-wizard .serial-header-actions {
  display: flex;
  gap: 8px;
  align-items: center;
}

.batch-form-row {
  display: flex;
  gap: 16px;
  margin-bottom: 16px;
}

.batch-form-group {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.batch-form-group.full-width {
  flex: 1 1 100%;
}

.batch-form-stack {
  display: flex;
  flex-direction: column;
  gap: 16px;
  margin-bottom: 16px;
}

.batch-scan-shell {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 44px;
  padding: 4px 10px 4px 6px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  background: #fff;
  box-sizing: border-box;
}

.batch-scan-shell:focus-within {
  border-color: #10b981;
  box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15);
}

.batch-scan-shell--active {
  border-color: #10b981;
  background: #ecfdf5;
}

.batch-scan-shell__input {
  flex: 1;
  min-width: 0;
  border: 0;
  outline: none;
  background: transparent;
  font-size: 14px;
  color: #111827;
  padding: 6px 0;
}

.batch-scan-shell__input::placeholder {
  color: #9ca3af;
}

.batch-scan-btn {
  flex: 0 0 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  padding: 0;
  border: 0;
  border-radius: 8px;
  background: rgba(16, 185, 129, 0.1);
  color: #059669;
  cursor: pointer;
}

.batch-scan-btn:hover {
  background: rgba(16, 185, 129, 0.18);
}

.batch-scan-btn--active {
  background: #10b981;
  color: #fff;
}

.batch-code-scanner {
  margin: -8px 0 16px;
}

.batch-toggle-label {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 14px;
  font-weight: 500;
  color: #374151;
  cursor: pointer;
}

.batch-toggle-input {
  width: 18px;
  height: 18px;
}

.batch-field-hint {
  font-size: 12px;
  color: #6b7280;
  margin-top: 6px;
}

.batch-field-hint.is-invalid {
  color: #ef4444;
}

.allocations-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 12px;
}

.allocations-header label {
  font-size: 14px;
  font-weight: 600;
  color: #374151;
}

.add-serial-btn {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  background: #10b981;
  border: none;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 500;
  color: white;
  cursor: pointer;
  transition: all 0.2s;
}

.add-serial-btn:hover {
  background: #059669;
}

.allocations-table-wrap,
.serial-entries-table-wrap {
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  overflow: hidden;
  background: white;
}

.serial-entries-header {
  margin-bottom: 8px;
}

.serial-entries-header label {
  font-size: 13px;
  font-weight: 500;
  color: #374151;
}

.serial-entries-table {
  width: 100%;
  border-collapse: collapse;
}

.serial-entries-table th {
  text-align: left;
  padding: 10px 12px;
  font-size: 11px;
  font-weight: 600;
  color: #6b7280;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  background: #f9fafb;
  border-bottom: 1px solid #e5e7eb;
}

.serial-entries-table td {
  padding: 8px 12px;
  border-bottom: 1px solid #f3f4f6;
}

.serial-entries-table tr:last-child td {
  border-bottom: none;
}

.serial-entries-table .form-input--sm {
  width: 100%;
  min-width: 100px;
  padding: 6px 10px;
  font-size: 13px;
}

.allocations-table {
  width: 100%;
  border-collapse: collapse;
}

.allocations-table th {
  text-align: left;
  padding: 10px 12px;
  font-size: 11px;
  font-weight: 600;
  color: #6b7280;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  background: #f9fafb;
  border-bottom: 1px solid #e5e7eb;
}

.allocations-table td {
  padding: 8px 12px;
  border-bottom: 1px solid #f3f4f6;
}

.allocations-table tr:last-child td {
  border-bottom: none;
}

.allocations-table .form-input--sm,
.allocations-table .form-select--sm {
  width: 100%;
  min-width: 80px;
  padding: 6px 10px;
  font-size: 13px;
}

.remove-row-btn {
  background: none;
  border: none;
  color: #9ca3af;
  cursor: pointer;
  font-size: 18px;
  line-height: 1;
  padding: 4px 8px;
  border-radius: 4px;
}

.remove-row-btn:hover {
  color: #ef4444;
  background: #fef2f2;
}

.batch-form-group label {
  font-size: 13px;
  font-weight: 500;
  color: #374151;
}

.required {
  color: #ef4444;
  font-weight: 600;
}

.batch-form-input {
  padding: 8px 12px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  font-size: 14px;
  background: white;
  transition: border-color 0.15s;
}

.batch-form-input:focus {
  outline: none;
  border-color: #10b981;
  box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15);
}

.batch-form-input.is-invalid {
  border-color: #ef4444;
  background: #fef2f2;
}

.batch-form-select {
  padding: 8px 12px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  font-size: 14px;
  background: white;
  cursor: pointer;
}

.batch-form-select:focus {
  outline: none;
  border-color: #10b981;
  box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15);
}

.batch-form-textarea {
  padding: 8px 12px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  font-size: 14px;
  resize: vertical;
  font-family: inherit;
}

.batch-form-textarea:focus {
  outline: none;
  border-color: #10b981;
  box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15);
}

.batch-price-input {
  display: flex;
  align-items: center;
  gap: 6px;
}

.batch-currency {
  font-size: 14px;
  color: #6b7280;
  font-weight: 500;
  white-space: nowrap;
}

.batch-readonly-value {
  font-size: 14px;
  font-weight: 500;
  color: #374151;
  padding: 8px 0;
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.batch-readonly-hint {
  font-size: 11px;
  color: #9ca3af;
  font-weight: 400;
  font-style: italic;
}

.batch-error {
  background: #fef2f2;
  color: #991b1b;
  padding: 10px 14px;
  border-radius: 6px;
  font-size: 13px;
  border: 1px solid #fecaca;
  margin-top: 4px;
}

.batch-missing {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  color: #d97706;
}

.batch-missing-icon {
  font-size: 14px;
}

.batch-footer-actions {
  display: flex;
  gap: 8px;
  margin-left: auto;
}

/* Autocomplete Lieferant */
.batch-autocomplete-wrapper {
  position: relative;
}

.batch-autocomplete-dropdown {
  position: absolute;
  top: 100%;
  left: 0;
  right: 0;
  background: white;
  border: 1px solid #d1d5db;
  border-top: none;
  border-radius: 0 0 6px 6px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  max-height: 180px;
  overflow-y: auto;
  z-index: 50;
}

.batch-autocomplete-item {
  padding: 8px 12px;
  cursor: pointer;
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 14px;
  transition: background 0.1s;
}

.batch-autocomplete-item:hover {
  background: #f3f4f6;
}

.batch-autocomplete-item.batch-ac-empty {
  color: #9ca3af;
  cursor: default;
  font-style: italic;
}

.batch-autocomplete-item.batch-ac-empty:hover {
  background: transparent;
}

.batch-ac-name {
  color: #111827;
  font-weight: 500;
}

.batch-ac-city {
  color: #9ca3af;
  font-size: 12px;
}

.batch-selected-supplier {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 6px;
  font-size: 13px;
  color: #059669;
  font-weight: 500;
}

.batch-clear-btn {
  background: none;
  border: 1px solid #d1d5db;
  border-radius: 4px;
  color: #9ca3af;
  cursor: pointer;
  font-size: 14px;
  line-height: 1;
  padding: 1px 5px;
  transition: all 0.15s;
}

.batch-clear-btn:hover {
  background: #fef2f2;
  border-color: #fca5a5;
  color: #ef4444;
}

/* + Button neben Suchfeld */
.batch-autocomplete-wrapper {
  display: flex;
  gap: 6px;
  align-items: center;
}

.batch-autocomplete-wrapper .batch-form-input {
  flex: 1;
}

.batch-autocomplete-wrapper .batch-autocomplete-dropdown {
  left: 0;
  right: 40px;
}

.batch-add-inline-btn {
  width: 34px;
  height: 34px;
  border: 1px solid #d1d5db;
  background: white;
  border-radius: 6px;
  font-size: 18px;
  font-weight: 600;
  color: #059669;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  transition: all 0.15s;
}

.batch-add-inline-btn:hover {
  background: #ecfdf5;
  border-color: #10b981;
}

.batch-autocomplete-item.batch-ac-create {
  color: #059669;
  font-weight: 500;
  cursor: pointer;
}

.batch-autocomplete-item.batch-ac-create:hover {
  background: #ecfdf5;
}

.batch-autocomplete-item.batch-ac-create .batch-ac-name {
  color: #059669;
}

.batch-combo-storage-context {
  margin-bottom: 12px;
  padding: 10px 12px;
  border-radius: 8px;
  background: #f0f9ff;
  border: 1px solid #bae6fd;
}

.batch-combo-storage-context-title {
  margin: 0 0 6px;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #0c4a6e;
}

.batch-combo-storage-context-line {
  margin: 0 0 4px;
  font-size: 0.875rem;
  color: #334155;
}

.batch-combo-storage-link {
  margin-left: 0.25rem;
  font-weight: 600;
  color: #0369a1;
  text-decoration: none;
}

.batch-combo-storage-link:hover {
  text-decoration: underline;
}
</style>
