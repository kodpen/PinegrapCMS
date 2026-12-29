---
name: put-back-whole-hunt
description: Bug hunt (2026-12-29) of what does not come back whole when a record is put back: bins, archives, undo, reopened orders and documents, things switched on again; what was fixed, what read clean
---

## What was the area?
- Everything that takes a record away and gives it back: the Recycle Bins, the archives, Undo, a cancelled order, booking, return or invoice opened again, and a user, key, flow, webhook or subscription switched on again. Earlier: `records-restored-from-bin-hunt.md`, `ui/older-version-hunt.md`.

## What was fixed (PR #23448)?
- Undo of Publish or Unpublish of a product group switched every product under it, also those that were off before: `commerce/product-group-status-switch.md`.
- Undo and Redo of a quick edit in the Catalog Manager wrote the old stock or price over a sale or a change made meanwhile: `commerce/catalog-edit-hunt.md`.
- A mailbox switched on again answered weeks-old customer mail with the automatic reply: `workspace/mail-status.md`.

## What read clean, tried on a sandbox?
- A draft with a publish time, binned and restored: its folder and name come back; the job skips it in the bin and publishes it at the next run after the restore, if the time has passed. Whether a restore should clear that time is the owner's call (`designer/page-revisions-schedule-hunt.md`).

## What read clean in code only?
- Order restored: stock, gift cards, points, commissions, referral, reviews, folder access, membership days, tickets, places, key codes, waiting mails.
- Payment, return and refund undo; ERP remainder, expense and invoice repeats, purchase order opened again, pack reopened.
- Quote opened again: guarded by status and invoice, its expiry notice is sent anew.
- A bank line set aside and brought back after its payment was entered by hand says the books already have it and offers "Match it".
- Campaigns, SMS campaigns, flows, user's scheduled action switched on again: missed ones paused and asked, or run once.
- Reminders and review requests: one stamp per stage, an old order gets none at the return.
- Labels, departments, templates, channels, mail and guest rooms, task covers, dashboard cards, contact photos, imports, Data table rows and tables.

## What was left?
- A variant restored after another took the same options gives the set two of them.
- A file the disk refuses to rename at the restore keeps its `pgbin_` name.
- Undo of a day moved in My calendar sends the old day without a comparison (the notice stays 8 seconds).

## What was not looked at?
- Collection item revisions, content proposals reverted, offers and experiments switched on again, gift card campaigns resumed, a design trial taken back.
