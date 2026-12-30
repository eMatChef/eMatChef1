// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, ref, type App } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ products: [] as unknown[] }))
vi.mock('@/api/labelShop', () => ({ getLabelCart: async () => ({ products: mocks.products }), MAX_NAMED_COPIES: 20 }))
vi.mock('@/print/labelTemplates', () => ({ suggestedLabel: () => ({ product_id: 'p', copies: 1 }) }))
vi.mock('@/components/labels/LabelChoiceFields.vue', async () => ({ __esModule: true, default: (await import('vue')).defineComponent({ render: () => (h('i', { class: 'choice' })) }) }))
vi.mock('@/composables/useDepartmentPermissions', () => ({ DepartmentPermission: { SUPPLIER_SHOP_USE: 'x' }, useDepartmentPermissions: () => ({ can: () => true }) }))

import LabelWishField, { emptyLabelWish } from './LabelWishField.vue'

let app: App | undefined
afterEach(() => app?.unmount())

async function mount(products: unknown[]) {
  mocks.products = products
  const wish = ref(emptyLabelWish())
  const el = document.createElement('div')
  app = createApp({ render: () => h(LabelWishField, { departmentId: 'd', objectKind: 'small', canScan: false, modelValue: wish.value, 'onUpdate:modelValue': (value: typeof wish.value) => { wish.value = value } }) })
    .use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await new Promise((resolve) => setTimeout(resolve, 0))
  return { el, wish }
}

describe('Welches Etikett?', () => {
  it('bietet «Selbst drucken und später bestellen» mit Vorlage an, wenn es ein Angebot gibt', async () => {
    const { el, wish } = await mount([{ id: 'p' }])
    const both = el.querySelector<HTMLInputElement>('input[value="both"]')!
    both.dispatchEvent(new Event('change'))
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(wish.value).toMatchObject({ kind: 'both', product_id: 'p', copies: 1 })
    expect(el.querySelector('.choice')).not.toBeNull()
  })

  it('zeigt ohne Angebot nur, was ohne Shop geht', async () => {
    const { el } = await mount([])
    expect([...el.querySelectorAll('input')].map((input) => input.value)).toEqual(['self', 'none'])
  })
})
