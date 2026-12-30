import type { InjectionKey, Ref } from 'vue'

/** `edit` = Bleistift, `save` = Diskette, `close` = X (alles gespeichert). */
export type AutoSaveInlineAction = 'edit' | 'save' | 'close'

export type AutoSaveInlineScopeContext = {
  showEmpty: Ref<boolean>
  disabled: Ref<boolean>
}

/** Bereitgestellt von AutoSaveInlineScope: Felder darin zeigen zuerst nur den Wert. */
export const autoSaveInlineScopeKey: InjectionKey<AutoSaveInlineScopeContext> = Symbol('autoSaveInlineScope')
