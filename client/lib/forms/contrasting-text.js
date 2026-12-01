const MINIMUM_TEXT_CONTRAST = 4.5

export function contrastingTextClass(background, {
  branding = false,
  preferWhite = false,
  translucentDarkThreshold = 0.45,
  translucentDarkClass = 'text-neutral-900',
} = {}) {
  if (!background) return branding ? 'text-white' : 'text-neutral-900'
  // Older forms can store CSS color strings that the editor does not produce.
  // Keep their original white text when the color cannot be evaluated here.
  const match = /^#?([\da-f]{6})([\da-f]{2})?$|^#?([\da-f]{3})$/i.exec(background)
  if (!match) return 'text-white'
  const [, fullHex, alpha, shortHex] = match
  const hex = fullHex || shortHex
  const isTranslucent = alpha && alpha.toLowerCase() !== 'ff'
  if (isTranslucent && branding) return 'text-white'

  const channels = hex.length === 3
    ? Array.from(hex, digit => digit.repeat(2))
    : hex.match(/.{2}/g)
  const [red, green, blue] = channels.map(channel => {
    const value = parseInt(channel, 16) / 255
    return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
  })
  const luminance = 0.2126 * red + 0.7152 * green + 0.0722 * blue
  // Transparency depends on the surface behind the button. Preserve the
  // previous foreground for these colors until that surface is known.
  if (isTranslucent) return luminance > translucentDarkThreshold ? translucentDarkClass : 'text-white'
  const whiteContrast = 1.05 / (luminance + 0.05)
  if (preferWhite && whiteContrast >= MINIMUM_TEXT_CONTRAST) return 'text-white'

  const blackContrast = (luminance + 0.05) / 0.05

  return blackContrast >= whiteContrast ? 'text-black' : 'text-white'
}

export function contrastingFormButtonClass(background, options) {
  const textClass = contrastingTextClass(background, { ...options, preferWhite: true })
  const hoverTextClasses = {
    'text-black': 'hover:text-black',
    'text-white': 'hover:text-white',
    'text-neutral-900': 'hover:text-neutral-900',
  }

  return `${textClass} ${hoverTextClasses[textClass]}`
}
