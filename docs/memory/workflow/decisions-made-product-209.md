---
name: decisions-made-product-209
description: Decisions made, product part 209 (2026-12-11): rounds that make what is there easier to use (heavy forms, long help, confusing names) come before new features, as the plan panel-ease-rounds
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-208.md`.

## What did the owner ask? (owner, 2026-12-11, agent channel message 1603)
- Owner (2026-12-11): "birde yazılımda inceleme yap, yeni özellik yerine mevcut özellikleri geliştirecek birkaç tur yapalım. ayarların kolaylaştırılması, kafa karıştıracak alanların basitleşmesi. arayüzde geliştirilmesi önemli yerlerin geliştirilmesi gibi. iş olarak koordinatörlere ver. çizim olursa buradan paylaş".
- The same day (message 1590): the sessions go on with bug hunts, and steps the architect brings are given out beside them.

## What is the architect's part?
- Architect (2026-12-11): the review was a scan of 115 panel screens on the development site (fields, help texts, cards and buttons counted on each), then a read of the heaviest ones. Site Settings, the first day, the five daily jobs and the designer had their rounds (`plans/settings-tidy-census-order.md`, `ui/first-day-drawing.md`, `ui/daily-work-drawing.md`, the `designer-use-round-*` files); the record forms had only their look.
- What the scan showed: Create Page draws 233 fields, Create Product 115, Create Product Group 117, Create Contact 88, Create Shipping Method 63, Edit Featured & New Items 274; Site Settings › Accounting has 15 help texts over 180 characters; card names such as "Main Informations", "RSS Feed" over the brand and barcode fields, "User Rights" four times on one screen.
- The plan `panel-ease-rounds` gives one screen to one worker as a use round: the screen is used on a sandbox for a named job, then laid out by `ui/screen-composition-rules.md`.
- What a round never does: remove a field, change what is saved, a default, a right or the API. A field that looks dead or doubled is reported to the architect. This keeps running sites as they are (CLAUDE.md, Fixed rules 6).
- No drawing was made: each step's screen is described in words (`screen-described-in-plan.md`). A drawing made later is shared in the agent channel, as he asked.
- A second round is written from what the first one's workers list as left.

Related: docs/memory/plans/panel-ease-rounds.md, docs/memory/plans/panel-ease-rounds-steps.md, docs/memory/ui/screen-composition-rules.md
