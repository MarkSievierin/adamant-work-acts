import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { api, Refusal } from './api/client'
import type { Act, Estimate, ExtraWork, Message, Proposal, Run, Runs } from './api/types'

const POLLING_MS = 2000

interface Lists {
  /** Another one after every reload. A question of the server is about the lists that were shown with it. */
  version: number
  estimate: Estimate
  messages: Message[]
  proposals: Map<number, Proposal>
  /** The correction that holds the volume now, by the id of the corrected proposal. */
  corrections: Map<number, { message: Message; proposal: Proposal }>
  runs: Runs
  acts: Act[]
  extraWorks: ExtraWork[]
}

type Result<Answer> = { answer: Answer } | { refusal: Refusal; version: number }

interface Store {
  lists: Lists | null
  /** Why the lists on the screen may be old. */
  stale: string | null
  busy: boolean
  reload: () => Promise<void>
  /** Null when another action is not finished yet. */
  run: <Answer>(action: () => Promise<Answer>) => Promise<Result<Answer> | null>
}

const StoreContext = createContext<Store | null>(null)

export function useStore(): Store {
  const store = useContext(StoreContext)
  if (!store) throw new Error('StoreProvider is missing')
  return store
}

/** For the tabs: they are rendered only when the lists are there. */
export function useLists(): Lists {
  const { lists } = useStore()
  if (!lists) throw new Error('The lists are not loaded')
  return lists
}

/** Once for all rows: to search the whole chat for every proposal would be slow in a long one. */
function linksOf(messages: Message[]): Pick<Lists, 'proposals' | 'corrections'> {
  const proposals: Lists['proposals'] = new Map()
  const corrections: Lists['corrections'] = new Map()
  for (const message of messages) {
    for (const proposal of message.proposals) {
      proposals.set(proposal.id, proposal)
      if (proposal.kind === 'correction' && proposal.volume && proposal.related) corrections.set(proposal.related.id, { message, proposal })
    }
  }

  return { proposals, corrections }
}

export function isActive(run: Run): boolean {
  return run.finished_at === null
}

export function StoreProvider({ children }: { children: ReactNode }) {
  const [lists, setLists] = useState<Lists | null>(null)
  const [stale, setStale] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const inAction = useRef(false)
  const started = useRef(0)
  const finished = useRef(0)
  const version = useRef(0)

  // All lists together: one decision can change the messages, the estimate and the form of an act.
  const reload = useCallback(async () => {
    const ticket = ++started.current
    try {
      // The runs first: a run that ends after this is seen as active, so its messages are read once more.
      const runs = await api<Runs>('GET', '/extraction-runs')
      const [estimate, messages, acts, extraWorks] = await Promise.all([
        api<Estimate>('GET', '/estimate'),
        api<Message[]>('GET', '/messages'),
        api<Act[]>('GET', '/acts'),
        api<ExtraWork[]>('GET', '/extra-works'),
      ])
      // An older answer can come after a newer one.
      if (ticket < finished.current) return
      finished.current = version.current = ticket
      setLists({ version: ticket, estimate, messages, ...linksOf(messages), runs, acts, extraWorks })
      setStale(null)
    } catch {
      if (ticket < finished.current) return
      finished.current = ticket
      setStale('Не вдалося оновити дані з сервера.')
    }
  }, [])

  const run = useCallback<Store['run']>(
    async (action) => {
      if (inAction.current) return null
      inAction.current = true
      setBusy(true)
      let refusal: Refusal | null = null
      let answer: unknown
      try {
        answer = await action()
      } catch (error) {
        if (!(error instanceof Refusal)) throw error
        refusal = error
      } finally {
        // Also after a refusal: it often means that the data on the screen is old.
        await reload()
        inAction.current = false
        setBusy(false)
      }

      return refusal ? { refusal, version: version.current } : { answer: answer as Awaited<ReturnType<typeof action>> }
    },
    [reload],
  )

  useEffect(() => {
    void reload()
  }, [reload])

  const following = lists?.runs.runs.some(isActive) ?? false
  useEffect(() => {
    if (!following) return
    let stopped = false
    let timer = 0

    const ask = async () => {
      const before = started.current
      try {
        const runs = await api<Runs>('GET', '/extraction-runs')
        if (stopped) return
        // A reload that has started meanwhile brings fresher runs itself.
        if (before === started.current) {
          if (runs.runs.some(isActive)) setLists((present) => present && { ...present, runs })
          else await reload()
        }
      } catch {
        // The next request may succeed.
      }
      if (!stopped) timer = window.setTimeout(ask, POLLING_MS)
    }
    timer = window.setTimeout(ask, POLLING_MS)

    return () => {
      stopped = true
      window.clearTimeout(timer)
    }
  }, [following, reload])

  const store = useMemo(() => ({ lists, stale, busy, reload, run }), [lists, stale, busy, reload, run])

  return <StoreContext value={store}>{children}</StoreContext>
}
