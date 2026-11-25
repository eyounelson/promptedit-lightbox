# A verified webhook is applied without asking the provider again

Our other apps treat a webhook as a hint and fetch the real state from the provider's API before
changing anything, because those webhooks are not verified. Pixelforge signs every delivery, so
once the signature and timestamp check out, the generation carried in the webhook event is applied
directly. This halves the calls made against a 60-per-minute limit.

The webhook event, the answer to the create request and a scheduled check all go through the same
step, which never moves a generation back from a final state and records its price once.

## Consequences

- An unverified request must be refused before anything is stored.
- The signing secret is as sensitive as the API key: whoever holds it can mark a generation
  successful and set its usage.
