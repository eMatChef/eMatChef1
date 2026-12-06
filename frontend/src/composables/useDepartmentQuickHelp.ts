import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { departmentHelpTopicForRoute } from '@/config/helpPages'

/** Modal-Zustand ist modulweit: Hilfe-Button (useHelpShortcut) und Modal (AppLayout) teilen ihn. */
const modalOpen = ref(false)

/**
 * Schnellhilfe (Stufe 1) für Department- und Profilseiten. Im Grossanlass übernimmt `useGrossanlassHelp`;
 * dort ist die Department-Schnellhilfe bewusst aus, damit nie zwei Hilfen zur selben Seite erscheinen.
 */
export function useDepartmentQuickHelp() {
  const route = useRoute()
  const topicId = computed(() => departmentHelpTopicForRoute(route.name))

  function open(): void {
    if (topicId.value) modalOpen.value = true
  }

  function close(): void {
    modalOpen.value = false
  }

  return { topicId, modalOpen, open, close }
}
