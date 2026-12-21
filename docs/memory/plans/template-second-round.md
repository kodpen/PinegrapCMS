---
name: template-second-round
description: Plan (2026-12-08): the shipped design templates follow the chosen look (fonts, button corners, palette colours), then get the 2026.11.0 features they still lack; two arms, the rules of each
priority: 2
---

## Why is there a second round?
- Owner (2026-12-06, agent channel message 805): some templates do not change with the theme at all; once the remaining template steps are done, add what the templates still lack of the features new in 2026.11.0 (booking, donations, the product catalogue and the others) and make one polishing round of templates that work rightly with the theme.
- Owner (2026-12-08, `workflow/decisions-made-product-184.md`): the chosen look gives the fonts and the button corner; a template's own fonts show only under its own first look.
- The review behind it (sandbox, 2026-12-08): [[template-second-round-templates-1]] and [[template-second-round-templates-2]], one line a template. Steps: [[template-second-round-steps]].

## What does the theme arm change in a template?
- Fonts: the User Styles name the template's fonts only under its own first look and with no look; every other look gives its own. The site, the canvas and the preview write the look's key on `<html>` as `data-pg-look` (step TS1); no column, no change to a look's stylesheet.
- Corners: no `rounded-pill` or `rounded-0` on a button, a badge or a chip. A template whose character is that corner lists a look that has it first (`designer/design-template-theme-suggestions.md` and its test follow).
- Colours: a status colour class used as the brand colour, or any other fixed colour the step meets, is tied to the palette; what says a status keeps its colour (`designer/design-template-theme-colours.md`).
- Each template is opened on a sandbox in its three palettes, its two looks and one look far from its own (Paper for a pill template, Pill for a square one), light and dark, at 1440 and 390 px; the PR body names what was opened.
- Its `version` rises by a patch, its `designer/design-template-<name>….md` says what changed, and it leaves the pending list of the test TS1 adds.

## What does the feature arm add?
- By the rules of the first round (`designer/design-template-refresh-rules.md`): installed designs unchanged, switched on never off, samples only where the site has none, only parts the product already has.
- In every template that has them: its own product cards show the old price and the lowest price line (`__reference_price`, `__reference_label`, `commerce/product-reference-price-storefront.md`); a shop template links the guest tracking page (`track_shipment.php`); a calendar gets sample events (step TF1's key); a shop template missing `commerce` in `features` gets it.
- The template's own candidates are on its line of the review. The owner may strike or add a line until its step is claimed.

## What does the plan leave out?
- No new template. The picker of looks and palettes (install, New design, the designer's Theme pane) is drawn and asked apart.
- A range of days (hotel, carrental, travel, campsite, ferry, marina), a queue link and live chat: the product has no part a template can place; named, not built.
- The polishing round: its steps are in `plans/design-template-own-looks-order.md`, all landed by 2026-12-08.

## How do the two arms meet in one file?
- A template's feature step waits for its theme step, and both wait while another PR holds the template's files (`workflow/claim-work.md`).
- Claim as `[plan:template-second-round] <step> — <templates>`.

Related: docs/memory/designer/design-theme-look-and-palette.md, docs/memory/designer/design-template-own-look.md, docs/memory/workflow/coordinator-no-plans.md
