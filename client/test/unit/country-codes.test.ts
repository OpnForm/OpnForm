import { describe, expect, it } from 'vitest'
import { getCountries, getCountryCallingCode } from 'libphonenumber-js'
import countryCodes from '../../data/country_codes.json'
import countryCodeMapper from '../../data/country_code_mapper.json'

describe('country codes of the phone input', () => {
  it('gives each country its calling code, as libphonenumber does', () => {
    const known = new Set(getCountries())
    const wrong = countryCodes
      .filter(country => known.has(country.code))
      .filter(country => country.dial_code !== `+${getCountryCallingCode(country.code)}`)
      .map(country => `${country.code} ${country.dial_code}`)

    expect(wrong).toEqual([])
  })

  it('lists every country libphonenumber knows', () => {
    const listed = new Set(countryCodes.map(country => country.code))

    expect(getCountries().filter(code => !listed.has(code))).toEqual([])
  })

  it('maps each country to its code and dial code, for the API', () => {
    expect(countryCodeMapper).toEqual(countryCodes.map(country => country.code + country.dial_code))
  })
})
