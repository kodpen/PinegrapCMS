---
name: workspace-bulk-update-rules
description: Bulk update rules (bulk.php, #12739): money never lowered to zero, over 1000 records refused, sample only of records one may change, text change refused at Apply without Pinegrap AI
---

## Can a bulk decrease make a product free?
- No. `ws_bulk_new_value()`: an `add` with a negative value or a negative `percent` on a `money` field that would end at or below zero (after rounding, `round` whole included) returns null, so the record is counted "left as they were", as `pg_bulk_price_change()` refuses it in the panel (`commerce/product-bulk-price-edit.md`).
- Before (#12739): the result was clamped to 0, so "subtract 10.00 from every price" made every cheaper product free. A count (`int`, stock quantity) still stops at 0; a percentage of it is rounded, never cut: 100 by 15% is 115 (it was 114, #22605).

## What is a changed amount rounded to?
- The shop currency's smallest unit (`pg_shop_money_step()`): whole amounts in yen or Chilean peso, else hundredths; `round` whole always whole units (`commerce/typed-whole-amounts.md`).

## How many records may one bulk change reach?
- At most `WS_BULK_MAX` (1000). `ws_bulk_input()` refuses more with `ws_bulk_reach_refusal()`: "This reaches N records; one bulk change takes at most 1000. Narrow it…", for a scope that matches more and for a list of ids longer than that. `ws_bulk_guide()` tells Pinegrap AI the ceiling.
- Before (#12739): the card and its confirmation said "2500 records", Apply wrote the first 1000 by id, and the next proposal reached the same 1000 again, so the rest were out of reach; a longer list of ids was cut without a word.

## What if more records match at Apply than when the card was made? (#22610)
- An update takes what it reaches then. `ws_bulk_start()` refuses the whole when that is over 1000, and a delete when more match than the card said: nobody agreed to delete the new ones. The card turns failed with the reason and nothing is written.

## What if a named record changed or went before Apply? (#23520)
- A value given for each record (operation `values`): the card keeps a mark of what each held (`spec.was`, `ws_bulk_was()`); one that holds something else at Apply is left as it is and named "Changed after this was proposed…", as a single change is. set, percent and add work on the present value.
- Of a card that names its records (scope `ids`, `values`), those deleted, binned or no longer empty count as left as they were, and the card and its message say how many (`ws_bulk_gone()`).

## Which records does the card's sample show?
- Only those `ws_change_allowed()` lets the person change (`ws_bulk_sample()`): with the user role, no page or file of a folder they may not edit and no event of another calendar. Contacts were already left out by `ws_bulk_match()`. The count still includes such pages, files and events; Apply leaves them out ("left as they were").

## When is a text change refused at Apply?
- `ws_bulk_start()` refuses a `generate` change when `ws_bulk_generate_ready()` is false (Pinegrap AI switched off or without its application since the proposal), before any record is taken; the card turns failed with the reason.
- Before (#12739): every slice asked three times with no answer and the change ended "applied" with nothing written.

Related: workspace-bulk-step.md, workspace-bulk-create.md, commerce/product-bulk-price-edit.md
