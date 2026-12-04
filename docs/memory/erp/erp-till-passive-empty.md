---
name: erp-till-passive-empty
description: A till is set to passive only when empty: the refusal on the Status field of Open a Till and the till edit screen, why (a passive till is in no total), what an already passive till does
---

## When can a till be set to passive?
- Only while its balance (the opening figure being saved plus every movement) is exactly zero. Otherwise the Status field of the till edit screen (`edit_erp_till.php`) and of Open a Till (`add_erp_till.php`) shows "This till still holds money. Move it to another till with a transfer before setting this one to passive." ("Bu kasada hâlâ para var. …").
- A card or bank till below zero (still owing) is refused the same way: the debt is settled with a transfer first.
- The rule is `erp_till_passive_refusal($stored_active, $active, $balance)` in `includes/erp/cash.php` (pure, `tests/erp_receipt_till_hunt_test.php`). Open a Till asks it as if the till were active, with the opening figure as its balance.

## Why?
- A passive till is left out of the Cash and Bank total (active tills in the base currency), the cash forecast and every till picker. Taking off a till that still held money dropped that money out of every summary while it was still there; the expense repeat fault #1079 was the same blind spot.

## What does a till already passive do?
- It is saved as it is, whatever its balance: no stored row is rewritten. Making it active again is always allowed, and then it is emptied with Transfer before it is taken off again.
- Deleting is unchanged: only a till with no movements can be deleted.

Related: docs/memory/erp/erp-till-inactive-payments.md, docs/memory/erp/erp-till-below-zero.md
