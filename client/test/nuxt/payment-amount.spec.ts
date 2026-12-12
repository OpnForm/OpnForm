import { describe, expect, it } from 'vitest'
import { matchesPaymentAmount } from '~/lib/forms/paymentAmount'

const mention = '<span mention="true" mention-field-id="total">Total</span>'
const fallback = '<span mention mention-field-id="total" mention-fallback="0&lt;br&gt;10">Total</span>'

describe('payment amount parity with CreatePaymentIntentRequest::resolveAmount', () => {
  // Expected minor units from MentionParser::parseAsText followed by toMinorUnits.
  it.each([
    ['0<br>10', null, 1000],
    [' 0 \n 0 <div>10</div>20', null, 1000],
    ['0\\n10', null, 1000],
    ['<ul><li>0</li><li>10</li><li>20</li></ul>', null, 1000],
    ['&lt;p&gt;10&lt;/p&gt;&lt;p&gt;20&lt;/p&gt;', null, 1000],
    [mention, '<p>10</p><p>20</p>', 1000],
    [mention, '<h3>0</h3><div>10<br>20</div>', 1000],
    [mention, '<b>1</b><i>0</i><br>20', 1000],
    [mention, '0\\n10', 1000],
    [mention, '1&#48;.075', 1008],
    [mention, ['1,025', '20'], 102500],
    [mention, { Tarif: '10' }, 1000],
    [mention, { 'Row 50': null, Tarif: ' 10.075 ', Extra: '20' }, 1008],
    [mention, { First: false, Second: true, Third: '20' }, 100],
    [mention, [null, false, '10', '20'], 1000],
    [mention + '<br>10', true, 1000],
    [fallback + '<br>20', {}, 2000],
    [mention + '<br>10', 0, 1000],
    [fallback, '   ', 1000],
    [fallback, null, 1000],
    ['<script>999</script>10', null, 1000],
  ])('matches %s with answer %j', (amount, total, expected) => {
    const matches = (paid: number) => matchesPaymentAmount({ amount, currency: 'EUR' }, { total }, { amount: paid, currency: 'eur' })
    expect(matches(expected)).toBe(true)
    expect(matches(expected + 1)).toBe(false)
  })

  it.each(['00', '0.00', '0 USD', '0&nbsp;', '-5'])('retains the first non-empty line %s', prefix => {
    expect(matchesPaymentAmount({ amount: prefix + '<br>10', currency: 'EUR' }, {}, { amount: 1000, currency: 'eur' })).toBe(false)
  })
})
