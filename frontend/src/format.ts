// Only cuts and joins strings. Date would move a time into the time zone of the browser, and Number would lose digits.

export function date(value: string): string {
  return value.slice(0, 10).split('-').reverse().join('.')
}

export function dateTime(value: string): string {
  return `${date(value)} ${value.slice(11, 16)}`
}

/** "5860.14" is "5 860.14" with a space that does not break the line. */
export function money(value: string): string {
  return value.replace(/\B(?<!\.\d*)(?=(\d{3})+(?!\d))/g, ' ')
}
