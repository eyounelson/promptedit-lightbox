# Provider limits make a generation wait, not fail

Pixelforge allows 3 generations at a time, 60 requests a minute and 500 generations a day, for the
whole account. Reaching a limit says nothing about the user's generation, so it stays queued and
is sent when the limit allows, even if that is the next day. A generation fails only when the
provider definitely refuses it, or is overloaded several times in a row.

Each generation has its own send job. The provider declares its limits: how many generations it
runs at once, and a rate limit that every job calling its API goes through. A job that is refused
for now records when it will try again and why, then releases itself until that time.

## Considered Options

- **One job that drains a waiting line, with a shared pause.** It makes fewer requests when many
  generations wait, because one refusal stops all sending. It was built first and replaced: the
  claim, release and pause rules were harder to explain than the requests they saved.

## Consequences

- A generation can be cancelled only before its first send attempt. After that the provider may
  hold it, even when the answer was a refusal or was lost.
- Every waiting generation asks the provider for itself, so several of them waiting on one limit
  cost one request each per retry.
- Other environments share the account, so the provider's own limit answers still have to be
  handled, whatever the app counts.
