---
name: decisions-made-product-481
description: Decisions made, product part 481 (2026-12-30, owner poll 13513): a connected system may open a personal data erasure request over the API in 2026.11.0; a person decides it in the Privacy centre
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-480.md`.

## May a connected system open an erasure request over the API? (owner, 2026-12-30, poll 13513)
- Before: a request about personal data reached the request box from My Account, the public form, staff or a marketplace's notice; the privacy API only read (`api/api-privacy-routes.md`).
- How it came up: the API's customer delete was described as the road for an erasure request received outside the panel and erased no personal data; the sentence and the erase were corrected the same day (#23743).
- The ways offered: after the release (recommended); in this version, before the cut; not built.
- Owner: "Bu sürüme girsin".
- Decided: a connected system opens the request and a person decides it in the Privacy centre; written before the cut of 2026.11.0. Built by #23768: `api/api-privacy-routes.md`. Not in the owner's yes and not built: other kinds of request, and answering, erasing or refusing over the API.
- Not covered by the yes: other kinds of request over the API; answering, erasing or refusing over the API.
- Running sites: nothing changes until an administrator gives an application the new scope.

Related: docs/memory/workflow/decisions-made-product-143.md, docs/memory/core/privacy-requests.md
