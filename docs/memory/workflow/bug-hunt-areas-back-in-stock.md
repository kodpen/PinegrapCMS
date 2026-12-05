---
name: bug-hunt-areas-back-in-stock
description: Second bug hunt of back-in-stock notices (sign-up, sending, retry, withdraw, 2026-12-05): one fault fixed (Stop waiting missed a signed-in visitor's own address), what was read clean and what was left
module: stock_notify
---

## What was looked at?
- `stock_notify.php` and `includes/fn/stock_notify.php`: the request and its statuses, the throttle and token order, the `inventory.changed` listener and its payload (`quantity` is all locations together), claim then send, the SMS / WhatsApp / device branches, the unclaim retry, the event waiting list's request and sender, the withdraw, the "Stop waiting" offer and hidden form, forget hooks and the trim.
- The first hunt of the area: `bug-hunt-back-in-stock-notices.md` (PR #10712); nothing it fixed was repeated.

## What was fixed?
- "Stop waiting" for a signed-in visitor took back only the rows carrying the account id. A request made as a guest with the same address (or another typed address) answered `already`, the button said "You will get no message about this product.", and the mail still went.
- Now `pg_stock_notify_withdraw()` takes the address typed (the account's when none is typed) and the account's rows, the same rows that answer `already`; products and event dates alike. A guest could already take those rows back with the address, so nothing new is allowed (`commerce/back-in-stock-withdraw.md`).

## What was left, and why?
- `already` answered for a mobile number that waits under another address: "Stop waiting" takes back by address or account, so that row stays. Rare (one number, two addresses, one product); left, since taking back by a number typed would let anybody stop another's text.
- One address on a guest row and an account row whose inline mail fails on the first and goes on the second: the first waits again and may mail a second time later. Only without the mail job and with a passing failure; left.
- The XHR withdraw does not forget the session's offer; the hidden form it prints is invisible and harmless.
