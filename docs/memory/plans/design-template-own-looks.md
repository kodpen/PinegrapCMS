---
name: design-template-own-looks
description: Plan (owner 2026-11-07): block families in their own source files (B0), Launch as an Apple-like product page (L1-L3), then a polishing round for every template
---

## What is it?
- The rule `designer/design-template-own-look.md` (decision: `workflow/decisions-made-product-37.md`) applied to every template: its sector sections become a palette block family, its home and signature pages are rebuilt on them, with motion where it fits, version raised. Order of the rest: [[design-template-own-looks-order]].
- Claim as `[plan:design-template-own-looks] <step> — <topic>`; about 1,000 product lines each; memory in `designer/` (one file per family, `designer-blocks-<family>.md`).

## Which steps are done?
- Done: B0 #8022, L1 #8052, L2 #8077, L3 #8094, G1 #8082, G2 #8082. Family files: [[designer-block-family-files]]; Launch: [[designer-blocks-launch]], `designer/design-template-launch.md`.

## Where does it start?
- Nowhere: the polishing round is finished (2026-12-08); [[design-template-own-looks-order]] names every template's PRs. What follows is `plans/template-second-round.md`.
- The owner's line of 2026-11-11 ([[design-template-owner-line]]) takes `appstudio` and `dealership` first, ahead of the order file, as bolder pages with motion.
- Owner (2026-12-06, agent channel message 809): "işçi sınırları 11 karşımdaki geçerli değil bu günki kurallarla ilerleriz". The round has no worker count of its own: its steps are taken like any other plan step.

## What does every polishing step check with the theme?
- Owner (2026-12-06, agent channel message 805): "bazı şablonlar temaya göre hiç değişmiyor".
- The step opens its template on a sandbox in each of its three suggested palettes and its two looks (`designer/design-template-theme-suggestions.md`), light and dark: the home page and every page it rebuilds.
- A colour, corner, line or shadow that stays the same under another look or palette is fixed in the same PR, by the classes of `designer/designer-block-theme-colours.md` and `designer/designer-block-theme-surfaces.md`; no fixed colour class comes back (`designer/design-template-theme-colours.md`).
- The PR's "Screen check" names the pairs it opened and what it fixed.
