# Provider limits make a generation wait, not fail

Pixelforge allows 3 generations at a time, 60 requests a minute and 500 generations a day, for the
whole account. Reaching a limit says nothing about the user's generation, so it stays queued and
is sent when the limit allows, even if that is the next day. A generation fails only when the
provider definitely refuses it, or is overloaded several times in a row.

To avoid spending the per-minute limit on retries, the app counts its own generations at the
provider and sends the oldest waiting one only when a slot is free. A limit response pauses all
sending until the time the provider gives.

## Considered Options

- **Retry each generation on a timer and give up after a while.** Simpler, but every retry counts
  against the per-minute limit, and a user's generation would fail for a reason they cannot fix.

## Consequences

- A waiting generation keeps its estimate reserved, so a user can cancel one that has not been
  sent yet.
- The count is only a guide: other environments share the account, so the provider's own limit
  response still has to be handled.
