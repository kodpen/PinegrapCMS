---
name: decisions-made-product-283
description: Decisions made, product part 283 (2026-12-22): an order that sells private folder access opens the account whatever the checkout's switch says; a quiz form gives its grants only to those who pass
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The parts before: `decisions-made-product-282.md` (the live theme's file, written with its fix) and `decisions-made-product-281.md`.

## What happens when private folder access is bought without an account? (owner, 2026-12-22, agent channel poll, message 5243, #17809)
- Before: with auto-registration off on the checkout page, or with the address belonging to an account that is not verified, the order was paid, nobody got the access and neither the buyer nor the store was told.
- Asked with three choices: the order opens the account; the checkout asks for an account before payment; as today with a notice to the store. Owner: "Sipariş hesabı açsın".
- Decided: an order with at least one line whose product grants private folder access opens the account as auto-registration does, also when the checkout page's switch is off, in both completions (the checkout and the payment service's message). An order with no such line follows the switch.
- The address has no account: the account is made, the access given, the buyer gets the mail that sets a password. A verified account: the order joins it (`decisions-made-product-232.md`) and the access is given.
- An account that is not verified: the order completes as a guest order, nothing is given; the order screen says the access waits and why, the store's bell tells it once, staff give it by hand. Nothing gives it later by itself.
- Before payment a visitor who is not signed in reads one line on the checkout: an account will be opened for this e-mail address.
- Not decided here: a guest order joining an account opened later.

## Does a quiz form give its grants to a visitor who did not pass? (owner, 2026-12-22, agent channel poll, message 5289, #17885)
- Before: the pass percentage decided the result shown and a course lesson's gate only; membership, private folder access, the contact group and the offer went to every submission.
- Asked with three choices: only those who pass, on every form; a setting on the form, on for new forms and off for today's (a column); as today. Owner: "Yalnız geçen alsın, bütün formlarda".
- Decided: on a form with a pass percentage, those four go only to a submission whose score reaches it. The form's e-mails go to everybody. A form without a pass percentage does not change. Running forms follow at the update; no setting, no schema.
- Architect: one function answers "this submission passed", the one the result and the lesson gate read. A form with a pass percentage and no question that has a correct answer gives as today, and its settings say so. Someone who fails and later passes gets them at the passing submission; staff editing a submission gives and takes nothing.

## How is a quiz question with several right options read? (architect, 2026-12-22, #17884)
- Correct Answer takes one right option a line; one line reads as before. On a multiple choice the ticked options must equal the right ones exactly, so ticking every box no longer counts. A typed or single choice answer matches any line.

Related: docs/memory/commerce/order-completion-account.md, docs/memory/designer/custom-form-model.md
