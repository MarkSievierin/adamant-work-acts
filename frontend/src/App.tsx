import { useEffect, useState } from 'react'

type ServerStatus = 'checking' | 'ok' | 'unavailable'

const statusLabels: Record<ServerStatus, string> = {
  checking: 'перевіряємо…',
  ok: 'працює',
  unavailable: 'недоступний',
}

export function App() {
  const [status, setStatus] = useState<ServerStatus>('checking')

  useEffect(() => {
    const controller = new AbortController()

    fetch('/api/health', { signal: controller.signal })
      .then((response) => setStatus(response.ok ? 'ok' : 'unavailable'))
      .catch(() => {
        if (!controller.signal.aborted) setStatus('unavailable')
      })

    return () => controller.abort()
  }, [])

  return (
    <main>
      <h1>Акти виконаних робіт</h1>
      <p>Сервер: {statusLabels[status]}</p>
    </main>
  )
}
