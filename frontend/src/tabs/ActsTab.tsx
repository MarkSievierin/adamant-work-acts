import { useEffect, useState } from 'react'
import { api, type Refusal } from '../api/client'
import type { Act, ActLine } from '../api/types'
import { date, dateTime, money } from '../format'
import { actChanges, actStatuses, tones } from '../labels'
import { actBody, linesToTake, refusedLineId, type ActBody } from '../requests'
import { useLists } from '../store'
import { QtyInput, Question, RefusalText, Tag, useAction } from '../ui'

export function ActsTab() {
  const { acts } = useLists()
  const [opened, setOpened] = useState<number | null>(null)

  return (
    <>
      <NewAct onCreated={setOpened} />
      <h2>Акти</h2>
      {acts.length === 0 ? (
        <p>Актів ще немає.</p>
      ) : (
        <table>
          <thead>
            <tr>
              <th className="num">№</th>
              <th>Період</th>
              <th>Стан</th>
              <th className="num">Без ПДВ</th>
              <th className="num">ПДВ</th>
              <th className="num">З ПДВ</th>
              <th />
            </tr>
          </thead>
          {acts.map((act) => (
            <ActRows key={act.id} act={act} opened={opened === act.id} onToggle={() => setOpened(opened === act.id ? null : act.id)} />
          ))}
        </table>
      )}
    </>
  )
}

function NewAct({ onCreated }: { onCreated: (id: number) => void }) {
  const { estimate } = useLists()
  const [period, setPeriod] = useState({ from: '', to: '' })
  // Only what the engineer has changed: the rest follows the available volume.
  const [taken, setTaken] = useState<Record<number, string>>({})
  const [sent, setSent] = useState<ActBody | null>(null)
  const { start, refusal, forget } = useAction()

  const lines = linesToTake(estimate.lines)
  const refused = refusal && sent ? refusedLineId(refusal, sent, estimate.lines) : null

  const create = async () => {
    const body = actBody(period.from, period.to, estimate.lines, taken)
    setSent(body)
    const result = await start(() => api<{ id: number }>('POST', '/acts', body))
    if (result) {
      setTaken({})
      onCreated(result.answer.id)
    }
  }

  return (
    <form
      onSubmit={(event) => {
        event.preventDefault()
        void create()
      }}
    >
      <h2>Новий акт</h2>
      {lines.length === 0 ? (
        <p>Немає доступного обсягу: усе підтверджене вже в актах або ще нічого не підтверджено.</p>
      ) : (
        <>
          <div className="bar">
            <label>
              Період з <input type="date" required value={period.from} onChange={(event) => setPeriod({ ...period, from: event.target.value })} />
            </label>
            <label>
              по <input type="date" required value={period.to} onChange={(event) => setPeriod({ ...period, to: event.target.value })} />
            </label>
            <small>Доступний обсяг за весь час, незалежно від дат акта.</small>
          </div>
          <table>
            <thead>
              <tr>
                <th className="num">№</th>
                <th>Робота</th>
                <th className="num">Підтверджено</th>
                <th className="num">В актах</th>
                <th className="num">Доступно</th>
                <th className="num">Взяти</th>
                <th className="num">Ціна</th>
              </tr>
            </thead>
            <tbody>
              {lines.map((line) => (
                <tr key={line.id} className={refused === line.id ? 'refused' : undefined}>
                  <td className="num">{line.line_no}</td>
                  <td>
                    {line.name} {line.over_estimate !== '0' && <Tag tone="wait">понад кошторис на {line.over_estimate}</Tag>}
                  </td>
                  <td className="num">{line.confirmed}</td>
                  <td className="num">{line.in_acts}</td>
                  <td className="num available">
                    {line.available} {line.unit}
                  </td>
                  <td className="num">
                    <QtyInput
                      label={`Взяти, рядок ${line.line_no}`}
                      refused={refused === line.id}
                      value={taken[line.id] ?? line.available}
                      onChange={(qty) => {
                        setTaken({ ...taken, [line.id]: qty })
                        forget()
                      }}
                    />{' '}
                    {line.unit}
                  </td>
                  <td className="num">{money(line.price)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <div className="bar">
            <button className="primary">Створити чернетку</button>
            <small>Порожнє поле: рядок не потрапить в акт. Суми порахує сервер, їх видно в чернетці.</small>
          </div>
        </>
      )}
      <RefusalText refusal={refusal} />
    </form>
  )
}

function ActRows({ act, opened, onToggle }: { act: Act; opened: boolean; onToggle: () => void }) {
  const [asked, setAsked] = useState<string | null>(null)
  const { start, refusal, forget } = useAction()

  const change = async (status: string) => {
    setAsked(null)
    await start(() => api('PATCH', `/acts/${act.id}`, { status }))
  }

  return (
    <tbody>
      <tr>
        <td className="num">{act.number}</td>
        <td>
          {date(act.date_from)} – {date(act.date_to)}
        </td>
        <td>
          <Tag tone={tones[act.status]}>{actStatuses[act.status] ?? act.status}</Tag>
        </td>
        <td className="num">{money(act.total_without_vat)}</td>
        <td className="num">{money(act.vat)}</td>
        <td className="num">{money(act.total_with_vat)}</td>
        <td className="num">
          {act.next_statuses.map((status) => (
            <button
              key={status}
              type="button"
              className={status === 'cancelled' ? 'red' : 'primary'}
              onClick={() => {
                forget()
                setAsked(status)
              }}
            >
              {actChanges[status]?.button ?? status}
            </button>
          ))}
          <button type="button" aria-expanded={opened} onClick={onToggle}>
            {opened ? 'Згорнути' : 'Показати'}
          </button>
        </td>
      </tr>
      {(asked || refusal) && (
        <tr>
          <td colSpan={7}>
            {asked && (
              <Question
                text={`Акт № ${act.number}. ${actChanges[asked]?.question ?? `Змінити стан на ${asked}?`}`}
                yes={actChanges[asked]?.yes ?? 'Так'}
                onYes={() => void change(asked)}
                onNo={() => setAsked(null)}
              />
            )}
            <RefusalText refusal={refusal} />
          </td>
        </tr>
      )}
      {opened && (
        <tr>
          <td colSpan={7}>
            <ActDocument act={act} />
          </td>
        </tr>
      )}
    </tbody>
  )
}

function ActDocument({ act }: { act: Act }) {
  const { estimate } = useLists()
  const [lines, setLines] = useState<ActLine[] | null>(null)
  const [refusal, setRefusal] = useState<Refusal | null>(null)

  // The lines of an act never change, so they are read once. Its status and totals come from the list.
  useEffect(() => {
    let closed = false
    api<{ lines: ActLine[] }>('GET', `/acts/${act.id}`).then(
      (answer) => !closed && setLines(answer.lines),
      (error: Refusal) => !closed && setRefusal(error),
    )
    return () => {
      closed = true
    }
  }, [act.id])

  if (!lines) return refusal ? <RefusalText refusal={refusal} /> : <p>Завантажуємо…</p>

  const times = [
    ['Створено', act.created_at],
    ['Відправлено', act.sent_at],
    ['Узгоджено', act.agreed_at],
    ['Скасовано', act.cancelled_at],
  ].flatMap(([name, time]) => (time ? [`${name} ${dateTime(time)}`] : []))

  return (
    <div className="document">
      <h3>
        Акт виконаних робіт № {act.number}, {date(act.date_from)} – {date(act.date_to)}
      </h3>
      <p>
        {estimate.object_name}. Ціни без ПДВ, за одиницю, {estimate.currency}.
      </p>
      <table>
        <thead>
          <tr>
            <th className="num">№</th>
            <th>Робота</th>
            <th>Од.</th>
            <th className="num">Кількість</th>
            <th className="num">Ціна</th>
            <th className="num">Сума</th>
          </tr>
        </thead>
        <tbody>
          {lines.map((line) => (
            <tr key={line.line_no}>
              <td className="num">{line.line_no}</td>
              <td>{line.name}</td>
              <td>{line.unit}</td>
              <td className="num">{line.qty}</td>
              <td className="num">{money(line.price)}</td>
              <td className="num">{money(line.amount)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          <tr>
            <th colSpan={5}>Разом без ПДВ</th>
            <td className="num">{money(act.total_without_vat)}</td>
          </tr>
          <tr>
            <th colSpan={5}>ПДВ, ставка {act.vat_rate}</th>
            <td className="num">{money(act.vat)}</td>
          </tr>
          <tr>
            <th colSpan={5}>Разом з ПДВ</th>
            <td className="num">
              <strong>{money(act.total_with_vat)}</strong>
            </td>
          </tr>
        </tfoot>
      </table>
      <small>{times.join(' · ')}</small>
    </div>
  )
}
