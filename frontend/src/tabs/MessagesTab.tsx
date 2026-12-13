import { useEffect, useState } from 'react'
import { api } from '../api/client'
import type { Message } from '../api/types'
import { dateTime } from '../format'
import { newWorkBody } from '../requests'
import { useLists } from '../store'
import { LineSelect, QtyInput, RefusalText, Tag, useAction } from '../ui'
import { ProposalRow } from './ProposalRow'

function isWaiting(message: Message): boolean {
  return message.status !== 'done' || message.proposals.some((proposal) => proposal.status === 'pending' && proposal.kind !== 'none')
}

export function MessagesTab({ openChat }: { openChat: () => void }) {
  const { messages } = useLists()
  const [onlyWaiting, setOnlyWaiting] = useState(true)
  const [kept, setKept] = useState<ReadonlySet<number>>(new Set())
  const waiting = messages.filter(isWaiting)

  // A decided message stays in view, so that the engineer sees the result and can repair a mistake.
  useEffect(() => {
    setKept((before) => new Set([...before, ...messages.filter(isWaiting).map(({ id }) => id)]))
  }, [messages])

  if (messages.length === 0) {
    return (
      <p className="bar">
        Повідомлень ще немає.
        <button type="button" className="primary" onClick={openChat}>
          Перейти до завантаження чату
        </button>
      </p>
    )
  }

  const visible = onlyWaiting ? messages.filter((message) => isWaiting(message) || kept.has(message.id)) : messages
  const severalChats = new Set(messages.map(({ chat }) => chat)).size > 1

  return (
    <>
      <div className="bar spread">
        <strong>
          Чекають рішення: {waiting.length} із {messages.length} повідомлень
        </strong>
        <label>
          <input
            type="checkbox"
            checked={onlyWaiting}
            onChange={(event) => {
              setOnlyWaiting(event.target.checked)
              setKept(new Set(waiting.map(({ id }) => id)))
            }}
          />
          Лише ті, що чекають рішення
        </label>
      </div>
      {visible.length === 0 ? (
        <p>Усі повідомлення оброблено.</p>
      ) : (
        <table className="queue">
          <thead>
            <tr>
              <th>Повідомлення</th>
              <th>Робота</th>
              <th className="num">Обсяг</th>
              <th>Рішення</th>
            </tr>
          </thead>
          {visible.map((message) => (
            <MessageRows key={message.id} message={message} showChat={severalChats} />
          ))}
        </table>
      )}
    </>
  )
}

function MessageRows({ message, showChat }: { message: Message; showChat: boolean }) {
  const { messages } = useLists()
  const [adding, setAdding] = useState(false)
  const { start, refusal } = useAction()
  const [first, ...others] = message.proposals
  const processed = message.status === 'done'
  const source = message.forwarded_from
  const nameOf = (code: string) => messages.find(({ author }) => author === code)?.author_name ?? code

  return (
    <tbody>
      <tr>
        <th scope="rowgroup" rowSpan={Math.max(1, message.proposals.length) + (adding ? 1 : 0)}>
          <div className="row">
            <strong>{message.author_name ?? message.author}</strong>
            <small>{message.external_id}</small>
            <time dateTime={message.sent_at}>{dateTime(message.sent_at)}</time>
          </div>
          {showChat && <small>{message.chat}</small>}
          {source && (
            <small>
              Переслано: {nameOf(source.author)}, {dateTime(source.sent_at)}
              {message.forward_of && `, оригінал ${message.forward_of.external_id}`}
            </small>
          )}
          {message.text && <p className="text">{message.text}</p>}
          {message.attachments.length > 0 && <p>Вкладення: {message.attachments.join(', ')}</p>}
          <div className="row">
            <small>{message.author_role}</small>
            {processed && !adding && (
              <button type="button" className="quiet" onClick={() => setAdding(true)}>
                Додати роботу
              </button>
            )}
          </div>
          <RefusalText refusal={refusal} />
        </th>
        {first ? (
          <ProposalRow key={first.id} proposal={first} />
        ) : (
          <>
            <td>
              {message.status === 'failed' && <span className="red">Не розібрано</span>}
              {message.status === 'pending' && 'Ще не розібрано'}
              {message.forward_of && `Пересилання ${message.forward_of.external_id}`}
              {message.error && <small>{message.error}</small>}
            </td>
            <td className="num">—</td>
            <td>
              {processed ? (
                <Tag>Обсяг не додано</Tag>
              ) : (
                <div className="row">
                  <button type="button" className="primary" onClick={() => setAdding(true)}>
                    Додати роботу
                  </button>
                  <button type="button" onClick={() => void start(() => api('POST', `/messages/${message.id}/no-work`))}>
                    Робіт немає
                  </button>
                </div>
              )}
            </td>
          </>
        )}
      </tr>
      {others.map((proposal) => (
        <tr key={proposal.id}>
          <ProposalRow proposal={proposal} />
        </tr>
      ))}
      {adding && (
        <tr>
          <td colSpan={3}>
            <NewWorkForm messageId={message.id} onClose={() => setAdding(false)} />
          </td>
        </tr>
      )}
    </tbody>
  )
}

function NewWorkForm({ messageId, onClose }: { messageId: number; onClose: () => void }) {
  const { estimate } = useLists()
  const { start, refusal } = useAction()
  const [form, setForm] = useState<Parameters<typeof newWorkBody>[0]>({ lineId: null, extra: false, description: '', unit: '', qty: '' })
  const line = estimate.lines.find(({ id }) => id === form.lineId)

  const add = async () => {
    if (await start(() => api('POST', `/messages/${messageId}/proposals`, newWorkBody(form)))) onClose()
  }

  return (
    <form
      className="inline-form"
      onSubmit={(event) => {
        event.preventDefault()
        void add()
      }}
    >
      <label>
        <input type="checkbox" checked={form.extra} onChange={(event) => setForm({ ...form, extra: event.target.checked })} />
        Цієї роботи немає в кошторисі
      </label>
      {form.extra ? (
        <label>
          Опис <input value={form.description} onChange={(event) => setForm({ ...form, description: event.target.value })} />
        </label>
      ) : (
        <LineSelect lines={estimate.lines} value={form.lineId} onChange={(lineId) => setForm({ ...form, lineId: lineId ?? null })} />
      )}
      <div className="row">
        <label>
          Кількість <QtyInput value={form.qty} onChange={(qty) => setForm({ ...form, qty })} />
        </label>
        {form.extra ? (
          <label>
            Одиниця <input className="unit" value={form.unit} onChange={(event) => setForm({ ...form, unit: event.target.value })} />
          </label>
        ) : (
          line?.unit
        )}
      </div>
      <div className="row">
        <button className="primary">Додати</button>
        <button type="button" onClick={onClose}>
          Закрити
        </button>
        <small>Додану роботу треба буде ще підтвердити.</small>
      </div>
      <RefusalText refusal={refusal} />
    </form>
  )
}
