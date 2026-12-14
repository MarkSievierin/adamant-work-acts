import { expect, test } from 'vitest'
import { Refusal } from './api/client'
import type { EstimateLine } from './api/types'
import { actBody, decimalInput, extraBody, newWorkBody, refusedLineId, volumeBody, withConsent } from './requests'

const overBy = (qty: string) => new Refusal('over_estimate', `понад кошторис на ${qty} м`, { line_no: 3, over_by: qty })
const counted = new Refusal('forward_counted', 'уже зараховано', { line_no: 3, message: 'm05', qty: '35' })

function line(id: number, available: string): EstimateLine {
  return {
    id,
    line_no: id - 100,
    name: `Робота ${id}`,
    unit: 'м',
    price: '16.87',
    planned: '160',
    confirmed: available,
    in_acts: '0',
    available,
    over_estimate: '0',
  }
}

test('a comma of the engineer becomes a point, and the rest is left to the server', () => {
  expect(decimalInput(' 35,5 ')).toBe('35.5')
  expect(decimalInput('0.10')).toBe('0.10')
  expect(decimalInput('1,2,3')).toBe('1.2,3')
  expect(decimalInput('abc')).toBe('abc')
})

test('a proposal is confirmed with the line and the quantity on the screen', () => {
  expect(volumeBody({ lineId: 103, qty: '40' }, {})).toEqual({ line_id: 103, qty: '40' })
})

test('what the engineer has changed is sent instead', () => {
  expect(volumeBody({ lineId: 103, qty: '40' }, { qty: '35,5' })).toEqual({ line_id: 103, qty: '35.5' })
  expect(volumeBody({ lineId: 103, qty: '40' }, { lineId: 102 })).toEqual({ line_id: 102, qty: '40' })
})

test('a cleared quantity is never left out: the server would take the quantity of the model', () => {
  expect(volumeBody({ lineId: 103, qty: '40' }, { qty: '' })).toEqual({ line_id: 103, qty: '' })
  expect(volumeBody({ lineId: 103, qty: '40' }, { qty: '  ' })).toEqual({ line_id: 103, qty: '' })
})

test('what the proposal does not have is left out, so the server asks to fill it in', () => {
  expect(volumeBody({ lineId: null, qty: '45' }, {})).toEqual({ qty: '45' })
  expect(volumeBody({ lineId: 106, qty: null }, {})).toEqual({ line_id: 106 })
})

test('the consent has exactly the excess that the server named', () => {
  expect(withConsent({ line_id: 103, qty: '150' }, overBy('25'))).toEqual({ line_id: 103, qty: '150', acknowledged_excess: '25' })
})

test('the first consent stays when the server asks the second question', () => {
  const first = withConsent({ line_id: 103, qty: '40' }, counted)
  expect(first).toEqual({ line_id: 103, qty: '40', separate_work: true })

  expect(withConsent(first!, overBy('65'))).toEqual({ line_id: 103, qty: '40', separate_work: true, acknowledged_excess: '65' })
})

test('a question on a counted line asks about separate work too', () => {
  const onCountedLine = new Refusal('line_counted', 'уже зараховано 40 м (m05)', { line_no: 3, message: 'm05', qty: '40' })

  expect(withConsent({ line_id: 103, qty: '35' }, onCountedLine)).toEqual({ line_id: 103, qty: '35', separate_work: true })
})

test('another excess needs a new consent', () => {
  expect(withConsent({ qty: '150', acknowledged_excess: '25' }, overBy('30'))).toEqual({ qty: '150', acknowledged_excess: '30' })
})

test('other refusals are not questions', () => {
  expect(withConsent({ qty: '90' }, new Refusal('below_acts', 'в актах уже 100 м', { in_acts: '100' }))).toBeNull()
})

test('an extra work is sent as it is in the form, also the cleared fields', () => {
  expect(extraBody({ description: 'Датчики руху', unit: 'шт', qty: '3', note: '' })).toEqual({ description: 'Датчики руху', unit: 'шт', qty: '3' })
  expect(extraBody({ description: '', unit: '', qty: '', note: 'ціну узгодити' })).toEqual({ description: '', unit: '', qty: '', note: 'ціну узгодити' })
})

test('work by hand is on a line or has a description, never both', () => {
  expect(newWorkBody({ lineId: 101, extra: false, description: 'забуте', unit: 'шт', qty: '35' })).toEqual({ line_id: 101, qty: '35' })
  expect(newWorkBody({ lineId: 101, extra: true, description: 'Датчики', unit: 'шт', qty: '3,0' })).toEqual({ description: 'Датчики', unit: 'шт', qty: '3.0' })
  expect(newWorkBody({ lineId: null, extra: false, description: '', unit: '', qty: '' })).toEqual({ qty: '' })
})

test('an act takes everything available by default', () => {
  const body = actBody('2026-12-01', '2026-12-07', [line(101, '35'), line(102, '0'), line(103, '185.125')], {})

  expect(body).toEqual({
    date_from: '2026-12-01',
    date_to: '2026-12-07',
    lines: [
      { line_id: 101, qty: '35' },
      { line_id: 103, qty: '185.125' },
    ],
  })
})

test('an act takes a part, and nothing from a cleared line', () => {
  const body = actBody('2026-12-01', '2026-12-07', [line(101, '35'), line(102, '60'), line(103, '185')], { 102: ' ', 103: '100,5' })

  expect(body.lines).toEqual([
    { line_id: 101, qty: '35' },
    { line_id: 103, qty: '100.5' },
  ])
})

test('a zero is sent and not dropped silently: the server explains it', () => {
  expect(actBody('', '', [line(101, '35')], { 101: '0' }).lines).toEqual([{ line_id: 101, qty: '0' }])
})

test('a refused line of an act is found by its place in the request or by its number', () => {
  const lines = [line(101, '35'), line(102, '60'), line(103, '185')]
  // Line 102 is not sent, so the second line of the request is the third one on the screen.
  const body = actBody('2026-12-01', '2026-12-07', lines, { 102: '', 103: '1.2345' })

  expect(refusedLineId(new Refusal('invalid_request', '', { fields: ['lines[1].qty'] }), body, lines)).toBe(103)
  expect(refusedLineId(new Refusal('over_available', '', { line_no: 1, available: '30' }), body, lines)).toBe(101)
  expect(refusedLineId(new Refusal('invalid_period', '', {}), body, lines)).toBeNull()
})
