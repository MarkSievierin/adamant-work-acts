import { useState } from 'react'
import { api } from '../api/client'
import type { EstimateLine } from '../api/types'
import { money } from '../format'
import { decimalInput } from '../requests'
import { useLists } from '../store'
import { QtyInput, RefusalText, Tag, useAction } from '../ui'

export function EstimateTab() {
  const { estimate } = useLists()
  const currency = estimate.currency === 'UAH' ? 'грн' : estimate.currency

  return (
    <>
      <div className="bar">
        <strong>
          Кошторис: {money(estimate.total_without_vat)} · В актах: {money(estimate.acts_total_without_vat)} · Залишок: {money(estimate.rest_without_vat)} {currency} (без ПДВ)
        </strong>
        <small>Залишок: кошторис мінус акти</small>
      </div>
      <table>
        <thead>
          <tr>
            <th className="num">№</th>
            <th>Робота</th>
            <th>Од.</th>
            <th className="num">За кошторисом</th>
            <th className="num">Підтверджено</th>
            <th className="num">В актах</th>
            <th className="num">Доступно</th>
            <th className="num">Ціна, {currency}</th>
            <th />
          </tr>
        </thead>
        <tbody>
          {estimate.lines.map((line) => (
            <Line key={line.id} line={line} />
          ))}
        </tbody>
      </table>
    </>
  )
}

function Line({ line }: { line: EstimateLine }) {
  const [price, setPrice] = useState<string | null>(null)
  const { start, refusal, forget } = useAction()
  const close = () => {
    setPrice(null)
    forget()
  }
  const save = async () => {
    if (price !== null && (await start(() => api('PATCH', `/estimate-lines/${line.id}`, { price: decimalInput(price) })))) close()
  }

  return (
    <tr>
      <td className="num">{line.line_no}</td>
      <td>
        {line.name}
        <RefusalText refusal={refusal} />
      </td>
      <td>{line.unit}</td>
      <td className="num">{line.planned}</td>
      <td className="num">
        {line.over_estimate !== '0' && <Tag tone="wait">понад кошторис на {line.over_estimate}</Tag>} {line.confirmed}
      </td>
      <td className="num">{line.in_acts}</td>
      <td className="num available">{line.available}</td>
      <td className="num">{price === null ? money(line.price) : <QtyInput label={`Нова ціна, рядок ${line.line_no}`} value={price} onChange={setPrice} />}</td>
      <td className="num">
        {price === null ? (
          <button type="button" onClick={() => setPrice(line.price)}>
            Змінити ціну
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
