// What exactly is sent when the engineer presses a button. A mistake here costs money, so it is apart from the components.

import type { Refusal } from './api/client'
import type { EstimateLine } from './api/types'

export interface VolumeBody {
  line_id?: number
  qty?: string
  acknowledged_excess?: string
  separate_work?: boolean
}

export interface ActBody {
  date_from: string
  date_to: string
  lines: { line_id: number; qty: string }[]
}

/** "35,5" is the usual way to write it here, and the server reads only "35.5". Everything else is checked by the server. */
export function decimalInput(text: string): string {
  return text.trim().replace(',', '.')
}

/**
 * Always the line and the quantity that the engineer sees. Only what the proposal does not have is left out.
 * A cleared quantity is sent as "": without the field the server would take the quantity of the model.
 */
export function volumeBody(shown: { lineId: number | null; qty: string | null }, changed: { lineId?: number | undefined; qty?: string | undefined }): VolumeBody {
  const lineId = changed.lineId ?? shown.lineId
  const qty = changed.qty === undefined ? shown.qty : decimalInput(changed.qty)

  return {
    ...(lineId === null ? {} : { line_id: lineId }),
    ...(qty === null ? {} : { qty }),
  }
}

/** The work may be counted already: from a forward or its original, or on the line of a question. */
export function asksAboutSeparateWork(refusal: Refusal): boolean {
  return refusal.code === 'forward_counted' || refusal.code === 'line_counted'
}

/**
 * The same request with the consent that the server asks for, or null when the refusal is not a question.
 * Earlier consents stay: the server can ask two questions in a row.
 */
export function withConsent(body: VolumeBody, refusal: Refusal): VolumeBody | null {
  if (refusal.code === 'over_estimate') return { ...body, acknowledged_excess: String(refusal.details.over_by) }
  if (asksAboutSeparateWork(refusal)) return { ...body, separate_work: true }

  return null
}

export function extraBody(form: { description: string; unit: string; qty: string; note: string }): object {
  return {
    description: form.description,
    unit: form.unit,
    qty: decimalInput(form.qty),
    ...(form.note.trim() === '' ? {} : { note: form.note }),
  }
}

export function newWorkBody(form: { lineId: number | null; extra: boolean; description: string; unit: string; qty: string }): object {
  const qty = decimalInput(form.qty)
  if (!form.extra) return form.lineId === null ? { qty } : { line_id: form.lineId, qty }

  return { description: form.description, ...(form.unit.trim() === '' ? {} : { unit: form.unit }), qty }
}

export function linesToTake(lines: EstimateLine[]): EstimateLine[] {
  return lines.filter((line) => line.available !== '0')
}

/** @param taken only what the engineer has changed, by the id of the line */
export function actBody(dateFrom: string, dateTo: string, lines: EstimateLine[], taken: Record<number, string>): ActBody {
  return {
    date_from: dateFrom,
    date_to: dateTo,
    lines: linesToTake(lines)
      .map((line) => ({ line_id: line.id, qty: decimalInput(taken[line.id] ?? line.available) }))
      .filter((line) => line.qty !== ''),
  }
}

/** The server names either the number of the line or the place in the request, and lines that take nothing are not sent. */
export function refusedLineId(refusal: Refusal, body: ActBody, lines: EstimateLine[]): number | null {
  const { line_no: lineNo, fields } = refusal.details
  if (typeof lineNo === 'number') return lines.find((line) => line.line_no === lineNo)?.id ?? null

  for (const field of Array.isArray(fields) ? fields : []) {
    const place = /^lines\[(\d+)\]/.exec(String(field))?.[1]
    if (place !== undefined) return body.lines[Number(place)]?.line_id ?? null
  }

  return null
}
