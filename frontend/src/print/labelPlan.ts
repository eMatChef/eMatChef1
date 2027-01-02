import type { PrintEntity } from '@/print/labelStyles'

export const LABEL_MARKINGS = ['qr', 'barcode'] as const
export type LabelMarking = (typeof LABEL_MARKINGS)[number]
/** Wie viele Etiketten jeder Art ein Objekt bekommt; alle tragen denselben Code. */
export type LabelPlan = Record<LabelMarking, number>

export const MAX_LABEL_COPIES = 20
export const LABEL_PLANS = {
  qr: { qr: 1, barcode: 0 },
  barcode: { qr: 0, barcode: 1 },
  set: { qr: 2, barcode: 2 },
} satisfies Record<string, LabelPlan>
export type LabelPlanName = keyof typeof LABEL_PLANS

/** Kiste: Set für alle vier Seiten. Regal und Fach: flaches Etikett mit Barcode. Alles andere: QR wie bisher. */
export const suggestedPlan = (entity?: PrintEntity): LabelPlanName => (entity === 'crate' ? 'set' : entity === 'shelf' ? 'barcode' : 'qr')

export function planName(plans: LabelPlan[]): LabelPlanName | null {
  const names = plans.map((plan) => (plan.qr && plan.barcode ? 'set' : plan.barcode ? 'barcode' : 'qr'))
  return names.length && names.every((name) => name === names[0]) ? names[0]! : null
}

/** Ein Eintrag je Etikett; die Etiketten eines Objekts folgen aufeinander. */
export function expandPlan(plans: LabelPlan[], markings: readonly LabelMarking[]): { index: number; marking: LabelMarking }[] {
  return plans.flatMap((plan, index) => markings.flatMap((marking) => Array.from({ length: plan[marking] }, () => ({ index, marking }))))
}
