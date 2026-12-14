// The answers of the API. Quantities and money are decimal strings and must stay strings.

export interface EstimateLine {
  id: number
  line_no: number
  name: string
  unit: string
  price: string
  planned: string
  confirmed: string
  in_acts: string
  available: string
  over_estimate: string
}

export interface Estimate {
  id: number
  object_name: string
  currency: string
  vat_rate: string
  total_without_vat: string
  acts_total_without_vat: string
  rest_without_vat: string
  lines: EstimateLine[]
}

export interface Volume {
  confirmed_work_id: number
  line_id: number
  qty: string
  over_estimate_qty: string | null
}

export interface Proposal {
  id: number
  kind: 'work' | 'extra' | 'question' | 'duplicate' | 'correction' | 'none'
  status: 'pending' | 'confirmed' | 'rejected'
  source: 'model' | 'import' | 'engineer'
  line_id: number | null
  qty: string | null
  unit: string | null
  approximate: boolean
  description: string | null
  reason: string | null
  decided_at: string | null
  related: { id: number; message_id: number; external_id: string } | null
  confirm_line_id: number | null
  unit_differs: boolean
  volume: Volume | null
  extra_work_id: number | null
}

export interface Message {
  id: number
  chat: string
  external_id: string
  author: string
  author_name: string | null
  author_role: string | null
  sent_at: string
  text: string | null
  attachments: string[]
  forwarded_from: { author: string; sent_at: string } | null
  forward_of: { id: number; external_id: string } | null
  status: 'pending' | 'done' | 'failed'
  processed_by: 'model' | 'import' | 'engineer' | null
  error: string | null
  proposals: Proposal[]
}

export interface Run {
  id: number
  status: string
  model: string | null
  created_at: string
  started_at: string | null
  finished_at: string | null
  error: string | null
  saved: number
  failed: number
  skipped: number
}

export interface Runs {
  not_processed: number
  runs: Run[]
}

export interface RunMessage {
  id: number
  chat: string
  external_id: string
  outcome: string
  error: string | null
}

export interface Act {
  id: number
  number: number
  date_from: string
  date_to: string
  status: string
  next_statuses: string[]
  vat_rate: string
  total_without_vat: string
  vat: string
  total_with_vat: string
  created_at: string
  sent_at: string | null
  agreed_at: string | null
  cancelled_at: string | null
}

export interface ActLine {
  line_no: number
  line_id: number
  name: string
  unit: string
  qty: string
  price: string
  amount: string
}

export interface ExtraWork {
  id: number
  proposal_id: number
  message_id: number
  external_id: string
  description: string
  unit: string
  qty: string
  note: string | null
  created_at: string
}

interface MessageContent {
  author: string
  sent_at: string
  text: string | null
  forwarded_from: { author: string; sent_at: string } | null
}

export interface ImportResult {
  new: number
  skipped: number
  forwards: number
  forwards_without_original: number
  conflicts: { chat: string; external_id: string; stored: MessageContent; received: MessageContent }[]
  counted_forwards: { original: string; forward: string; line_no: number; qty: string; unit: string }[]
}
