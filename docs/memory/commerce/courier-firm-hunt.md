---
name: courier-firm-hunt
description: Bug hunt of a small courier firm (2026-12-29, #23159): the pickup asked on the site, the riders' day, tracking by a code, a firm's month; what was fixed, read clean, left
---

## Which walk was made?
- On a sandbox at 1440 and 390 pixels, with one dispatcher and four riders: a pickup asked on the site and typed at the desk, a Data table filled by a flow, its Board, the rider's phone, the page of one submission as a tracking page, a firm's month in the ERP, a rider disabled.

## What was fixed?
- Two senders on one device: the second one's right answer to the spam question was refused, as the new session did not hold the question (`core/form-account-shared-device.md`).
- Two people on one row, or a refused cell: the drawer came back open and the reason stood in a toast behind it, so a rider took the change for saved. It is said inside the drawer now (`workspace/workflow-tables-grid-drawer.md`).

## What read clean?
- The flow added each of 26 pickups once, with the choice, day and time as sent. A second save over somebody's change is refused and nothing is overwritten.
- A save without a connection says it is not saved and keeps what was typed.
- Filtered by rider, the table's totals are those of the rider's rows. Sorting by district follows the choice list's order.
- Tracking: private by default; with the view open to everyone the code opens it in small letters and with spaces, a wrong code answers 404 and is not indexed.
- Pickups the dispatcher types for callers: each caller gets a contact and the mail; the dispatcher's own contact stays as it was.
- Sixty lines with 12.5 percent off, one line returned, a part payment: the account's balance, its statement, the aging report and the ERP dashboard agree; Profit and loss counts the return.
- A disabled rider keeps the rows already given and stands last in the person list.

## What was left, and is no fault?
- A form works out no price; a designed form takes a fee, a classic one a signature: not both.
- A flow on a row cannot write to the address in the row (`workflow/decisions-made-product-33.md`), so "picked up" goes to a channel. Changes made between two runs of the job are told one after the other.
- Data tables hold no files and change one row at a time: an ill rider's rows are given to another one by one.
- A form opened by the signed-in dispatcher holds the dispatcher's own name and address, typed over for each caller.
- There is no report of profit by customer.

## What was not walked?
- A card payment, a photo and a signature at the door, the public paper of the invoice, riders' hours and fuel as expenses, the erasure of a firm's data.

Tests: `tests/form_account_test.php`, `tests/workspace_wtable_grid_test.php`.
