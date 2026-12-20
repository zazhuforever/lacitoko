import { qs } from './api'
import { ymd } from './format'

export const PERIODS: [string, string][] = [
  ['today', 'Hari ini'], ['yesterday', 'Kemarin'], ['this_week', 'Minggu ini'], ['this_month', 'Bulan ini'],
  ['last_month', 'Bulan lalu'], ['last_7', '7 hari terakhir'], ['last_30', '30 hari terakhir'], ['custom', 'Rentang khusus'],
]
export interface PeriodState { period: string; from: string; to: string }
export const newPeriod = (period = 'today'): PeriodState => ({ period, from: ymd(new Date()), to: ymd(new Date()) })
export const periodValid = (p: PeriodState): boolean => p.period !== 'custom' || (!!p.from && !!p.to && p.from <= p.to)
export const periodQuery = (p: PeriodState): string => (p.period === 'custom' ? qs({ from: p.from, to: p.to }) : qs({ period: p.period }))
