---
name: withdrawal-online-rules
description: Plan withdrawal-online, the rules every step keeps: the doors, the two steps and their labels, the period, the receipt, what a statement holds, what staff do with it, what is stored
---
## Who can state a withdrawal, and for which order?
- Anybody who proves the order, never an account: a signed link in the order's mails, the order number with its billing e-mail (the matching and limits of the parcel lookup, the same neutral sentence), or the signed-in owner.
- Every placed order but a counter sale and a marketplace import; a business buyer is served alike, staff answer.
- Open from the order's day until the legal period (the returns' setting, by the shop's country) after the last parcel arrived, the last day included, by the dates returns read; a line that is not shipped counts from the order's day. Where no date is known it stays open: a late statement is answered by staff, a refused one breaks the law.
- A line whose product is marked as having no right of withdrawal is shown with its reason and cannot be named.

## What must the function look like?
- The link reads "Withdraw from contract here" and the second button "Confirm withdrawal", in each language the directive's own words of that language version; neither is a setting.
- Two steps, never one, never three. The buyer gives the name, what is withdrawn (whole, or lines and quantities) and where the confirmation goes; a signed-in or linked buyer finds them filled in.
- The receipt is sent at once to the address given, and to the order's own address when they differ: the name, the order, the lines, the note, the date and time with the time zone. A receipt not sent is tried again by the job and shown to staff.
- It is received whether or not the shop offers returns, before the goods leave too.

## What does a statement do?
- It is evidence: written once, never edited or deleted by staff; an erasure of the buyer follows the order's own rule.
- Its lines are held: a second statement and a return request count them as taken. The same statement sent twice within a minute is one.
- It changes no order, stock or money by itself. Staff: "Open the return" for each delivery that left (a return of source `withdrawal`, approved, with the carrier and code as an approval gives them, whatever the returns switch and period say); "Cancel the order" when nothing left; "Mark handled" with a note; "Refuse" with a reason the buyer is mailed.
- Money is due 14 days after the statement, and may wait until the goods are back or proven sent: the statement shows the day, the bell reminds once at 3 days unhandled and once at 10.
- At most 5 statements an hour for one order.

## What is stored?
- Owner (2026-12-25, poll 492), all in the open version's step: `order_withdrawals` (`order_id`, `user_id`, `name`, `email`, `whole`, `note`, `source`, `language`, `status`, `submitted_at`, `receipt_sent_at`, `handled_at`, `handled_by`, `staff_note`, `updated_at`; keys on the order, on status with the time, on `updated_at` with the id) and `order_withdrawal_items` (`withdrawal_id`, `order_item_id`, `quantity`), both InnoDB.
- `order_returns.withdrawal_id` ties a return to its statement; `products.withdrawal_exempt` VARCHAR(16), '' for a product that has the right, else the reason's code. Statuses and codes are strings checked in code.
- No address of the visitor's device is kept; the time is enough.
- The switch is a `config_text` row; nothing is read from `data/config.php`.

## What else holds?
- Off: the page answers "This page is not available." with 404, no link is printed anywhere, statements already made stay readable in the panel.
- The setting's text for the shop's terms names the function and where it stands (Article 6(1)(h)); the shop pastes it, nothing is written into its documents.
- Every text through `lang()`; the API and MCP reach whatever the panel does.
