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

### Provider messages

**Usage**:
The token counts the provider reports for a successful generation.
_Avoid_: consumption, tokens used

**Webhook event**:
One message from the provider about a change to a generation. It is the same event however many
times it is delivered.
_Avoid_: webhook, callback, notification
