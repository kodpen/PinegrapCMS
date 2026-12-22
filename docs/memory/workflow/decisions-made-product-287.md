---
name: decisions-made-product-287
description: Decisions made, product part 287 (2026-12-22, architect): backup folder warning, "order received" line, Import Users consent, quiz answer length, an offer's deleted product, erased address in ERP logs
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-286.md`. These are the architect's readings of earlier owner decisions, asked by the coordinators on 2026-12-22.

## What does a site do when its cloud backup folder changes with its address? (#17989)
- The folder is still named from the site's address. The Backups card warns when that name differs from the folder last used and offers two buttons; nothing is deleted or switched by itself.
- Refused: following the old folder silently. A copy of the site on a trial address would then prune the live site's backups.

## What does a customer see after an order when the cart is opened again? (#17982)
- For 30 minutes the session's last completed order draws one line, "Your order was received", with the receipt's link, above the cart and the checkout, empty or not. The same session only; the receipt page keeps its own access rule.

## Does Import Users follow the consent rule of Import Contacts? (#17935)
- Yes, the rule of `decisions-made-product-281.md`: no Opt In column means not opted in, the switch is off by default, a consent line is written when it is on, and the result counts them. One function serves both screens.

## How long may a quiz's right answer be? (#17884)
- `form_fields.quiz_answer` stays 255 characters. The box says what does not fit and never cuts a typed answer. A longer column is a schema change: the owner's, a candidate after launch.

## What is an offer whose required product was deleted? (#17969)
- It fits no cart: `validate_offer()` and `check_upsell()` refuse it, and Edit Offer says which product is gone. No schema, the offer's row is not changed.

## Is an erased person's address taken out of ERP log lines of another title? (follow-up of #18103)
- Adds to "What does an erasure do to ERP log lines?" of `decisions-made-product-284.md`. In the send sentences of `erp_audit_log` an address that equals one of the erased person's known addresses (case and outer spaces aside) is replaced whatever title the row carries; the rest of the row stays.
- It stays where a living account, contact or user carries the same address (two accounts sharing a bookkeeping address): those rows are counted on the erase screen's summary.
- An address the person changed before the erasure, kept in no record, cannot be found; the summary says so without a number.

Related: docs/memory/workflow/decisions-made-product-284.md, docs/memory/workflow/decisions-made-product-281.md, docs/memory/erp/erp-audit-erased-person.md
