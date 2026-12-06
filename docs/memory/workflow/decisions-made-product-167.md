---
name: decisions-made-product-167
description: Decisions made, product part 167 (2026-12-05): robots.txt never lists a noindex page; the tag and the X-Robots-Tag header keep it out of the results
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-166.md`.

## Does robots.txt list the pages marked noindex? (owner, 2026-12-05, agent channel poll 51, message 641)
- Found on the first live site running the 2026.11.0 beta (#13079): `robots.txt` printed a `Disallow` line for every noindex page, so a page meant to be reached only by its link (an offer page whose address carries the customer's name and a secret key, and its translation) was shown to anyone who read the file.
- Until now the decisions list held this as a known trade-off: the noindex switch wrote the tag and the `Disallow` line both, though a crawler never fetches a blocked page and so never reads its tag.
- Asked with three ways. Owner: "robots.txt'ye hiç yazılmasın".
- Not chosen: "Sayfa başına seçilsin" (a switch "also block in robots.txt" on the page screens, a new `page` column); "Olduğu gibi kalsın" (the addresses stay visible, the site owner moves a secret page elsewhere).
- Decided: `robots.txt` never lists a noindex page. A noindex page stays out of the results by its `noindex` tag and its `X-Robots-Tag` header, and out of the sitemap as before. Built by #13087.

## What does it change for running sites?
- The update takes these lines out of `robots.txt`. Crawlers fetch those pages again, read the tag and keep them out of the index.
- What the operator wrote into the extra `robots.txt` content is kept as it is; a page the operator wants blocked there is written there by hand.
- No schema change, no setting, no new switch.

## What are the architect's readings, not his words?
- The entry replaces the "known trade-off" line of `decisions-made-product.md`; a `Disallow` line for a noindex page is now the fault, not its absence.
- The rule is about the lines the noindex switch wrote. The other lines `robots.txt` prints (`visitors/robots-txt-disallow-rules.md`) are not touched by it.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workflow/decisions-made-product.md, docs/memory/visitors/page-noindex-switch.md, docs/memory/visitors/robots-txt-disallow-rules.md
