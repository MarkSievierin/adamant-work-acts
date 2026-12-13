import { useState, type ReactNode } from 'react'
import { api } from '../api/client'
import type { Proposal } from '../api/types'
import { extraBody, volumeBody } from '../requests'
import { useLists } from '../store'
import { LineSelect, QtyInput, Question, RefusalText, Tag, useAction, useVolumeAction } from '../ui'

/** Null in the place of a mode means the usual one. */
type Mode = 'view' | 'volume' | 'extra' | 'reject'

/** The cells of one proposal: the work, the quantity and the decision. */
export function ProposalRow({ proposal }: { proposal: Proposal }) {
  const { estimate, extraWorks } = useLists()
  // A form belongs to the state in which it was opened: after a decision it closes by itself.
  const state = `${proposal.status} ${proposal.volume?.confirmed_work_id ?? ''}`
  const [opened, setOpened] = useState<{ mode: Mode; state: string } | null>(null)
  const [changed, setChanged] = useState<{ lineId?: number | undefined; qty?: string | undefined }>({})
  const volumeAction = useVolumeAction()
  const action = useAction()

  const pending = proposal.status === 'pending'
  const volume = proposal.volume
  // A question cannot be confirmed as it is, so its form is open from the start.
  const mode: Mode = opened?.state === state ? opened.mode : pending && proposal.kind === 'question' ? 'volume' : 'view'

  const open = (next: Mode | null) => {
    setOpened(next && { mode: next, state })
    setChanged({})
    volumeAction.forget()
    action.forget()
  }
  const change = (next: typeof changed) => {
    setChanged({ ...changed, ...next })
    volumeAction.forget()
  }

  const extraWork = extraWorks.find(({ id }) => id === proposal.extra_work_id)
  const shown = volume ? { lineId: volume.line_id, qty: volume.qty } : { lineId: proposal.confirm_line_id, qty: proposal.qty }
  const sendVolume = () => {
    const body = volumeBody(shown, changed)
    return volume
      ? volumeAction.send('PATCH', `/confirmed-works/${volume.confirmed_work_id}`, body)
      : volumeAction.send('POST', `/proposals/${proposal.id}/confirm`, body)
  }
  const decide = (path: string, body?: object) => action.start(() => api('POST', `/proposals/${proposal.id}/${path}`, body))

  if (proposal.kind === 'none') {
    return (
      <>
        <td>{proposal.reason}</td>
        <td className="num">—</td>
        <td>
          <Tag>Робіт немає</Tag>
        </td>
      </>
    )
  }

  const lineId = mode === 'volume' ? (changed.lineId ?? shown.lineId) : (shown.lineId ?? proposal.line_id)
  const line = extraWork ? undefined : estimate.lines.find(({ id }) => id === lineId)
  const unit = line?.unit ?? proposal.unit ?? ''
  // The server compares only with the line that it knows, and the engineer has chosen another one.
  const chosen = mode === 'volume' && changed.lineId !== undefined
  const unitDiffers = chosen ? proposal.unit !== null && proposal.unit !== unit : proposal.unit_differs
  const description = extraWork?.description ?? proposal.description
  const question = volumeAction.question
  const withoutVolume = proposal.status === 'rejected' || (proposal.status === 'confirmed' && !volume)

  return (
    <>
      <td>
        {proposal.kind === 'question' && (
          <p>
            <Tag tone={pending ? 'wait' : ''}>{proposal.description}</Tag>
          </p>
        )}
        {mode === 'volume' ? (
          <LineSelect lines={estimate.lines} value={lineId} onChange={(chosen) => change({ lineId: chosen })} />
        ) : (
          line && `${line.line_no}. ${line.name}`
        )}
        {(proposal.kind !== 'question' || extraWork) && description && <p>{description}</p>}
        {unitDiffers && (
          <p>
            <Tag tone="wait">
              У повідомленні «{proposal.unit}», а рядок рахується в «{unit}»
            </Tag>
          </p>
        )}
        <Marks proposal={proposal} />

        {mode === 'extra' && <ExtraForm proposal={proposal} onSend={(body) => void decide('accept-extra', body)} onClose={() => open(null)} />}
        {mode === 'reject' && (
          <Question
            text="Відхилити остаточно? Цю пропозицію вже не можна буде підтвердити, роботу можна буде лише додати вручну."
            yes="Так, відхилити"
            onYes={() => void decide('reject')}
            onNo={() => open(null)}
          />
        )}
        {question && <Question text={question.text} yes={question.yes} onYes={() => void question.agree()} onNo={volumeAction.forget} />}
        <RefusalText refusal={volumeAction.refusal} />
        <RefusalText refusal={action.refusal} />
      </td>
      <td className="num">
        {mode === 'volume' ? (
          <>
            <QtyInput value={changed.qty ?? shown.qty ?? ''} onChange={(qty) => change({ qty })} /> {unit}
          </>
        ) : extraWork ? (
          `${extraWork.qty} ${extraWork.unit}`
        ) : shown.qty === null ? (
          '—'
        ) : withoutVolume ? (
          <s>
            {shown.qty} {unit}
          </s>
        ) : (
          `${shown.qty} ${unit}`
        )}
      </td>
      <td>
        <Decision
          proposal={proposal}
          mode={mode}
          open={open}
          close={() => open(null)}
          onConfirm={() => void sendVolume()}
          onAgree={() => void decide('agree-duplicate')}
        />
      </td>
    </>
  )
}

/** Everything that the engineer has to know before a decision. */
function Marks({ proposal }: { proposal: Proposal }) {
  const { estimate, proposals, corrections } = useLists()
  const { related, volume } = proposal
  const original = related && proposals.get(related.id)
  const correction = corrections.get(proposal.id)
  const lineOf = (id: number | null) => estimate.lines.find((line) => line.id === id)
  const work = (lineId: number | null, qty: string | null, text: string | null = null, unit: string | null = null) => {
    const line = lineOf(lineId)
    const name = line ? `${line.line_no}. ${line.name}` : text
    return [name, qty && `${qty} ${line?.unit ?? unit ?? ''}`].filter(Boolean).join(', ')
  }
  const unit = lineOf(volume?.line_id ?? null)?.unit
  const wasCorrected = volume && proposal.kind !== 'question' && (volume.qty !== proposal.qty || volume.line_id !== proposal.line_id) && (proposal.qty !== null || proposal.line_id !== null)

  return (
    <>
      {proposal.approximate && (
        <p>
          <Tag tone="wait">Приблизна кількість</Tag>
        </p>
      )}
      {volume?.over_estimate_qty && (
        <p>
          <Tag tone="wait">
            Підтверджено понад кошторис на {volume.over_estimate_qty} {unit}
          </Tag>
        </p>
      )}
      {related && (
        <p>
          {proposal.kind === 'duplicate' ? 'Дубль' : proposal.kind === 'correction' ? 'Виправлення до' : 'Стосується'} {related.external_id}
          {original && `: ${work(original.line_id, original.qty, original.description, original.unit)}`}
        </p>
      )}
      {correction && (
        <small>
          Виправлено у {correction.message.external_id}: {work(correction.proposal.volume?.line_id ?? null, correction.proposal.volume?.qty ?? null)}
        </small>
      )}
      {wasCorrected && <small>Запропоновано було: {work(proposal.line_id, proposal.qty, null, proposal.unit)}</small>}
      {proposal.source === 'engineer' && <small>Додано вручну</small>}
      {proposal.source === 'model' && proposal.reason && <small>Модель: {proposal.reason}</small>}
    </>
  )
}

interface DecisionProps {
  proposal: Proposal
  mode: Mode
  open: (mode: Mode) => void
  close: () => void
  onConfirm: () => void
  onAgree: () => void
}

/** The buttons depend on the kind and on the decision. Whether an action is possible is decided by the server. */
function Decision({ proposal, mode, open, close, onConfirm, onAgree }: DecisionProps) {
  const reject = (
    <button type="button" className="red" onClick={() => open('reject')}>
      Відхилити
    </button>
  )
  const extra = (
    <button type="button" onClick={() => open('extra')}>
      Додаткова робота
    </button>
  )
  const closeForm = (
    <button type="button" onClick={close}>
      Закрити
    </button>
  )

  // The form and the question have their own buttons.
  if (mode === 'extra' || mode === 'reject') return null

  if (proposal.status === 'rejected') return <Tag>Відхилено</Tag>

  if (proposal.status === 'confirmed') {
    if (proposal.extra_work_id !== null) return <Tag tone="ok">Прийнято як додаткову роботу</Tag>
    if (!proposal.volume) {
      return (
        <>
          <Tag>{proposal.kind === 'duplicate' ? 'Дубль, без обсягу' : 'Зараз без обсягу'}</Tag>
          <Others>{reject}</Others>
        </>
      )
    }
    if (mode === 'volume') {
      return (
        <div className="row">
          <button type="button" className="primary" onClick={onConfirm}>
            Зберегти
          </button>
          {closeForm}
        </div>
      )
    }
    return (
      <>
        <Tag tone="ok">Підтверджено</Tag>
        <Others>
          <button type="button" onClick={() => open('volume')}>
            Змінити
          </button>
          {reject}
        </Others>
      </>
    )
  }

  if (mode === 'volume') {
    return (
      <div className="row">
        <button type="button" className="primary" onClick={onConfirm}>
          Підтвердити
        </button>
        {proposal.kind === 'question' ? (
          <Others>
            {extra}
            {reject}
          </Others>
        ) : (
          closeForm
        )}
      </div>
    )
  }
  if (proposal.kind === 'duplicate') {
    return (
      <div className="row">
        <button type="button" className="primary" onClick={onAgree}>
          Так, дубль
        </button>
        <button type="button" onClick={() => open('volume')}>
          Не дубль, зарахувати
        </button>
        <Others>
          {extra}
          {reject}
        </Others>
      </div>
    )
  }
  if (proposal.kind === 'extra') {
    return (
      <div className="row">
        <button type="button" className="primary" onClick={() => open('extra')}>
          Прийняти
        </button>
        <Others>
          <button type="button" onClick={() => open('volume')}>
            Зарахувати до кошторису
          </button>
          {reject}
        </Others>
      </div>
    )
  }
  return (
    <div className="row">
      <button type="button" className="primary" onClick={onConfirm}>
        Підтвердити
      </button>
      <button type="button" onClick={() => open('volume')}>
        Виправити
      </button>
      <Others>
        {extra}
        {reject}
      </Others>
    </div>
  )
}

function Others({ children }: { children: ReactNode }) {
  return (
    <details>
      <summary>Інші дії</summary>
      <div className="row">{children}</div>
    </details>
  )
}

function ExtraForm({ proposal, onSend, onClose }: { proposal: Proposal; onSend: (body: object) => void; onClose: () => void }) {
  const [form, setForm] = useState({
    // The text of a question is not the name of a work.
    description: proposal.kind === 'question' ? '' : (proposal.description ?? ''),
    unit: proposal.unit ?? '',
    qty: proposal.qty ?? '',
    note: '',
  })

  return (
    <form
      className="inline-form"
      onSubmit={(event) => {
        event.preventDefault()
        onSend(extraBody(form))
      }}
    >
      <small>Цієї роботи немає в кошторисі, в акт вона не потрапить. Прийняте рішення не скасовується.</small>
      <label>
        Опис <input value={form.description} onChange={(event) => setForm({ ...form, description: event.target.value })} />
      </label>
      <div className="row">
        <label>
          Кількість <QtyInput value={form.qty} onChange={(qty) => setForm({ ...form, qty })} />
        </label>
        <label>
          Одиниця <input className="unit" value={form.unit} onChange={(event) => setForm({ ...form, unit: event.target.value })} />
        </label>
      </div>
      <label>
        Примітка <input value={form.note} onChange={(event) => setForm({ ...form, note: event.target.value })} />
      </label>
      <div className="row">
        <button className="primary">Прийняти як додаткову роботу</button>
        <button type="button" onClick={onClose}>
          Закрити
        </button>
      </div>
    </form>
  )
}
