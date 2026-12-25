---
name: api-connected-accounts-renewal-refused
description: Connected accounts, "Renewal refused" (TikTok Shop, #19426): a refusal with the provider's own number once the access token's time is over; the row stays active, how it is kept, shown and cleared
module: connect
---

## When does an account read "Renewal refused"?
- TikTok Shop refuses a renewal with a number and a message, never `invalid_grant`. Which numbers mean that the permission is gone is not documented, so none is listed and none is guessed.
- Architect (2026-12-25, #19426): refused with TikTok's own number while the access token's time is over, the account reads "Renewal refused" with TikTok's words and offers Connect again. While the token is still good, nothing changes on the screen's state.

Related: docs/memory/api/api-connected-accounts-renewal.md, docs/memory/api/api-connected-accounts-stopped.md
