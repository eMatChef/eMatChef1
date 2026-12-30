import type { InjectionKey, Ref } from 'vue'

/** `edit` = Bleistift, `save` = Diskette, `close` = X (alles gespeichert). */
export type AutoSaveInlineAction = 'edit' | 'save' | 'close'

/** Was eine Karte von jedem ihrer Felder wissen muss. */
export type AutoSaveInlineField = {
  isDirty: Ref<boolean>
  isSaving: Ref<boolean>
  hasValue: Ref<boolean>
  /** Speichert eine offene Eingabe; `false`, wenn danach noch etwas offen ist. */
  flush: () => Promise<boolean>
}

export type AutoSaveInlineScopeContext = {
  isEditing: Ref<boolean>
  register: (field: AutoSaveInlineField) => () => void
  markSaved: () => void
}

/** Bereitgestellt von AutoSaveInlineScope: Felder darin zeigen zuerst nur den Wert. */
export const autoSaveInlineScopeKey: InjectionKey<AutoSaveInlineScopeContext> = Symbol('autoSaveInlineScope')
