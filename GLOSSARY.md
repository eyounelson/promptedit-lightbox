# Lightbox

An app where signed-in users generate images through an AI provider and pay for each one in
credits. The operator pays the provider per token and adds a markup.

## Language

### Generating

**Generation**:
One image a user asked for, from the moment they submit it until it is successful or failed.
_Avoid_: job, request, image, order

**Provider**:
The outside AI service that makes the image. Pixelforge is the only one.
_Avoid_: vendor, gateway, model

**Successful**:
The final state of a generation whose image was made. Pixelforge calls this "succeeded".
_Avoid_: succeeded, completed, done

**Failed**:
The final state of a generation that made no image, whether the provider rejected it, gave up
on it, or never took it. A failed generation has no price.
_Avoid_: errored, rejected, cancelled

### Money

**Provider cost**:
What the provider bills the operator for one generation, worked out from its token usage and
rates.
_Avoid_: cost (on its own), spend, provider fee

**Markup**:
The share of the provider cost the operator adds on top. It is 25%.
_Avoid_: margin, fee, commission

**Price**:
What the user pays for one generation: the provider cost plus the markup.
_Avoid_: charge, spend, fee, cost

**Estimate**:
The price quoted before a generation is submitted: the price at the highest token counts the
provider documents for that generation.
_Avoid_: quote, expected price

**Credits**:
The money a user holds in the app to pay for generations. One credit is one US dollar.
_Avoid_: balance (for the unit), tokens, coins

**Balance**:
The credits a user holds: the sum of their purchases and payments.
_Avoid_: wallet, funds, account

**Purchase**:
Credits a user buys in a pack of $5, $10 or $25. It raises the balance.
_Avoid_: top-up, deposit, charge

**Payment**:
The price of a successful generation, taken from the user's balance once. A failed generation
has no payment.
_Avoid_: charge, spend, debit, fee

**Reserved**:
The sum of the estimates of a user's generations that are not final yet.
_Avoid_: held, pending, on hold

**Available**:
The balance minus what is reserved. A generation can be submitted only when its estimate is no
more than this.
_Avoid_: free credits, spendable

**Profit**:
What users paid minus the provider cost, over the same successful generations.
_Avoid_: margin, earnings, revenue

### Provider messages

**Usage**:
The token counts the provider reports for a successful generation.
_Avoid_: consumption, tokens used

**Usage report**:
The provider cost the provider says it billed per UTC day, by the day each generation completed,
for one API key.
_Avoid_: invoice, statement, bill

**Webhook event**:
One message from the provider about a change to a generation. It is the same event however many
times it is delivered.
_Avoid_: webhook, callback, notification

### Running the app

**Admin**:
A user who may see the admin report and Horizon. The demo admin is made with `php artisan demo-users:setup`.
_Avoid_: superuser, staff, operator (for the user)

**Match**:
Our provider cost for a day, or for the range, equals the provider's usage report to the
nanodollar. Anything else is a mismatch.
_Avoid_: reconciled, balanced, OK
