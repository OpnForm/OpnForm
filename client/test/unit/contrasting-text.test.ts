import { describe, expect, it } from 'vitest'
import { contrastingFormButtonClass, contrastingTextClass } from '../../lib/forms/contrasting-text'

describe('form button text contrast', () => {
  it.each([
    ['#3B82F6', 'text-black'],
    ['#fff', 'text-black'],
    ['#000000ff', 'text-white'],
    ['#88888800', 'text-white'],
    ['#FFFFFF77', 'text-neutral-900'],
    ['black', 'text-white'],
    ['rgb(0, 0, 0)', 'text-white'],
  ])('uses the expected text color for %s', (background, textClass) => {
    expect(contrastingTextClass(background)).toBe(textClass)
  })

  it('preserves the branding foreground for a translucent color', () => {
    expect(contrastingTextClass('#FFFFFF77', { branding: true })).toBe('text-white')
  })

  it('preserves the scale foreground for translucent colors without changing opaque contrast', () => {
    const scale = { translucentDarkThreshold: 0.55, translucentDarkClass: 'text-black' }
    expect(contrastingTextClass('#BBBBBB00', scale)).toBe('text-white')
    expect(contrastingTextClass('#FFFFFF77', scale)).toBe('text-black')
    expect(contrastingTextClass('#3B82F6', scale)).toBe('text-black')
  })

  it.each(['#3B82F6', '#437DDB'])('preserves the background and uses black text on %s', (background) => {
    expect(contrastingFormButtonClass(background)).toBe('text-black hover:text-black')
    expect(contrastingFormButtonClass(background, { branding: true })).toBe('text-black hover:text-black')
  })

  it('preserves custom button backgrounds and their readable foreground', () => {
    expect(contrastingFormButtonClass('#fff')).toBe('text-black hover:text-black')
    expect(contrastingFormButtonClass('#14263c')).toBe('text-white hover:text-white')
  })

  it('prefers white for buttons at 4.54:1 even when black has more contrast', () => {
    expect(contrastingTextClass('#4371DB')).toBe('text-black')
    expect(contrastingFormButtonClass('#4371DB')).toBe('text-white hover:text-white')
    expect(contrastingFormButtonClass('#4371DB', { branding: true })).toBe('text-white hover:text-white')
  })

  it('uses black when the white contrast only reaches 4.5:1 after rounding', () => {
    expect(contrastingFormButtonClass('#4372DB')).toBe('text-black hover:text-black')
  })
})
