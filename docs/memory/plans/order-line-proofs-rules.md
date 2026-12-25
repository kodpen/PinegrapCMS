---
name: order-line-proofs-rules
description: Plan order-line-proofs, the rules every step keeps: versions and states, who answers and how, when a line and an order wait, shipping, reminders, the file, what is stored
---
## How do versions and states run?
- A proof belongs to one order line. Versions count from 1 on each line. States: `sent`, `approved`, `changes`, `replaced`; strings checked in code.
- A new version turns the line's open one (`sent` or `changes`) into `replaced`. An answer is given once and to the newest version only; an older link says that a newer proof exists and shows it.
- A version is evidence: its file, note and answer are never edited or deleted by staff. A proof sent by mistake is replaced by the next version.
- After an approval staff may still send a new version; the line waits again and the buyer is told why in the note.

## Who answers, and how?
- The buyer, by the signed link in the mail or signed in as the order's owner, with no account asked. The link is signed for the line, opens the newest version and ends when the order is cancelled.
- The answer keeps the name typed, the words and the time; no address of the visitor's device.
- Staff who manage commerce may approve for the buyer ("Approve for the buyer"), with a note; it is stored as theirs and the buyer is mailed that it was done.
- At most 10 answers an hour for one line.

## When does a line wait, and what follows?
- A line waits while it was sold as marked (`order_items.proof_required`, written when the order completes; owner, poll 514) and no version is approved, or while its newest version is `sent` or `changes`. An order waits while a line of it does. The product's mark of today is never read: lines from before the step never wait, and a changed switch touches new orders only.
- A marked marketplace line that the marketplace reports as shipped no longer waits: what has been sent waits for nobody.
- It is shown, never an order status: the badge on the orders list, View Order, the order view widget and the API's answer read one function.
- A line that waits is not shipped: the shipping screens and the label doors refuse it and say why; who manages commerce may ship it all the same with a reason, written to the activity log.
- An order with a marked line rings the bell for commerce staff when it completes ("A proof is to be sent").
- The reminder goes to the buyer after the days set while a version is `sent`, at most as often as set, and stops with an answer, a new version or a cancelled order.

## What is stored?
- Owner (2026-12-25, poll 497), in the open version's step: `order_item_proofs` (`order_id`, `order_item_id`, `version`, `file_id`, `note`, `status`, `sent_by`, `sent_at`, `answered_by`, `answer_name`, `answer_note`, `answered_at`, `reminded_at`, `reminders`, `updated_at`; unique on the line with the version, keys on the order and on `updated_at` with the id), InnoDB. `products.proof_required` TINYINT UNSIGNED NOT NULL DEFAULT 0.
- The file is a row of `files` in a folder no visitor reaches; it opens for who may open the order and for the link's holder, through the one question every file door asks.
- The two settings are `config_text` rows.

## What else holds?
- Every order with an e-mail address, counter sales and marketplace orders too; with no address only staff approve.
- Mails in the order's language, every text through `lang()`; the API and MCP reach whatever the panel does.
- An erasure of the buyer follows the order's own rule; the proofs' files go with the order's files.
