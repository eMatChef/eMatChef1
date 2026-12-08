// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import de from '@/locales/de.json'
import { applyHelpTextEdits, gaFaqIds, helpPointIds } from './useHelpTextEdits'

describe('help sections', () => {
  it('adds and removes points and questions from edits', () => {
    applyHelpTextEdits([
      { file: 'app', key: 'help.quick.topics.dashboard.p10', value: 'Zehn', accepted: [''] },
      { file: 'app', key: 'help.quick.topics.dashboard.p2', value: '', accepted: [de.help.quick.topics.dashboard.p2] },
      { file: 'app', key: 'grossanlass.help.topics.overview.faq.fneu.q', value: 'Neu?', accepted: [''] },
      { file: 'app', key: 'grossanlass.help.topics.overview.faq.roles.q', value: '', accepted: [de.grossanlass.help.topics.overview.faq.roles.q] },
    ])
    expect(helpPointIds('dashboard')).toEqual(['p1', 'p3', 'p10'])
    expect(gaFaqIds('overview')).toEqual(['setupRelease', 'fneu'])
    applyHelpTextEdits([])
    expect(helpPointIds('dashboard')).toEqual(['p1', 'p2', 'p3'])
  })
})
