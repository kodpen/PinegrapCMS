---
name: decisions-made-product-437
description: Decisions made, product part 437 (2026-12-28): what reprices when a customer changes a subscription; the Site keeper's emergency step that turns the maintenance page on at a file integrity alert
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-436.md`.

## What reprices when a customer changes a subscription? (architect, 2026-12-28)
- A change of the form's answers alone is no change of what is bought: the amount stays, and an increase already told stays told. Else a corrected note could raise the amount.
- Another product or quantity is priced at the customer's own price on the day of the next charge, by the renewal's own functions; older price notices are void for it.

## Which alert may turn the maintenance page on by itself, and when is it built? (owner, 2026-12-28, agent channel message 12039; the shape: architect, #22770)
- Owner (2026-12-29, agent channel poll 646): built now, "dosya değişti uyarısındaki bakım sayfası hemen"; step SK19 (`plans/site-keeper-steps-2.md`). On 2026-12-28 he had put it after 2026.11.0, as beta sites often report changed files.
- Architect's reading: it ships off until an administrator turns it on, which is what keeps a false alert from closing a site.
- Its shape: the Site keeper's emergency step, off until an administrator turns it on. Only the alert that files of the software were changed starts it: what a visitor or a quiet day can bring about never closes a site. The switch's row says that a file changed by hand closes the site too.
- The site itself carries it out as the alert is raised; no assistant is asked. It is a permission of the keeper as a whole ("Emergency steps"); the exception to `person_only` is for this kind and this one caller.
- It acts only while a keeper is set up, allowed and not stopped or paused. In the trial week and while the keeper does not act alone it only puts up a card. The quiet hours do not hold it.
- It cannot be turned on without a report channel and a report address; with one missing later it does nothing and the alert goes out as ever. The mail links to the card and acts on nothing.
- After a person's Undo, or the mode turned off or changed by hand, the step rests until an administrator turns it on again.
- One closing an alert. It never opens the site, never loosens a guard and never deletes.

Related: docs/memory/workspace/change-kind-maintenance-page.md, docs/memory/platform/ops-alerts.md
