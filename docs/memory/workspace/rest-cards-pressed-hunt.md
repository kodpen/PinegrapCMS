---
name: rest-cards-pressed-hunt
description: Bug hunt of the cards two hunts left unpressed (bookings, events, products, comments, users, files, payments, e-documents, makes, flows in a chain): fixed, read clean, left (#24323)
module: assistant_panel
---

## What was walked?
- The cards `order-cards-pressed-hunt.md` and `other-cards-pressed-hunt.md` left: each held against the screen of the same action before the press, and against records, stock, letters and places after it. Proposed over the Site API with an application's key, a user's as an assistant's answer; pressed by people with and without the right.
- Letters were kept by a stand-in for `sendmail`, the e-document provider was a stand-in inside the closed network that takes, refuses or answers 502.

## What was fixed? (#24323)
- A deleted event: the card asked to refund the orders that held places and named none (`commerce/order-screen-deleted-event.md`).
- A member raised to the panel by a card met every old notification as unread (`core/new-colleague-hunt.md`).
- The deletion of a part of a bundle was taken as a card, could be pressed and then always failed (`commerce/product-off-sale-other-doors.md`).
- Cancelling a booking already over asked to tell the customer; of a visitor's hold it promised an e-mail that never goes (`assistant-chain-booking.md`).
- The answer to a product question e-mails who asked: said on the card, in a chain and on Edit Comment (`designer/product-questions-output.md`).
- The card that answers or hides a comment, or redirects an address, did not say which one (`workspace-change-names.md`).
- "Cannot be undone" stood on a cancelled campaign, which can be made ready again, and not on a day closed (`assistant-card-way-back.md`).
- The card that takes a page off the site was headed "Publish a draft"; the kind is "Page publishing" now.

## What read clean? (confirmed 1, 2027-01-01)
- Bookings: made, confirmed, moved, handed over, cancelled with an unpaid and a paid deposit order; the same hour twice; a card of a booking moved or ended since.
- An event moved or deleted with the switch on and off: who was told, once. A day closed by two cards.
- A product switched off or binned with a bundle, a marketplace listing (stock queued) and changed since.
- Money received: whole, a part, two cards on one invoice. A make entered and undone, stock back. Two presses: one write.
- An e-document taken (asked once by two cards), refused, and with no clear answer: the second card is not sent.
- A user's role and address, a channel passed on; a file's words, folder and bin.
- A flow run and paused as steps of a chain, pressed twice at one moment: one run. Only who asked may press.
- Without the right to the area: no value, no warning, no press.

## What was left?
- Another reply to an answered comment reads "old → new", yet both replies stay on the page; of a question's answer the words are changed.
- A question published together with a changed answer e-mails the earlier words: the publishing comes first in `ws_change_write_comment()` (read only).
- A comment published, or a reply, e-mails the page's watchers and the record's author; neither the card nor the Comments screen says so.
- A card keeps 255 characters of why it failed; the press shows all of it.
- Not tried: the text message of a booking or an event, a real provider, a flow's canvas as a step, a product in an open cart.

Related: docs/memory/workspace/other-cards-pressed-hunt.md, docs/memory/workspace/order-cards-pressed-hunt.md
