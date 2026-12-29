---
name: site-forms-sent-hunt-2
description: Visitor forms sent by a program nine ways each, second half (PR #23540): referral source, volunteer hours and visitor chat mended; bookings, proofs, quotes, courses, support read clean
module: contacts, volunteer_hours, widgets_volunteer_hours
---

## What did it mend?
- "How did you hear about us?" on the billing information and express order pages stored any text sent with the order and as the contact's lead source, cut to 50 characters. `pg_referral_source_liveform_check()` (`includes/fn/contacts.php`) takes a source's code or name, and an answer the site does not offer comes back to be chosen.
- The check is in three places: `billing_information.php`, `express_order.php` (the Update button) and `submit_order.php` (buying at once, which writes the billing details itself).
- Hours outside a shift that were refused ("8 h" in the hours box) came back with the day, the hours and the note empty and the form closed. The typed values are kept in the session for one drawing (`pg_volunteer_outside_typed_keep()` / `_take()`, `includes/fn/volunteer_hours.php`).
- A volunteer's note with one broken character was stored empty; the character becomes "?".
- Visitor chat called a visitor "Array" when the name or the e-mail address came as a list, and a list as the token or a file name wrote PHP warnings. `pg_chat_handle_site_action()` (`chat.php`) takes a field sent as a list as not sent.

## When is a referral source not checked?
- When the request did not hold the field: it may be filled in from the contact's old free text on a page that does not draw it, and the buyer could not correct it there. The way back from a payment gateway sends none either.
- A site with no referral sources draws no such field: an answer sent anyway is emptied and stops no order.

## What read clean?
- Moving and cancelling a booking from its link, the waiting list of a full event date, the stock notice, a volunteer's sign-up, pause and leaving, the order proof, an ERP quote's change, refusal and acceptance.
- A support request and the reply to it, a quiz, a lesson marked done, and visitor chat's start, poll, send, attachment and captcha apart from the lists above. A second press stores nothing twice.

## What stays as it is?
- Visitor chat empties an e-mail address it cannot read and says it saved: the box turns red in the browser.
- An order writes '' into a few whole-number columns (`orders.user_id`, `commission`), which gives an SQL warning and stores 0.

## What was only read, or not reached?
- Read: `pg_volunteer_calls_save()` keeps the old channel when one not offered is sent, and says it saved.
- Not reached: the waiting list of an event with ticket kinds, a payment at a real gateway.

Related: docs/memory/core/request-lists-record-forms.md
