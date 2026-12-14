import { useEffect, useState, type ReactNode } from 'react'
import { isActive, StoreProvider, useStore } from './store'
import { ActsTab } from './tabs/ActsTab'
import { ChatTab } from './tabs/ChatTab'
import { EstimateTab } from './tabs/EstimateTab'
import { ExtraWorksTab } from './tabs/ExtraWorksTab'
import { MessagesTab } from './tabs/MessagesTab'

const tabs = {
  messages: 'Повідомлення',
  estimate: 'Кошторис',
  acts: 'Акти',
  extra: 'Додаткові роботи',
  chat: 'Чат і розбір',
}
type Tab = keyof typeof tabs

export function App() {
  return (
    <StoreProvider>
      <Page />
    </StoreProvider>
  )
}

function tabInAddress(): Tab {
  const name = window.location.hash.slice(1)
  return Object.hasOwn(tabs, name) ? (name as Tab) : 'messages'
}

/** The tab is in the address, so a reload of the page stays on it. */
function useTab(): [Tab, (tab: Tab) => void] {
  const [tab, setTab] = useState(tabInAddress)

  useEffect(() => {
    const follow = () => setTab(tabInAddress())
    window.addEventListener('hashchange', follow)
    return () => window.removeEventListener('hashchange', follow)
  }, [])

  return [
    tab,
    (next) => {
      window.location.hash = next
    },
  ]
}

function Page() {
  const { lists, stale, busy, reload } = useStore()
  const [tab, setTab] = useTab()
  const extracting = lists?.runs.runs.some(isActive) ?? false

  // The inactive tabs are only hidden: a form that is half filled stays when the engineer looks at the estimate.
  const section = (name: Tab, content: ReactNode) => <section hidden={tab !== name}>{content}</section>

  return (
    <>
      <header>
        <h1>
          Акти виконаних робіт <span>{lists?.estimate.object_name}</span>
        </h1>
        <nav aria-label="Розділи">
          {(Object.keys(tabs) as Tab[]).map((name) => (
            <button key={name} type="button" aria-pressed={tab === name} onClick={() => setTab(name)}>
              {tabs[name]}
              {name === 'chat' && extracting && ' (триває розбір)'}
            </button>
          ))}
        </nav>
      </header>
      <main>
        {stale && (
          <div className="notice row" role="alert">
            {stale} {lists && 'На екрані можуть бути старі дані.'}
            <button type="button" onClick={() => void reload()}>
              Оновити
            </button>
          </div>
        )}
        {lists ? (
          // One action at a time: until it is finished and the lists are read again, nothing can be pressed or typed.
          <fieldset disabled={busy} aria-busy={busy}>
            {section('messages', <MessagesTab openChat={() => setTab('chat')} />)}
            {section('estimate', <EstimateTab />)}
            {section('acts', <ActsTab />)}
            {section('extra', <ExtraWorksTab />)}
            {section('chat', <ChatTab />)}
          </fieldset>
        ) : (
          !stale && <p>Завантажуємо…</p>
        )}
      </main>
    </>
  )
}
