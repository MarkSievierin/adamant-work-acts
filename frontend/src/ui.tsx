import { useState, type ReactNode } from 'react'
import { api, type Refusal } from './api/client'
import type { EstimateLine } from './api/types'
import { asksAboutSeparateWork, withConsent, type VolumeBody } from './requests'
import { useLists, useStore } from './store'

export function Tag({ tone = '', children }: { tone?: string | undefined; children: ReactNode }) {
  return <span className={`tag ${tone}`}>{children}</span>
}

/** Asked in the place where the engineer clicked. */
export function Question({ text, yes, onYes, onNo }: { text: string; yes: string; onYes: () => void; onNo: () => void }) {
  return (
    <div className="notice" role="alert">
      <p>{text}</p>
      <div className="row">
        <button type="button" className="primary" onClick={onYes}>
          {yes}
        </button>
        <button type="button" onClick={onNo}>
          Ні
        </button>
      </div>
    </div>
  )
}

export function RefusalText({ refusal }: { refusal: Refusal | null }) {
  return (
    refusal && (
      <p className="refusal" role="alert">
        {refusal.message}
      </p>
    )
  )
}

/** One action of a row with its refusal. */
export function useAction() {
  const { run } = useStore()
  const [refused, setRefused] = useState<{ refusal: Refusal; version: number } | null>(null)

  async function start<Answer>(action: () => Promise<Answer>): Promise<{ answer: Answer } | null> {
    setRefused(null)
    const result = await run(action)
    if (result && 'refusal' in result) {
      setRefused(result)
      return null
    }
    return result
  }

  return { start, refusal: refused?.refusal ?? null, version: refused?.version, forget: () => setRefused(null) }
}

interface VolumeRequest {
  method: 'POST' | 'PATCH'
  path: string
  body: VolumeBody
}

/** Confirms or changes volume. When the server asks for a consent, the same request is kept to be repeated with it. */
export function useVolumeAction() {
  const { start, refusal, version, forget } = useAction()
  const lists = useLists()
  const [request, setRequest] = useState<VolumeRequest | null>(null)
  const next = request && refusal && withConsent(request.body, refusal)

  async function send(method: VolumeRequest['method'], path: string, body: VolumeBody): Promise<boolean> {
    setRequest({ method, path, body })
    return null !== (await start(() => api(method, path, body)))
  }

  return {
    send,
    /** The question was about another line or quantity. */
    forget,
    // After another decision the row can show another line, and the excess can be about other work.
    question: next && version === lists.version && {
      text: refusal.message,
      yes: asksAboutSeparateWork(refusal) ? 'Так, це окрема робота' : 'Так, понад кошторис',
      agree: () => send(request.method, request.path, next),
    },
    refusal: next ? null : refusal,
  }
}

export function LineSelect({ lines, value, onChange }: { lines: EstimateLine[]; value: number | null; onChange: (lineId: number | undefined) => void }) {
  return (
    <select aria-label="Рядок кошторису" value={value ?? ''} onChange={(event) => onChange(event.target.value === '' ? undefined : Number(event.target.value))}>
      {value === null && <option value="">Оберіть рядок кошторису</option>}
      {lines.map((line) => (
        <option key={line.id} value={line.id}>
          {line.line_no}. {line.name} ({line.unit})
        </option>
      ))}
    </select>
  )
}

export function QtyInput({ label = 'Кількість', value, refused = false, onChange }: { label?: string; value: string; refused?: boolean; onChange: (value: string) => void }) {
  return <input className="num" inputMode="decimal" aria-label={label} aria-invalid={refused} value={value} onChange={(event) => onChange(event.target.value)} />
}
