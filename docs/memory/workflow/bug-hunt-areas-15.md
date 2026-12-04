---
name: bug-hunt-areas-15
description: Bug-hunt areas of 2026-11-29, fourth part (k1, request 3774): twelve code areas of the open version no hunt had read: passkeys, money on a form and at the till, the object store and more
---

## Why a fourth part?
- A coordinator (2026-11-29, request 3774): two places free and no plan step to give: every free step waited on a landing, on the owner or on another repository, and the areas of `bug-hunt-areas-13.md` were used up but for those held by a running step or an open PR.
- Chosen: modules of the open version that no hunt's file names, searched by file name and by topic; the ones where a fault costs money or opens a door come first.
- Order: what is still free in `bug-hunt-areas-11.md` to `-14.md`, then these from the top; the coordinator picks what no open PR and no running plan step holds. They count in the round of 30 (`bug-hunt-areas-10.md`).

## Which areas? (modules in `includes/fn/` unless a folder is named)
- `passkeys`: `passkeys.php`: a passkey added to an account and used to sign in: the challenge, the origin, the counter, whose key it is. The lockout was read by `two-step-sign-in`; this was not.
- `form-payment-step`: `form_payment_step.php`: a designed form with a fee: the amount, the return from the gateway, a form sent twice, a payment that fails.
- `counter-sale`: `includes/local_sale.php` behind `add_order.php`: prices and tax in minor units, stock taken, "pay later", who may sell.
- `order-to-invoice`: `includes/erp/order_bridge.php`, `order_flow.php`: an order turned into an invoice and walked on to its delivery note: totals, discounts and tax carried over, an order invoiced twice, the "Next" button's order.
- `price-history`: `price_history.php`: the row written when a product's selling price changes, and the lowest price of the days before a reduction that a shop shows beside it (30 days, and the 10 days of discount advertising in Turkey).
- `cart-quotes`: `cart_quotes.php`, `cart_quote.php` at the root: a list staff send a customer as a link: the token kept as a hash, the lines put into the cart at the prices of that moment, a link opened twice or after its end.
- `captcha-providers`: `captcha.php`: Turnstile and hCaptcha beside the built-in check: what a provider's refusal, silence or error does to the form.
- `visitor-notifications`: `site_push.php`: a visitor's browser signed up for the site's notifications: the subscription's row, a send to many, an address the push service no longer knows.
- `file-object-storage`: `file_storage.php`, `object_storage.php`: a file's bytes on the disk or in an S3-compatible store: the request's signature, an object that is missing, a delete, a path built from a name.
- `workspace-mail-send`: `includes/workspace/mail_send.php`: an e-mail sent from a mailbox through the mail queue: recipients, the reply's headers, attachments, a send that fails.
- `assistant-bulk-changes`: `includes/workspace/bulk.php`: one proposal of an assistant for many records: who approves, what is written, a part that fails.
- `page-experiments`: `experiments.php`, `experiments_sheet.php`: a visitor's bucket and its weights, the one running experiment of a page, the counts, a variant that is a draft page.

## What is left alone?
- What a running plan touches: the chat (CD), sheets (SC), canvases (CP), the forms' API (FP), the dashboard's cards (DP), Workspace notices (NP), the marketplaces (AZ), prototypes (PF).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-13.md, docs/memory/workflow/bug-hunt-areas-14.md
