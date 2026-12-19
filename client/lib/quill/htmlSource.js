// The editor's HTML as text for its source mode, and back.

const BLOCK_TAG = /\s*(<\/?(?:p|h[1-6]|ul|ol|li|div|blockquote|pre|table|thead|tbody|tfoot|tr|td|th|br)\b[^>]*>)\s*/gi

/** One block a line, list items indented under their list. */
export function formatHtmlSource(html) {
  return html
    .replace(/(<\/(?:p|h[1-6]|li|ul|ol)>)\s*/g, '$1\n')
    .replace(/(<(?:ul|ol)\b[^>]*>)\s*/g, '$1\n')
    .replace(/^<li\b/gm, '  <li')
    .trim()
}

/**
 * The text as HTML for the editor: without the line breaks and indents around blocks, which the
 * editor would otherwise keep as text (quillPatches.js reads every text node as it is). Spaces
 * between words and inline tags stay.
 */
export function readHtmlSource(text) {
  return text.replace(BLOCK_TAG, '$1').trim()
}
