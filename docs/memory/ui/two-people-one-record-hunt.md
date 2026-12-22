---
name: two-people-one-record-hunt
description: Bug hunt of two people on one panel record at once (2026-12-22): old forms giving back an unsubscribe, a right, an offer, an event; what read clean, what was left
module: user_write
---

## What was looked at?
- One record open in two signed-in sessions, saved in the first and then in the second: orders, returns, products, offers, gift cards, key codes, contacts, users, submitted forms, pages, menus, calendar events, ERP invoices and receipts.
- A text field where the last save wins is no fault. A fault is an old value that does harm: consent, a right, a price, a stock, a status, an e-mail.

## What was fixed?
- Edit Contact: a person who unsubscribed, or left a group, while the screen was open was subscribed and put back in by a save of a phone number, and so was every contact with that address. The form posts `opt_in_was`, `contact_group_<id>_was` and `contact_group_opt_in_<id>_was` (`pg_contact_form_was_fields()`); `pg_contact_form_keep_unmoved()` puts a switch nobody moved back to what is stored.
- Edit User: the save writes the role, every right and every folder anew, so an old form gave back a right, a role or a disabled account, and dropped an access bought meanwhile. It posts `rights_was`; another digest refuses the save (`user-screens-refused-save.md`).
- Offer editor: an offer switched off meanwhile was given to customers again. `enabled_was` travels in the state; `_pg_offer_enabled_kept()`.
- Edit Calendar Event: an event unpublished meanwhile (a colleague, the unpublish job) came back on the site. `published_was`; `pg_calendar_event_published_kept()`.
- Tests: `tests/two_people_one_record_test.php`; each case also run on a sandbox.

## What read clean?
- Orders: cancel (one guarded UPDATE, the second answers "already"), Payment Received (`paid_at = 0` in the UPDATE), restore, Mark as shipped (read again before the write), a shipment on a cancelled order, a full refund and a refund by lines.
- Returns: every move posts the status it showed (`commerce/order-returns-stale-moves.md`).
- Gift cards (balance, notes, expiry), key codes (Enabled; an offer code renamed meanwhile is refused with a message), a product's stock, an event's remaining spots, a user's reward points: each has its `_was` guard.
- Menus: the posted parent is checked against the menu as it is now, Save Order refuses a stale tree. A record deleted meanwhile answers "not found" on every screen read.
- ERP: receipts, allocations, invoice issue and cancel run under row locks and read the status again; a payment typed by two people is two receipts, held to the invoice's open amount.

## What was left?
- In files open PRs held: #17897 (an old order screen deletes a tracking number and the shipped quantity), #17898 (the same partial refund sent by two people), #17899 (an old product form puts the price back and switches the product on), #17900 (an old page form moves the page out of its private folder).
- Edit Submitted Form writes the status the form was opened with, so a record taken back meanwhile is completed again and its e-mails go out twice: a change of its own, the file being held by #17894.
- Two "Mark as shipped" in the same second can both mail the customer: the check and the write are not one step.
- No notice says that somebody else has the record open: a product decision, not built.

Related: docs/memory/commerce/product-stock-edit-was.md, docs/memory/commerce/gift-card-balance-edit.md, docs/memory/ui/calendar-event-edit-screen.md
