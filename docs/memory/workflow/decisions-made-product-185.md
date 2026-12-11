---
name: decisions-made-product-185
description: Decisions made, product part 185 (2026-12-08): lists and the Details panel take the drawn modern look; a row's SEO analysis shows in the panel whichever cell is clicked
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-184.md`.

## How do the lists and the Details panel look? (owner, 2026-12-08, agent channel poll 74, message 1063)
- Asked first with a drawing of 14 px rows and plain row buttons (poll 71, message 1049). Owner: "tabloları biraz daha modernize edelim".
- Asked again with `ui/list-modern-drawing/` (removed once built; in git at `592ad1f18a`) (shown as messages 1061 and 1062): yes as drawn (proposed), still more modern, or only the SEO rule.
- Owner: "Evet, böyle".
- Decided: every list on the table driver and its Details panel are built as `ui/list-modern-drawing.md` tells them.
- For running sites: only the look changes; no column, setting or stored value.

## Where does a row's SEO analysis show? (owner, 2026-12-08, the same polls)
- Owner (poll 71): "seo detayları sayfalarda row detay kısmında çıkmıyor, seo process tıklanınca çıkıyor bu tutarsız, her sayfa ve üründe row neresi tıklanırsa tıklansın detay alanında seo bilgisi de çıksın".
- Decided: on the Pages and Products lists the SEO analysis is part of the Details panel, shown with the row whichever cell was clicked. It replaces the rule of 2026-11-13 that the analysis loads only on a click on the score (`ui/list-seo-details.md`); the analysis stays in the panel, with no drawer, as decided then.
- The architect's reading, not his words: showing a row reads the stored analysis and does not recalculate; Refresh score recalculates. Why: today the fragment recalculates on every load, and a walk down a list with the arrow keys would recalculate every row it passes.
- The work: the finished plan `list-modern`.

Related: docs/memory/ui/list-modern-drawing.md, docs/memory/ui/list-seo-details.md, docs/memory/ui/details-panel-rule.md
