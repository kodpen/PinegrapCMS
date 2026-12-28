---
name: assistant-answers-true-hunt
description: Bug hunt over plans/assistant-answers-true.md (AT1-AT9): what an assistant's tools and cards say of amounts, names, dates, undoing and screens; what was fixed, what read clean
---

## Which area was hunted?
- What the tools hand Pinegrap AI and what a change card shows, field by field: amounts (`assistant-money-told.md`), labels (`workspace-change-field-labels.md`), record names (`workspace-change-record-title.md`), days (`assistant-weekdays-told.md`), the way back (`assistant-card-way-back.md`), one job one card (`assistant-one-job-one-card.md`), inner words (`assistant-answer-inner.md`) and the screen's button (`assistant-screen-named.md`).

## What was fixed? (#22697, 2026-12-28)
- Undo of a record an agent made deleted for good what a person had written on it since: `agent-tiers-hunt.md`.
- An account's balance was told without its side, a credit limit of nothing as an amount, and a Canadian order in a US dollar store as "$100.00": `assistant-money-told.md`.
- A card told in a later turn gave bare hundredths, raw JSON and codes ("payment"); a deletion's card listed every field as null.
- A card on a deleted record of a kind without a tag was named "#18"; now "Deleted record", as a tag says it (`ws_ai_store_name_of()`).
- A step that did not run was told later as "stale" alone, without the reason on the card: `assistant-talk-cards-read.md`.
- A report's button opened its screen on that screen's own days, not on those of the answer: `ui/assistant-panel-cards.md`.
- A page read as a visitor never told what a field holds, so a filled search box was "empty" (#22694). `pg_visitor_field_holds()` tells text, search and long text and the chosen option; any other kind and a secret "holds a value, not read". What is secret: the watched screen's rule, `PG_VISITOR_FIELD_SECRET` = `SECRET_NAME` of `pg_assistant_watch.js` (a test compares them).
- Of 20 products switched off, all in the 100 rows on the screen, 15 were said to be on it: the watched screen's text reads 50 rows of a table and said only "Rows not read: 50" at its end. Now the table's line says how many are read, and the end that the rest stand on the screen too.

## What read clean? (tried in a sandbox)
- Undo field by field, 20 kinds: put back; refused after another edit of the same field; another field's later edit kept. Only spaces and line ends at the end of a text are not put back.
- A chain that stops halfway: the card and the channel's line say of each step whether it ran and why not. A deletion for good says so before Apply; a group with members refuses its undo with the reason.
- Orders in EUR, JPY and USD with discount, tax and shipping; accounts, invoices, quotes, purchase orders, expenses, tills, cheques; the sales, VAT, profit, aging, cash flow and forecast reports. A cut list says how many of how many.
- Cards in Turkish and German: labels, choices, warnings. Two records of one name differ by kind, balance or SKU; a renamed one shows its new name.
- Buttons: a made-up screen, a gone record and a screen or record the reader may not open give none (administrator, manager, a user of the Workspace alone).
- `my_day`, `plan_board`, `volunteer_shifts` with rows of their own, the asker in another zone than the site: days in the site's zone.

## What is left?
- `worked_on` of `time_entries` and `volunteer_hours` has no weekday beside it (#22712), and a card of a deleted record still offers Apply, which then says the record is gone (#22713).
- `assistant-reads-drawn-page.md` still says "form fields without values": to be corrected once #22574, which rewrites that line, has landed.
- What a real model makes of these words was not tried.
