---
name: switch-acts-later-hunt
description: Bug hunt of the choices that act later (2026-12-29, #23544), on an order, a sent form, a mail; what it fixed, what agreed when tried, what was only read, what stays untried
---

## Which choices are these?
- Those that change nothing when the page is drawn: they act when an order is placed, a form is sent or a mail goes out. The ones a page shows at once are in `switch-does-nothing-hunt.md`.

## What was fixed?
- The checkout widget's panel showed defaults for settings the page itself carried, so what the panel said was not what the order did. It shows the page's own until the widget sets them (`designer/checkout-widget-stored-settings.md`).
- A form whose choices had e-mail addresses but no notification address wrote to nobody. The addresses of the choices are enough (`designer/custom-form-choice-mail.md`).
- The password reset mail took the widget's own subject only together with the widget's own text (`designer/account-email-pages.md`).
- The message after a form's submission could not be emptied: the old one came back on publishing (`designer/custom-form-email-and-confirmation-fallbacks.md`).
- Empty boxes of a form's mail settings did not say what is sent instead; they name it in grey (same file).

## What was tried and agreed with its words?
- Orders: required fields, shipping, gift, offers, account made, terms, stock and notices on the classic cart, checkout, express order and order preview and on the checkout widget, by real orders.
- Forms: enabled, both mails, contact group, double opt-in, membership days, account made, private access, offers, quiz, return type, another page by contact group, by real submissions.
- Campaign profiles on "Custom Form Submitted": at once, after days or hours, at a time of day, switched off, HTML page or plain text, sender, reply address, BCC, purpose, a follow-up after another campaign; the mails read as handed to the mail program.
- A commercial campaign carries the address and the preferences link and goes only to a contact who opted in; the Plain Text Footer is put into the body box of a new campaign or profile, not added at sending.

## What was only read?
- Settings › Commerce by its readers in code; the page after a new password and the sign-in page of the password widgets.
- The Workspace's notices, quiet hours and daily digest have hunts of their own (`workspace/quiet-hours-hunt.md`, `workspace/workspace-daily-digest-hunt.md`).

## What stays untried?
- Settings › Bookings by making bookings; the Workspace's channel, board, automation, calendar, queue and time switches; Max. a run and the switch of the campaign job; a person's own notice switches.
- The order form, billing, shipping, account invoices and e-mail preferences widgets, the wishlist's number of results; of a form: save for later, files and the API door.

## What was seen and left?
- A PO number posted by hand is stored on the order though the page does not ask for one.

Related: docs/memory/ui/switch-does-nothing-hunt.md, docs/memory/workflow/bug-hunt.md
