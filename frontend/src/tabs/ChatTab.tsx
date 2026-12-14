import { useEffect, useState } from 'react'
import { api, Refusal } from '../api/client'
import type { ImportResult, Run, RunMessage } from '../api/types'
import { dateTime } from '../format'
import { outcomes, runStatuses, tones } from '../labels'
import { isActive, useLists, useStore } from '../store'
import { RefusalText, Tag, useAction } from '../ui'

/** Enough for the server to create the run. */
const RUN_IS_CREATED_MS = 1000

export function ChatTab() {
  return (
    <>
      <Upload />
      <Extraction />
    </>
  )
}

function Upload() {
  const [file, setFile] = useState<File | null>(null)
  const [result, setResult] = useState<ImportResult | null>(null)
  const { start, refusal, forget } = useAction()

  const upload = async () => {
    const form = new FormData()
    if (file) form.append('file', file)
    setResult(null)
    const uploaded = await start(() => api<ImportResult>('POST', '/imports', form))
    if (uploaded) setResult(uploaded.answer)
  }

  return (
    <>
      <h2>Файл чату</h2>
      <div className="bar">
        <input
          type="file"
          accept=".json,application/json"
          aria-label="Файл з експортом чату"
          onChange={(event) => {
            setFile(event.target.files?.[0] ?? null)
            setResult(null)
            forget()
          }}
        />
        <button type="button" className="primary" onClick={() => void upload()}>
          Завантажити чат
        </button>
        {result && (
          <span role="status">
            Нових: {result.new} · Пропущено: {result.skipped} · Конфліктів: {result.conflicts.length} · Пересилань: {result.forwards}
            {result.forwards_without_original > 0 && ` · Пересилань без оригіналу: ${result.forwards_without_original}`}
          </span>
        )}
      </div>
      <RefusalText refusal={refusal} />
      {result?.counted_forwards.map((counted, index) => (
        <p className="notice" key={index}>
          {counted.original}: оригінал пересилання {counted.forward}, за яким уже зараховано рядок {counted.line_no}, {counted.qty} {counted.unit}. Не зарахуйте ту саму роботу двічі.
        </p>
      ))}
      {result?.conflicts.map((conflict, index) => (
        <div className="notice" key={index}>
          <strong>
            {conflict.external_id}, чат «{conflict.chat}»: у файлі інший вміст. Залишено те, що збережено раніше.
          </strong>
          <Content name="Збережено" content={conflict.stored} />
          <Content name="У файлі" content={conflict.received} />
        </div>
      ))}
    </>
  )
}

function Content({ name, content }: { name: string; content: ImportResult['conflicts'][number]['stored'] }) {
  const source = content.forwarded_from

  return (
    <>
      <small>
        {name}: {content.author}, {dateTime(content.sent_at)}
        {source && `, переслано від ${source.author} за ${dateTime(source.sent_at)}`}
      </small>
      {/* The texts can differ only in spaces or lines. */}
      <p className="exact">{content.text ?? 'Без тексту'}</p>
    </>
  )
}

/**
 * The request lasts as long as the model answers, so it does not go through the common actions:
 * they would block every button of the page.
 */
function useExtraction(onNothing: (nothing: boolean) => void) {
  const { reload } = useStore()
  const [extracting, setExtracting] = useState(false)
  const [refusal, setRefusal] = useState<Refusal | null>(null)

  async function extract() {
    setExtracting(true)
    setRefusal(null)
    onNothing(false)
    // Shows the run. After that the store follows it, also when this tab is closed.
    const timer = window.setTimeout(() => void reload(), RUN_IS_CREATED_MS)
    try {
      const { id } = await api<{ id: number | null }>('POST', '/extraction-runs')
      onNothing(id === null)
    } catch (error) {
      if (!(error instanceof Refusal)) throw error
      setRefusal(error)
    } finally {
      window.clearTimeout(timer)
      await reload()
      setExtracting(false)
    }
  }

  return { extracting, refusal, extract }
}

function Extraction() {
  const { runs } = useLists()
  const [nothing, setNothing] = useState(false)
  const [opened, setOpened] = useState<number | null>(null)
  const { extracting, refusal, extract } = useExtraction(setNothing)

  return (
    <>
      <h2>Розбір повідомлень</h2>
      <div className="bar">
        <button type="button" className="primary" disabled={extracting} onClick={() => void extract()}>
          {extracting ? 'Триває розбір…' : 'Розібрати повідомлення'}
        </button>
        <span role="status">
          Не розібрано: {runs.not_processed}
          {nothing && runs.not_processed === 0 && '. Розбирати нічого, усі повідомлення оброблено.'}
        </span>
        <small>За один раз система бере не більше 25 повідомлень. Кожен запуск платний. Відповідь може тривати близько хвилини, тим часом можна працювати далі.</small>
      </div>
      <RefusalText refusal={refusal} />
      {runs.runs.length > 0 && (
        <table>
          <thead>
            <tr>
              <th>Запущено</th>
              <th>Завершено</th>
              <th>Стан</th>
              <th>Модель</th>
              <th className="num">Збережено</th>
              <th className="num">Помилки</th>
              <th className="num">Пропущено</th>
              <th>Причина</th>
              <th />
            </tr>
          </thead>
          {runs.runs.map((run) => (
            <RunRows key={run.id} run={run} opened={opened === run.id} onToggle={() => setOpened(opened === run.id ? null : run.id)} />
          ))}
        </table>
      )}
    </>
  )
}

function RunRows({ run, opened, onToggle }: { run: Run; opened: boolean; onToggle: () => void }) {
  return (
    <tbody>
      <tr>
        <td>{dateTime(run.created_at)}</td>
        <td>{run.finished_at ? dateTime(run.finished_at) : '—'}</td>
        <td>
          <Tag tone={tones[run.status]}>{runStatuses[run.status] ?? run.status}</Tag>
        </td>
        <td>{run.model ?? '—'}</td>
        <td className="num">{run.saved}</td>
        <td className="num">{run.failed}</td>
        <td className="num">{run.skipped}</td>
        <td className="reason">{run.error}</td>
        <td className="num">
          {!isActive(run) && (
            <button type="button" aria-expanded={opened} onClick={onToggle}>
              {opened ? 'Згорнути' : 'Показати'}
            </button>
          )}
        </td>
      </tr>
      {opened && (
        <tr>
          <td colSpan={9}>
            <RunMessages id={run.id} />
          </td>
        </tr>
      )}
    </tbody>
  )
}

/** A finished run never changes, so it is read once. */
function RunMessages({ id }: { id: number }) {
  const [messages, setMessages] = useState<RunMessage[] | null>(null)
  const [refusal, setRefusal] = useState<Refusal | null>(null)

  useEffect(() => {
    let closed = false
    api<{ messages: RunMessage[] }>('GET', `/extraction-runs/${id}`).then(
      (answer) => !closed && setMessages(answer.messages),
      (error: Refusal) => !closed && setRefusal(error),
    )
    return () => {
      closed = true
    }
  }, [id])

  if (!messages) return refusal ? <RefusalText refusal={refusal} /> : <p>Завантажуємо…</p>
  if (messages.length === 0) return <p>У цьому розборі немає повідомлень.</p>

  return (
    <ul>
      {messages.map((message) => (
        <li key={message.id}>
          {message.external_id}: {outcomes[message.outcome] ?? message.outcome}
          {message.error && `. ${message.error}`}
        </li>
      ))}
    </ul>
  )
}
