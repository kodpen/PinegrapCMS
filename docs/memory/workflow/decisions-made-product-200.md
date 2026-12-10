---
name: decisions-made-product-200
description: Decisions made, product part 200 (2026-12-10): the Visits tile counts every visit and says in a line under it how many saw no page
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-199.md`.

## Does the Visits tile count a visit that showed no page? (owner, 2026-12-10, channel message 1416, after issue #14755)
- Yes. The tile counts every visit as it does today, and a quiet line under it says how many of them saw no page ("N of them saw no page"). He chose "Hepsini saysın, ayrıca söylesin" over counting only visits that showed a page and over leaving the tile without the line.
- What such a visit is: one that ended on a page not found, a redirect or a closed page, so no page view was written for it. On a live site 459 visits of seven days were of this kind.
- Before: these visits were also counted as entrances of the home page (issue #14755, fixed in PR #14789, which does not touch the tile).
- Why: the figure stays comparable with the earlier periods and with the other counters; the line says why visits and page views do not match.
- The line is a small screen step of its own, given out after #14789 has landed.
