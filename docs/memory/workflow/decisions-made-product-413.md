---
name: decisions-made-product-413
description: Decisions made, product part 413 (2026-12-27): the site does not follow the model behind Pinegrap AI; its security test is run once, at set-up
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-412.md`.

## Does the site learn when the model behind Pinegrap AI changes? (owner, 2026-12-27, poll 11207, message 11212)
- No. The poll asked "Pinegrap AI'ın arkasındaki model değiştiğinde site bunu öğrenebilsin mi?". He first chose "Öğrensin: servis sürümü bildirsin" and corrected it a minute later.
- Owner (2026-12-27, message 11212): "… modelinin bilmesi çok önemli değil … bu bize kalabilir". The words left out name the service's models; they stay out of memory and GitHub.
- It is the poll's option "Gerek yok; test bir kez yeter": the model behind the service is the vendor's to answer for. The site asks for no version, reads no model list daily, and repeats no test after a change behind the name.
- Nothing changes on the service's side.

## What follows for the Site keeper? (architect, 2026-12-27)
- The security test can be run with Pinegrap AI as the model, once at set-up; its result is kept without a version. It is the last part of the keeper's test step (SK14e).
- The stop after a model change (SK16) is for a site's own connected models, whose name the site knows.
- Whether that one test at set-up is dropped too is the owner's; until he says so it stays.

## What is known and not built on?
- The site keeps the one name the service's model list gives and sends it with every request; no code reads a model from an answer (`includes/workspace/ai.php`).
- If the owner later wants the site to follow the model, the service would need no change.

Related: docs/memory/plans/site-keeper-review.md, docs/memory/plans/site-keeper.md
