// Browser stack locations use 1-based lines and columns.
function advance (line, column, text) {
  const lines = text.split(/\r\n?|\n/)
  return {
    firstLine: line + lines.length - 1,
    firstColumn: (lines.length === 1 ? column : 1) + lines.at(-1).length,
  }
}

// Only the final HTML knows the document coordinates of scripts in an SSR
// block. Replace the request-specific placeholder on its wrapper, preserving
// its width so later columns and the original script bytes stay unchanged.
export function locateCustomCodeBlocks (html, marker) {
  let position = { firstLine: 1, firstColumn: 1 }
  let previous = 0
  return html.replaceAll(`data-opnform-code="${marker}"`, (attribute, offset) => {
    const start = html.indexOf('>', offset + attribute.length) + 1
    position = advance(position.firstLine, position.firstColumn, html.slice(previous, start))
    previous = start
    const value = `${position.firstLine}:${position.firstColumn}`.padStart(marker.length, '0')
    return `data-opnform-code="${value}"`
  })
}

export function blockScriptPosition (position, content, text) {
  const [line, column] = position.split(':').map(Number)
  if (!(line > 0 && column > 0) || !text.trim()) return
  const offset = content.indexOf(text)
  if (offset < 0 || offset !== content.lastIndexOf(text)) return
  return {
    ...advance(line, column, content.slice(0, offset)),
    widths: text.split(/\n|\u2028|\u2029/).map(line => line.length),
  }
}

export function containsBlockPosition ({ firstLine, firstColumn, widths }, lineno, colno) {
  const row = lineno - firstLine
  const column = row === 0 ? colno - firstColumn + 1 : colno
  return column > 0 && column <= widths[row]
}
