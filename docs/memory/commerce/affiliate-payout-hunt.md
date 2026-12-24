---
name: affiliate-payout-hunt
description: Bug hunt of an affiliate from sign-up to payout (2026-12-23): the code that carries their commissions stays theirs, what each screen says of a commission, what was left
module: widgets_affiliate_sign_up, commission_list
---

## Which situation was followed?
- Somebody signs up as an affiliate, is approved, shares their link and code and brings a customer who orders; one order is refunded in part, one is cancelled; the commission is paid. Then the affiliate changes their name, is switched off and comes back.
- Played on a sandbox as the affiliate, two customers and the shop; PR #18823.

## What was fixed, and where is it written?
- The code that carries commissions stays with its affiliate, on the sign-up form and on Edit Contact; the affiliate's name and company; who is approved by itself: `affiliate-sign-up-sent-again.md`, `affiliate-approval-and-commission-edit.md`.
- The affiliate's link earns with "Record visits" off: `affiliate-code-on-order.md`.
- The badge of a refunded order, the commission's status on View Order and its print: `order-cancel-commissions.md`.

## What read clean?
- The commission's figure on three orders, one of two lines: the same on the order, the Commissions list and its totals, My Account and the paid total.
- A cancelled order's commission leaves Pending everywhere; a paid one stays paid.
- Approval by the e-mail's link, the group offer's key code, the queued mails.

## What was left?
- #18836: after the site's time zone moves west, `update_recurring_commissions()` writes every past period of a calendar profile again (tried).
- #18837: a code typed on the Express Order page and sent with the purchase button is dropped (tried).
- #18838, done: a partial refund moves no commission, and the refund that gives back the last of the money through Returns voids it (`order-returns-full-commission.md`).
- #18839, done: a switched-off affiliate sees what they are owed, and their key codes close (`affiliate-switched-off.md`).
- `edit_recurring_commission_profile.php`, View Order and its print find the affiliate's name by a plain join on the code, so a code two contacts hold (old imports) may show either name; the lists use `pg_commission_affiliate_join()`.

Related: docs/memory/commerce/affiliates-commissions-hunt.md, docs/memory/commerce/commission-list-hunt.md
