# Money is integer nanodollars, and prices round up

Pixelforge bills in fractions of a cent and reports costs to nine decimal places, so every amount
is stored as a whole number of nanodollars (a billionth of a US dollar). A provider cost that is
not a whole nanodollar is treated as an error, not rounded. The price is the provider cost plus
the 25% markup, rounded up to the next whole nanodollar, so the operator never undercharges and is
never off by more than a billionth of a dollar per generation.

## Considered Options

- **Round each price to cents.** Familiar to users, but a 1.4-cent image would cost 2 cents, a 43%
  overcharge, and rounding down would lose money on every generation.
- **Decimal columns in dollars.** Exact in MySQL, but amounts reach PHP as strings and every sum
  needs a decimal library. Integers are exact with plain arithmetic in both.
