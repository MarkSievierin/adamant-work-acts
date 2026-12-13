import { expect, test } from 'vitest'
import { date, dateTime, money } from './format'

test('time is shown as the server gives it, in the time zone of the object', () => {
  expect(dateTime('2026-12-01T18:10:00+02:00')).toBe('01.12.2026 18:10')
  expect(dateTime('2026-07-01T00:05:00+03:00')).toBe('01.07.2026 00:05')
  expect(date('2026-12-07')).toBe('07.12.2026')
})

test('money gets only spaces', () => {
  expect(money('5860.14')).toBe('5 860.14')
  expect(money('-4785.83')).toBe('-4 785.83')
  expect(money('999.00')).toBe('999.00')
  // A number of JavaScript would lose the kopecks.
  expect(money('99999999999999999.99')).toBe('99 999 999 999 999 999.99')
})
