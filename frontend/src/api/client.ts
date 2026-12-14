/**
 * The server refused a request, or there is no clear answer. The message is for the engineer,
 * the code and the details are for the screen.
 */
export class Refusal extends Error {
  constructor(
    readonly code: string,
    message: string,
    readonly details: Record<string, unknown> = {},
  ) {
    super(message)
  }
}

export async function api<Answer = void>(method: 'GET' | 'POST' | 'PATCH', path: string, body?: object): Promise<Answer> {
  let response: Response
  let text: string
  try {
    response = await fetch(`/api${path}`, { method, ...content(body) })
    text = await response.text()
  } catch {
    throw new Refusal('no_connection', 'Сервер не відповідає, результат невідомий. Перевірте дані на екрані, перш ніж повторювати дію.')
  }
  if (response.status === 204) return undefined as Answer

  const answer = parse(text)
  if (response.ok && answer !== undefined) return answer as Answer

  const error = (answer as { error?: { code?: unknown; message?: unknown; details?: unknown } } | undefined)?.error
  if (typeof error?.code === 'string' && typeof error.message === 'string') {
    throw new Refusal(error.code, error.message, error.details as Record<string, unknown>)
  }
  throw new Refusal('unreadable', `Сервер відповів незрозуміло (код ${response.status}), результат невідомий. Перевірте дані на екрані, перш ніж повторювати дію.`)
}

function content(body: object | undefined): RequestInit {
  if (body === undefined) return {}
  // The browser sets the type of a form itself, with a boundary.
  if (body instanceof FormData) return { body }

  return { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }
}

function parse(text: string): unknown {
  try {
    return JSON.parse(text)
  } catch {
    return undefined
  }
}
