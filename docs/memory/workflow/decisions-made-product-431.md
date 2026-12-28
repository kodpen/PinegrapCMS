---
name: decisions-made-product-431
description: Decisions made, product part 431 (2026-12-28): the keeper's publishing after reading the web, a bank statement line's currency, a marked product on the return form, a mailing list's text
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-430.md`.

## When does a run publish by itself what it wrote after reading the web? (architect, 2026-12-28)
- In 2026.11.0, as the owner decided (`decisions-made-product-422.md`). The step that brings the rules lands with the switch shut: an article written after reading the web waits for a person's yes, and the keeper's own drafts are not touched by it.
- The switch is opened by a PR of its own, one line, once three things are true: the reading call, the rules and the step with the mail at once and the pause at a take-back are on development; the 24 planted orders were tried again on a sandbox built from that development, with the same result; whoever the owner names has tried the duty on the dev site.
- Tried on a sandbox with 24 planted orders: none applied.

## What holds once it is open?
- One article a run, in the place the permission names, with links only to the site and the sources it read.
- A mail at once, whatever the person chose for the summary; one press takes the article back and pauses the duty.
- The day's ceiling and the trial week, as the plan has them (`plans/site-keeper-publishes-alone.md`).

## Does the second check need another model than the writer's?
- No. It would shut out a site with one assistant, against the owner's decision. Where a site has a second one, its use for the check is weighed after the release.

## Which currency is a bank statement's line in? (architect, 2026-12-28, #22681)
- The nearest to the amount first: the line's own cells (the Currency column, the amount's cell, its number format), then the heading of its amount column, then the title above the table, then the bank account's own.
- So an empty cell of the Currency column follows a heading or title that names another currency: the line is left out, counted and named. With no such heading or title it is the account's own. The rest of the rule: `decisions-made-product-419.md`.
- Why: a line left out is seen and named before the person confirms; an amount booked in the wrong currency is silent.
- The dollar sign is the own sign of the pesos too (MXN, ARS, CLP, COP, UYU, DOP, CUP): an account in one of them is not asked about it.

## What does the "no right of withdrawal" mark do on the customer's return form? (architect, 2026-12-28, #22696)
- It closes a change of mind there as on the withdrawal page, whatever the shop's own return period is: that period is the shop's promise for its goods in general and is not stretched over a product the shop marked.
- A fault is never closed: a marked line stays offered with the reasons that are the shop's fault alone (`pg_return_reason_is_fault()`), until the same last day as every other line. With another reason it cannot be named, and the form says why in the withdrawal page's words.
- One function answers for My Account, the API's customer rules and the order view; staff take any return. A deleted product's line keeps the right.
- Open after the release: a setting by which a shop's own period also covers marked products.

## Does a customer see a mailing list's text on E-mail Preferences? (architect, 2026-12-28, #22657)
- Yes, on both layouts, as 2026.4.10 showed it and as the box's label in the panel says; an empty text leaves no line. It had been hidden with no decision behind it, and a site that updates keeps what its customers saw.
- The sample list's text is rewritten for customers on new sites alone.

Related: docs/memory/plans/site-keeper-publishes-alone.md, docs/memory/workflow/decisions-made-product-422.md, docs/memory/commerce/product-withdrawal-mark.md
