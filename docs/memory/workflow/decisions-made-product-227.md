---
name: decisions-made-product-227
description: Decisions made, product part 227 (2026-12-13): deleting a region that pages place by its name stays as it is, with no count of the places, no warning and no refusal; not filed as a bug
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-226.md`.

## What happens to the places that show a region when it is deleted? (owner, 2026-12-13, agent channel poll 122, message 2119)
- How it came up: part 222 settled the rename of a menu or a region and said the delete was not asked (`decisions-made-product-222.md`). The hunt of ad regions had left the same line open (`designer/ads-ad-regions-hunt.md`).
- What the code did when he was asked: common, designer, dynamic, login and ad regions are placed by name in page styles, regions and widgets. Delete on Edit Common Region, Edit Designer Region, Edit Dynamic Region, the login region screen and the ad region screen confirms only "WARNING: This … will be permanently deleted."; it counts no place, and every place naming the region shows nothing afterwards. A delete is not undone.
- Asked: leave it as it is; let the confirmation count the places and delete anyway; refuse to delete a region that is placed.
- His answer: the first choice, "Olduğu gibi kalsın".
- Decided: nothing is built. A region's delete saves as it does today: no count of the places, no warning, no refusal for being placed.
- The two refusals that exist stay: an ad region that still has ads, and a common region made a shared component while its component exists (`decisions-made-product-20.md`).
- Architect's reading (2026-12-13): the question named the five region kinds; a menu's delete was not asked.

## What does this mean for a bug hunt or an audit?
- A place that shows nothing after its region was deleted is the known behaviour, not a finding: no `bug` issue, no fix in a hunt's PR.

Related: docs/memory/workflow/decisions-made-product-222.md, docs/memory/designer/ads-ad-regions-hunt.md, docs/memory/ui/common-dynamic-regions-hunt.md
