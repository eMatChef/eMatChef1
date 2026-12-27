import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import type { GrossanlassGroup } from '@/api/grossanlassGroups'

const auth = vi.hoisted(() => ({ value: { userId: 'me', currentDepartmentRole: 'u' } }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => auth.value }))

import { useGrossanlassRessortScope } from './useGrossanlassRessortScope'

function group(id: string, parent_id: string | null, me: Record<string, boolean> | null = null) {
  return { id, parent_id, members: me ? [{ user_id: 'me', ...me }] : [] } as unknown as GrossanlassGroup
}

function allowed(groups: GrossanlassGroup[]): string[] {
  const { canPassOnProcurement } = useGrossanlassRessortScope(ref(groups))
  return groups.filter(canPassOnProcurement).map((g) => g.id)
}

describe('canPassOnProcurement', () => {
  it('covers the own can_procure branch including children, not siblings or parents', () => {
    expect(allowed([group('root', null), group('own', 'root', { can_procure: true }), group('child', 'own'), group('other', 'root')])).toEqual(['own', 'child'])
  })

  it('covers led groups and their children, plain membership covers nothing', () => {
    expect(allowed([group('led', null, { is_leader: true }), group('child', 'led')])).toEqual(['led', 'child'])
    expect(allowed([group('plain', null, {})])).toEqual([])
  })
})
