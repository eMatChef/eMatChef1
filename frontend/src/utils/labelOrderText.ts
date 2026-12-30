import type { BatchSticker } from '@/api/materials'

/** «ET-2026-…, Angenommen, 30.12.2026» */
export const labelOrderText = (order: NonNullable<BatchSticker['order']>, t: (key: string) => string): string =>
  [order.number, t(`labelShop.status.${order.status}`), new Date(order.created_at).toLocaleDateString('de-CH')].join(', ')
