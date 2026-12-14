// Texts for the codes of the API. They describe and decide nothing. An unknown code is shown as it is.

export const runStatuses: Record<string, string> = {
  queued: 'Створено',
  running: 'Триває',
  ok: 'Готово',
  partial: 'Частково',
  failed: 'Помилка',
  invalid: 'Нечитабельна відповідь',
}

export const outcomes: Record<string, string> = {
  saved: 'збережено',
  failed: 'помилка',
  skipped: 'пропущено, бо повідомлення вже оброблено',
}

export const actStatuses: Record<string, string> = {
  draft: 'Чернетка',
  sent: 'Відправлено замовнику',
  agreed: 'Узгоджено із замовником',
  cancelled: 'Скасовано',
}

/** The button that leads to the status, and what the engineer is asked before it. */
export const actChanges: Record<string, { button: string; question: string; yes: string }> = {
  sent: {
    button: 'Відправити замовнику',
    question: 'Позначити як відправлений? Система нічого не надсилає, змінюється лише стан.',
    yes: 'Так, відправлено',
  },
  agreed: {
    button: 'Узгодити',
    question: 'Замовник погодив акт? Після цього його не можна ні змінити, ні скасувати.',
    yes: 'Так, замовник погодив',
  },
  cancelled: {
    button: 'Скасувати',
    question: 'Скасувати акт? Його обсяг знову стане доступним, а сам акт не можна буде відновити.',
    yes: 'Так, скасувати акт',
  },
}

export const tones: Record<string, string> = {
  queued: 'wait',
  running: 'wait',
  ok: 'ok',
  partial: 'wait',
  failed: 'bad',
  invalid: 'bad',
  draft: 'wait',
  sent: 'info',
  agreed: 'ok',
}
