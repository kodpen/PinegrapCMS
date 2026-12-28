---
name: dance-school-hunt
description: Bug hunt of a dance school's new term (2026-12-28): two children of one parent, monthly fees, a full class, the show, class photographs; fixed, read clean, left
---

## What was followed?
- The weeks around 1 January at a dance school on one sandbox: a parent with two children, a second parent, a teacher (one calendar), an assistant (one folder) and the office. The term and a monthly fee are products with a form per child (name, birth date, a doctor's note as a file, a consent for photographs); the class and the show are calendar events with tickets.
- Real orders by offline payment, the mails read from a mail sink. No card was charged.

## What was fixed (PR #22676)?
- A File Upload field of a product's form was drawn by no cart or checkout with an own layout file, the starter site's among them: with a required file no order could be placed. Now every layout draws it (`cart-product-form-file-field.md`).
- Two children's fees on one order open the same class folder. When one of the two PayPal profiles ended, the folder closed for the other child too, though still paid for (`order-cancel-folder-access.md`).

## What read clean, tried on the sandbox?
- The second child cheaper by an offer; the receipt and its mail name each child with birth date, note and consent.
- A full class says so and takes an address; the cancelled order's place sends one mail to who waited.
- Two free tickets a family by a code, at most two a date; kinds share the places; the door list and its CSV name the child and who booked, and answer 403 for another calendar's event.
- A costume with a proof: the mail's signed link opens the proof, a wrong token answers 404; the picture itself opens for the buyer and the office alone.
- Photographs of a class: file, small copies, WebP, gallery, site search, sitemap, RSS and folder view for a visitor, a parent of another class, the teacher and the assistant. In the File Manager the assistant cannot list, find, open, copy, move or zip what lies in the other class's folder.
- A doctor's note opens for its buyer and order staff only, also for someone with a right on the folder it lies in.
- Orders, contacts, subscriptions and reports refuse the teacher and the assistant.

## What was only read in the code?
- A fee that begins on the 31st and its next dates; skipping a month (offered only for goods that are sent; a pause is the way for a lesson); a later first charge.

## What was left, and why?
- Not tried: a card that expires and the renewals themselves (no payment service on the sandbox), the door check without a connection, a trial lesson as an appointment, reminders, the ERP invoice at the year's end, the Workspace (off).
- By design: a folder sold for a number of days adds up for two children in one class (days x quantity), so it stays open longer after the last payment; an ended profile ends the membership whatever else is paid; a date of a series ticket cannot be moved alone.

## Tests?
- `tests/bundle_part_forms_asked_test.php`, `tests/product_access_grants_test.php`.

Related: docs/memory/commerce/yoga-studio-hunt.md, docs/memory/commerce/sports-studio-two-months-hunt.md, docs/memory/commerce/language-school-hunt.md
