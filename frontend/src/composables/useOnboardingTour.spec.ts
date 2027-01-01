// @vitest-environment jsdom
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, defineComponent, h, nextTick, ref, type App } from 'vue'
import { createMemoryHistory, createRouter, RouterLink, RouterView, type Router } from 'vue-router'

vi.mock('vuetify', () => ({ useDisplay: () => ({ mdAndUp: ref(true) }) }))
vi.mock('@/composables/useDepartmentMemberRole', () => ({
  useDepartmentMemberRole: () => ({ canManageMaterials: ref(true) }),
}))

import { useOnboardingTour } from './useOnboardingTour'

const page = { render: () => null }

let app: App | null = null
let router: Router
let tour: ReturnType<typeof useOnboardingTour>

/** Menü ausserhalb der Seite, Overlay mit Tour-Steuerung: wie in `AppLayout`. */
async function mountAt(path: string) {
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/:departmentId/dep/dashboard', name: 'Dashboard', component: page },
      { path: '/:departmentId/dep/activities', name: 'Activities', component: page },
      { path: '/:departmentId/dep/materials', name: 'Materials', component: page },
      { path: '/:departmentId/dep/help/tours', name: 'HelpTours', component: page },
    ],
  })
  await router.push(path)
  const Overlay = defineComponent({
    setup() {
      tour = useOnboardingTour({ bindTargetSync: true })
      return () => null
    },
  })
  const link = (name: string, to: string) => h(RouterLink, { to, 'data-onboarding': name }, () => name)
  app = createApp({
    render: () => [
      link('nav-activities', '/d1/dep/activities'),
      link('nav-materials', '/d1/dep/materials'),
      link('nav-other-department', '/d2/dep/materials'),
      h(RouterView),
      h(Overlay),
    ],
  })
  app.use(router)
  const host = document.createElement('div')
  document.body.append(host)
  app.mount(host)
  await spotlightReady()
}

async function spotlightReady() {
  await vi.waitFor(() => expect(tour.targetRect.value).not.toBeNull(), { timeout: 3000 })
  // Der Klick-Handler des Schritts folgt kurz nach dem Spotlight
  await new Promise((resolve) => setTimeout(resolve, 50))
}

async function clickNav(name: string) {
  document.querySelector<HTMLElement>(`[data-onboarding="${name}"]`)!.click()
  await new Promise((resolve) => setTimeout(resolve, 50))
  await nextTick()
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.stubGlobal('ResizeObserver', class { observe() {} disconnect() {} })
  vi.spyOn(Element.prototype, 'getBoundingClientRect').mockReturnValue(new DOMRect(10, 100, 200, 40))
})

afterEach(() => {
  app?.unmount()
  app = null
  document.body.innerHTML = ''
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('Tour und Klick im Hauptmenü', () => {
  it('Info-Schritt: der Klick öffnet die Seite und die Tour läuft dort weiter', async () => {
    await mountAt('/d1/dep/dashboard?onboardingTour=profile-overview&onboardingTourStep=3')
    await clickNav('nav-activities')

    expect(router.currentRoute.value.name).toBe('Activities')
    expect(tour.activeStep.value?.id).toBe('3')

    await tour.next()
    expect(router.currentRoute.value.name).toBe('Activities')
    expect(tour.activeStep.value?.id).toBe('4')
  })

  it('Klick-Schritt: schaltet auf den nächsten Schritt', async () => {
    await mountAt('/d1/dep/materials?onboardingTour=material-create&onboardingTourStep=1')
    await clickNav('nav-materials')

    expect(router.currentRoute.value.name).toBe('Materials')
    expect(tour.activeStep.value?.id).toBe('2')
  })

  it('nach «Tour beenden» holt eine Navigation die Tour nicht zurück', async () => {
    await mountAt('/d1/dep/dashboard?onboardingTour=profile-overview&onboardingTourStep=3')
    document.querySelector<HTMLElement>('[data-onboarding="nav-activities"]')!.click()
    tour.abortTour()
    await new Promise((resolve) => setTimeout(resolve, 50))
    await router.push('/d1/dep/materials')

    expect(tour.isActive.value).toBe(false)
  })

  it('ein Link ausserhalb des Spotlights nimmt die Tour nicht mit', async () => {
    await mountAt('/d1/dep/dashboard?onboardingTour=profile-overview&onboardingTourStep=3')
    await clickNav('nav-other-department')

    expect(tour.isActive.value).toBe(false)
  })
})
