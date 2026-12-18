---
name: decisions-made-product-252
description: Decisions made, product part 252 (2026-12-18): a prototype link's "Publish only after approval" hold stays when the link expires and ends when the link is revoked (poll 306)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## When does "Publish only after approval" stop holding a draft without an approval? (owner, 2026-12-18, agent channel poll 306, channel message 3556)
- What was found (the prototype approval hunt, #16312): `pg_proto_approval_hold_pick()` skipped a link that was revoked or had expired. A draft nobody approved became publishable when the link's time ran out, with nobody doing anything; a designer could also revoke the link and publish without role 0's "Publish anyway".
- Asked with three choices: expiry keeps the hold and a revoke ends it (the architect's recommendation), neither ends it, both end it as built.
- Owner (2026-12-18): "Süre dolunca kalkmasın, iptalle kalksın".
- So: an expired link that asks approval with the publish rule holds its drafts as an open one does. A revoked link holds nothing, as before.
- Why the two differ: an expiry is silent, time passing is not an approval. A revoke is done on purpose by a person and is written to the Site Log.

## What follows from it?
- The Publish sheet's "Waiting for approval" row says that the link has expired and that revoking the link releases the hold.
- Role 0's "Publish anyway" with its reason stays as it is.
- Every writer of a draft going live reads the same hold, so the scheduled job leaves such a draft a draft at its time.
- Not chosen: "İkisinde de kalkmasın" (only an approval or role 0 would release a draft); "Olduğu gibi kalsın".
- Not built on 2026-12-18; given out as one fix after #16312. The PR that builds it corrects `designer/prototype-approval-hold.md` and removes this line.

Related: docs/memory/designer/prototype-approval-hold.md, docs/memory/designer/prototype-approval.md, docs/memory/designer/designer-publish-sheet-held-row.md, docs/memory/designer/designer-prototype-share-links.md
