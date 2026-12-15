<template>
  <div class="page-ed">
    <header class="page-ed-head">
      <h1>{{ t('components.siteEditors.landing.title') }}</h1>
      <p v-if="updatedAt" class="meta">{{ t('components.siteEditors.lastSaved') }}: {{ formatDe(updatedAt) }}</p>
    </header>
    <p class="meta">{{ t('components.siteEditors.landing.germanOnlyHint') }}</p>
    <p v-if="error" class="error">{{ error }}</p>
    <p v-if="savedInfo" class="meta">{{ savedInfo }}</p>

    <section class="ed-section">
      <h2 class="h2">{{ t('components.siteEditors.landing.heroSection') }}</h2>
      <label class="lbl" for="landing-kicker">{{ t('components.siteEditors.landing.kickerLabel') }}</label>
      <input id="landing-kicker" v-model="texts.kicker" type="text" class="inp" :disabled="saving" />
      <label class="lbl" for="landing-hero-title">{{ t('components.siteEditors.landing.heroTitleLabel') }}</label>
      <input id="landing-hero-title" v-model="texts.heroTitle" type="text" class="inp" :disabled="saving" />
      <label class="lbl" for="landing-hero-sub">{{ t('components.siteEditors.landing.heroSubtitleLabel') }}</label>
      <textarea id="landing-hero-sub" v-model="texts.heroSubtitle" class="inp inp-area" rows="3" :disabled="saving" />
      <label class="lbl" for="landing-primary-cta">{{ t('components.siteEditors.landing.primaryCtaLabel') }}</label>
      <input id="landing-primary-cta" v-model="texts.primaryCta" type="text" class="inp" :disabled="saving" />
      <label class="lbl" for="landing-secondary-cta">{{ t('components.siteEditors.landing.secondaryCtaLabel') }}</label>
      <input id="landing-secondary-cta" v-model="texts.secondaryCta" type="text" class="inp" :disabled="saving" />
      <label class="lbl" for="landing-secondary-path">{{ t('components.siteEditors.landing.secondaryCtaPathLabel') }}</label>
      <input
        id="landing-secondary-path"
        v-model="settings.secondaryCtaPath"
        type="text"
        class="inp"
        placeholder="/faq"
        :disabled="saving"
      />
    </section>

    <section class="ed-section">
      <h2 class="h2">{{ t('components.siteEditors.landing.introSection') }}</h2>
      <label class="lbl" for="landing-intro-title">{{ t('components.siteEditors.landing.introTitleLabel') }}</label>
      <input id="landing-intro-title" v-model="texts['intro.title']" type="text" class="inp" :disabled="saving" />
      <label class="lbl" for="landing-intro-p1">{{ t('components.siteEditors.landing.introParagraph1Label') }}</label>
      <textarea id="landing-intro-p1" v-model="texts['intro.p1']" class="inp inp-area" rows="4" :disabled="saving" />
      <label class="lbl" for="landing-intro-p2">{{ t('components.siteEditors.landing.introParagraph2Label') }}</label>
      <textarea id="landing-intro-p2" v-model="texts['intro.p2']" class="inp inp-area" rows="4" :disabled="saving" />
    </section>

    <section v-for="block in LANDING_CARD_BLOCKS" :key="block" class="ed-section">
      <div class="block-head">
        <h2 class="h2">{{ t(`components.siteEditors.landing.${block}Section`) }}</h2>
        <button type="button" class="btn btn-secondary btn-sm" :disabled="saving" @click="addCard(block)">
          {{ t('components.siteEditors.landing.addFeature') }}
        </button>
      </div>
      <p v-if="block === 'audiences'" class="meta">{{ t('components.siteEditors.landing.audiencesHint') }}</p>
      <label class="lbl" :for="`landing-${block}-title`">{{ t('components.siteEditors.landing.featuresTitleLabel') }}</label>
      <input :id="`landing-${block}-title`" v-model="texts[`${block}.title`]" type="text" class="inp" :disabled="saving" />

      <div v-for="id in cards[block]" :key="id" class="feature-item">
        <label class="lbl" :for="`landing-${block}-${id}-icon`">{{ t('components.siteEditors.landing.featureIconLabel') }}</label>
        <input
          :id="`landing-${block}-${id}-icon`"
          v-model="settings.icons[`${block}.${id}`]"
          type="text"
          class="inp inp-icon"
          maxlength="48"
          placeholder="mdi-clipboard-check-outline"
          :disabled="saving"
        />
        <label class="lbl" :for="`landing-${block}-${id}-title`">{{ t('components.siteEditors.landing.featureTitleLabel') }}</label>
        <input
          :id="`landing-${block}-${id}-title`"
          v-model="texts[`${block}.items.${id}.title`]"
          type="text"
          class="inp"
          :disabled="saving"
        />
        <label class="lbl" :for="`landing-${block}-${id}-text`">{{ t('components.siteEditors.landing.featureTextLabel') }}</label>
        <textarea
          :id="`landing-${block}-${id}-text`"
          v-model="texts[`${block}.items.${id}.text`]"
          class="inp inp-area"
          rows="2"
          :disabled="saving"
        />
        <button type="button" class="btn-remove" :disabled="saving" @click="removeCard(block, id)">
          {{ t('components.siteEditors.landing.removeFeature') }}
        </button>
      </div>
    </section>

    <section class="ed-section">
      <h2 class="h2">{{ t('components.siteEditors.landing.ctaSection') }}</h2>
      <label class="lbl" for="landing-cta-sr">{{ t('components.siteEditors.landing.ctaTitleSrOnlyLabel') }}</label>
      <input id="landing-cta-sr" v-model="texts['cta.titleSrOnly']" type="text" class="inp" :disabled="saving" />
      <label class="lbl" for="landing-cta-text">{{ t('components.siteEditors.landing.ctaTextLabel') }}</label>
      <textarea id="landing-cta-text" v-model="texts['cta.text']" class="inp inp-area" rows="2" :disabled="saving" />
    </section>

    <div class="actions">
      <button type="button" class="btn btn-primary" :disabled="saving" @click="save">
        {{ saving ? t('components.siteEditors.saving') : t('common.save') }}
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSiteContentStore } from '@/stores/siteContent'
import { getAdminSitePage, putAdminSitePage } from '@/api/sitePages'
import { saveHelpTextEdits } from '@/api/helpTexts'
import { applyHelpTextEdits, currentHelpText, helpSectionIds, loadHelpTextEdits } from '@/composables/useHelpTextEdits'
import { shippedHelpText } from '@/utils/helpTextOverlay'
import {
  LANDING_CARD_BLOCKS,
  type LandingCardBlock,
  type LandingSettings,
  landingCardsKey,
  landingKey,
  nextLandingCardId,
  normalizeLandingSettings,
} from '@/utils/publicLanding'

/** Texte ohne Karten, Schlüssel unter `public.landing`. */
const SIMPLE_KEYS = [
  'kicker',
  'heroTitle',
  'heroSubtitle',
  'primaryCta',
  'secondaryCta',
  'intro.title',
  'intro.p1',
  'intro.p2',
  'features.title',
  'audiences.title',
  'cta.titleSrOnly',
  'cta.text',
]

const siteContent = useSiteContentStore()
const { t } = useI18n()
const texts = reactive<Record<string, string>>({})
const cards = reactive<Record<LandingCardBlock, string[]>>({ features: [], audiences: [] })
const removed = ref<string[]>([])
const settings = reactive<LandingSettings>({ secondaryCtaPath: '/faq', icons: {} })
const updatedAt = ref<string | null>(null)
const error = ref<string | null>(null)
const savedInfo = ref<string | null>(null)
const saving = ref(false)

function formatDe(iso: string): string {
  try {
    return new Intl.DateTimeFormat('de-CH', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso))
  } catch {
    return iso
  }
}

const cardKeys = (block: LandingCardBlock, id: string) => [`${block}.items.${id}.title`, `${block}.items.${id}.text`]

function readTexts() {
  for (const key of Object.keys(texts)) delete texts[key]
  for (const key of SIMPLE_KEYS) texts[key] = currentHelpText('app', landingKey(key))
  for (const block of LANDING_CARD_BLOCKS) {
    cards[block] = helpSectionIds(landingCardsKey(block), 'title')
    for (const id of cards[block]) for (const key of cardKeys(block, id)) texts[key] = currentHelpText('app', landingKey(key))
  }
  removed.value = []
}

async function load() {
  error.value = null
  try {
    const [data] = await Promise.all([getAdminSitePage('landing'), loadHelpTextEdits()])
    Object.assign(settings, normalizeLandingSettings(data.content as Record<string, unknown>))
    updatedAt.value = data.updatedAt
    readTexts()
  } catch (e) {
    error.value = e instanceof Error ? e.message : t('components.siteEditors.loadFailed')
  }
}

function addCard(block: LandingCardBlock) {
  const id = nextLandingCardId(block, [...cards[block], ...removed.value.map((key) => key.split('.')[2] ?? '')])
  cards[block].push(id)
  for (const key of cardKeys(block, id)) texts[key] = ''
}

function removeCard(block: LandingCardBlock, id: string) {
  cards[block] = cards[block].filter((other) => other !== id)
  delete settings.icons[`${block}.${id}`]
  for (const key of cardKeys(block, id)) {
    delete texts[key]
    removed.value.push(key)
  }
}

async function save() {
  error.value = null
  savedInfo.value = null
  saving.value = true
  try {
    // Entfernte Karten = leere Texte; die Sync-PR löscht sie dann aus de.json.
    const wanted = { ...Object.fromEntries(removed.value.map((key) => [key, ''])), ...texts }
    const changes = Object.entries(wanted)
      .map(([key, value]) => ({ file: 'app' as const, key: landingKey(key), value: value.trim() }))
      .filter((change) => change.value !== currentHelpText('app', change.key))
      .map((change) => ({ ...change, base: shippedHelpText('app', change.key) }))
    if (changes.length) applyHelpTextEdits((await saveHelpTextEdits(changes)).edits)
    const data = await putAdminSitePage('landing', { secondaryCtaPath: settings.secondaryCtaPath, icons: settings.icons })
    updatedAt.value = data.updatedAt
    readTexts()
    void siteContent.refresh()
    savedInfo.value = t('components.siteEditors.landing.savedInfo', { count: changes.length })
  } catch (e) {
    const message = (e as { response?: { data?: { error?: string } } }).response?.data?.error
    error.value = message ?? (e instanceof Error ? e.message : t('components.siteEditors.saveFailed'))
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  void load()
})
</script>

<style scoped>
.page-ed {
  max-width: 52rem;
}

.page-ed-head h1 {
  font-size: 1.35rem;
  margin: 0 0 0.25rem;
}

.meta {
  font-size: 0.85rem;
  color: #64748b;
  margin: 0 0 1rem;
}

.error {
  color: #b91c1c;
  margin-bottom: 0.75rem;
}

.locale-tabs {
  display: inline-flex;
  gap: 0.35rem;
  padding: 0.2rem;
  border: 1px solid #e2e8f0;
  border-radius: 999px;
  background: #f8fafc;
  margin-bottom: 0.75rem;
}

.locale-tab {
  border: none;
  border-radius: 999px;
  background: transparent;
  color: #475569;
  font-size: 0.78rem;
  font-weight: 700;
  letter-spacing: 0.03em;
  padding: 0.28rem 0.62rem;
  cursor: pointer;
}

.locale-tab.active {
  background: #0f172a;
  color: #fff;
}

.ed-section {
  margin-top: 1.5rem;
  padding-top: 1.25rem;
  border-top: 1px solid #e2e8f0;
}

.ed-section:first-of-type {
  border-top: none;
  padding-top: 0;
  margin-top: 0.5rem;
}

.lbl {
  display: block;
  font-size: 0.85rem;
  font-weight: 600;
  color: #334155;
  margin: 0.75rem 0 0.35rem;
}

.inp {
  width: 100%;
  max-width: 40rem;
  padding: 0.5rem 0.65rem;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  font-size: 0.95rem;
  font-family: inherit;
}

.inp-area {
  resize: vertical;
  min-height: 4rem;
}

.inp-icon {
  max-width: 6rem;
  font-size: 1.25rem;
  text-align: center;
}

.block-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 0.25rem;
}

.h2 {
  font-size: 1.1rem;
  margin: 0;
}

.btn-sm {
  padding: 0.4rem 0.75rem;
  font-size: 0.85rem;
}

.feature-item {
  margin-top: 1rem;
  padding: 1rem;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  background: #fafafa;
}

.btn-remove {
  margin-top: 0.75rem;
  padding: 0.35rem 0.65rem;
  font-size: 0.85rem;
  border: none;
  background: transparent;
  color: #b91c1c;
  cursor: pointer;
  font-weight: 600;
}

.btn-remove:hover {
  text-decoration: underline;
}

.actions {
  margin-top: 1.5rem;
}
</style>
