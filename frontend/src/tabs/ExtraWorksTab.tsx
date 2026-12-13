import { useState } from 'react'
import { api } from '../api/client'
import type { ExtraWork } from '../api/types'
import { useLists } from '../store'
import { RefusalText, useAction } from '../ui'

export function ExtraWorksTab() {
  const { extraWorks } = useLists()

  return (
    <>
      <p className="bar">Цих робіт немає в кошторисі, в акти вони не потрапляють.</p>
      {extraWorks.length === 0 ? (
        <p>Додаткових робіт ще немає.</p>
      ) : (
        <table>
          <thead>
            <tr>
              <th>Повідомлення</th>
              <th>Робота</th>
              <th className="num">Кількість</th>
              <th>Примітка</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {extraWorks.map((work) => (
              <Work key={work.id} work={work} />
            ))}
          </tbody>
        </table>
      )}
    </>
  )
}

function Work({ work }: { work: ExtraWork }) {
  const [note, setNote] = useState<string | null>(null)
  const { start, refusal, forget } = useAction()
  const close = () => {
    setNote(null)
    forget()
  }
  const save = async () => {
    // Here null is not "keep it": it deletes the note.
    const body = { note: note?.trim() ? note : null }
    if (await start(() => api('PATCH', `/extra-works/${work.id}`, body))) close()
  }

  return (
    <tr>
      <td>{work.external_id}</td>
      <td>{work.description}</td>
      <td className="num">
        {work.qty} {work.unit}
      </td>
      <td className="note">
        {note === null ? work.note : <input aria-label={`Примітка, ${work.description}`} value={note} onChange={(event) => setNote(event.target.value)} />}
        <RefusalText refusal={refusal} />
      </td>
      <td className="num">
        {note === null ? (
          <button type="button" onClick={() => setNote(work.note ?? '')}>
            {work.note === null ? 'Додати примітку' : 'Змінити примітку'}
          </button>
        ) : (
          <>
            <button type="button" className="primary" onClick={() => void save()}>
              Зберегти
            </button>
            <button type="button" onClick={close}>
              Закрити
            </button>
          </>
        )}
      </td>
    </tr>
  )
}
