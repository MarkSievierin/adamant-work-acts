import { afterEach, expect, test, vi } from 'vitest'
import { api, Refusal } from './client'

afterEach(() => vi.unstubAllGlobals())

function serverAnswers(response: Response | Error) {
  const fetch = vi.fn(async () => {
    if (response instanceof Error) throw response
    return response
  })
  vi.stubGlobal('fetch', fetch)
  return fetch
}

async function refusalOf(request: Promise<unknown>): Promise<Refusal> {
  const error = await request.then(
    () => null,
    (reason: unknown) => reason,
  )
  if (!(error instanceof Refusal)) throw new Error('The request was not refused')
  return error
}

test('a request with data is JSON, and an answer without data is accepted', async () => {
  const fetch = serverAnswers(new Response(null, { status: 204 }))

  await api('POST', '/proposals/7/confirm', { line_id: 3, qty: '40' })

  expect(fetch).toHaveBeenCalledWith('/api/proposals/7/confirm', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: '{"line_id":3,"qty":"40"}',
  })
})

test('a file is sent as a form', async () => {
  const fetch = serverAnswers(Response.json({ new: 20 }))
  const form = new FormData()

  expect(await api('POST', '/imports', form)).toEqual({ new: 20 })
  expect(fetch).toHaveBeenCalledWith('/api/imports', { method: 'POST', body: form })
})

test('a refusal keeps the text, the code and the details of the server', async () => {
  serverAnswers(
    Response.json(
      { error: { code: 'over_estimate', message: 'Рядок 3: понад кошторис на 25 м.', details: { over_by: '25' } } },
      { status: 409 },
    ),
  )

  const refusal = await refusalOf(api('POST', '/proposals/7/confirm', {}))

  expect(refusal.message).toBe('Рядок 3: понад кошторис на 25 м.')
  expect(refusal.code).toBe('over_estimate')
  expect(refusal.details).toEqual({ over_by: '25' })
})

test('an answer that is not from the API gets a text', async () => {
  serverAnswers(new Response('<h1>Bad Gateway</h1>', { status: 502 }))

  const refusal = await refusalOf(api('POST', '/acts', {}))

  expect(refusal.code).toBe('unreadable')
  expect(refusal.message).toContain('502')
})

test('a lost connection says that the result is unknown', async () => {
  serverAnswers(new TypeError('Failed to fetch'))

  const refusal = await refusalOf(api('POST', '/acts', {}))

  expect(refusal.code).toBe('no_connection')
  expect(refusal.message).toContain('невідомий')
})
