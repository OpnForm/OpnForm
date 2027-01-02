// The text and highlight color pickers of the rich text toolbar.
//
// Quill's own palette makes black the "no color" swatch, so black pasted from Google Docs can
// only be told apart from no color by looking. This palette starts with a swatch of its own for
// no color (false), shown as a bar above Quill's 35 colors, and black is just a color.
const QUILL_COLORS = [
  '#000000', '#e60000', '#ff9900', '#ffff00', '#008a00', '#0066cc', '#9933ff',
  '#ffffff', '#facccc', '#ffebcc', '#ffffcc', '#cce8cc', '#cce0f5', '#ebd6ff',
  '#bbbbbb', '#f06666', '#ffc266', '#ffff66', '#66b966', '#66a3e0', '#c285ff',
  '#888888', '#a10000', '#b26b00', '#b2b200', '#006100', '#0047b2', '#6b24b2',
  '#444444', '#5c0000', '#663d00', '#666600', '#003700', '#002966', '#3d1466',
]

export const TOOLBAR_COLORS = [false, ...QUILL_COLORS]

/**
 * Quill shows the selected text's color in the picker only when it is one of the palette's;
 * any other (pasted text keeps its color, such as the light grey of a page in dark mode) left
 * the picker looking as if the text had none, so nobody knew to take it off. This shows it.
 */
export function showUnlistedColors(quill) {
  const pickers = (quill.theme.pickers || []).filter(picker =>
    picker.container.classList.contains('ql-color') || picker.container.classList.contains('ql-background'))
  if (!pickers.length) return

  const update = () => {
    const range = quill.getSelection()
    const formats = range ? quill.getFormat(range) : {}
    pickers.forEach((picker) => {
      const format = picker.container.classList.contains('ql-background') ? 'background' : 'color'
      const value = formats[format]
      // Quill's toolbar selects no option when the value is not in the palette.
      if (typeof value !== 'string' || picker.select.selectedIndex !== -1) return
      const label = picker.label.querySelector('.ql-color-label')
      if (label) {
        if (label.tagName === 'line') label.style.stroke = value
        else label.style.fill = value
      }
      picker.label.classList.add('ql-active')
    })
  }
  // After the toolbar's and the pickers' own updates, which are registered first.
  quill.on('editor-change', update)
}
