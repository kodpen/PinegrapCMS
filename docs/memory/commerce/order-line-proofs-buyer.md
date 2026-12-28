---
name: order-line-proofs-buyer
description: The buyer's side of an order line's proofs: the page proof.php and its signed link, who opens a proof's file, the block "Proofs" of the classic order view, the mails and who calls them
module: order_proofs_buyer, order_proofs_mail
---

## Where does the buyer answer a proof?
- On `proof.php`: by the signed link of the mail, or without it signed in as the order's account. Nobody signed in and no link: the sign-in screen, then back. A wrong, cut or foreign link and a line that is not there read the same (404); a right link of a cancelled order says so (410), while its owner still reads the page, which then promises nothing more. A line refunded or returned in full: the link and the owner both read the page, with no form. `pg_order_proof_opened_by()` decides.
- It shows the line's newest version whatever mail was opened; the link's `version` (unsigned) only makes it say that there is a newer one.
- While a version waits: the file, the shop's note, the name, the words, "Approve" and "Ask for changes". Once answered it is read-only, with the earlier versions under it.
- The form's first button is unseen and has no answer, so the Enter key in the name box approves nothing. It works without JavaScript.
- The same answer sent twice (double click, second tab) is no fault and is mailed once. A version whose file is gone cannot be answered.
- `pg_order_proof_buyer_check()` says whether an answer would be taken, `pg_order_proof_buyer_answer()` takes it, mails the shop and rings its bell: the page and the storefront API ([[order-line-proofs-storefront]]) both.
- A shop switched off (Enable Commerce) has no such page (404) and the order's page gives no link to it.

## Who opens a proof's file?
- Whoever may open the order (staff who manage orders, its account, the visitor who has just placed it) and the holder of the line's link, whatever the folder allows: reason and door `order_proof` of `pg_file_open()`.
- `proof.php` keeps the link's mark, not a yes, in the session (`software.order_proof_links`, the last 20 lines); each file checks it again, so it ends when the order is cancelled.
- Only a file with `files.attachment = 1` is asked about: every sender of a proof must write that mark (`pg_pfu_copy_file()` and `pg_pfu_place()` do). (confirmed 2, 2026-12-26)

## Which mails are there, and who calls them?
- `pg_order_proof_mail_sent($proof_id)`: whoever called `pg_order_proof_send()`. `pg_order_proof_mail_approved($proof_id)`: whoever called `pg_order_proof_answer()` as staff. Both false when no mail went; `pg_order_proof_mail_problem($proof_id)` says why (`address`, `page`, `closed`): tell the person.
- `pg_order_proof_mail_reminder($proof_id)`: the general job alone, which counts it first ([[order-line-proofs-reminder]]).
- `pg_order_proof_mail_answer($proof_id)`: the page itself, to the addresses the receipt is copied to (Commerce e-mail address, the product's receipt BCC), in the staff's language.
- The buyer's go to `pg_order_mail_address()` in the order's language; the link carries it.
- A site without a key of its own mails the unsigned address, which asks for the order's account; without one no mail goes.

## What does the order's page show?
- The classic order view has the block "Proofs" before "Returns", for the order's account alone. `pg_order_proof_buyer_rows()` gives the rows; the designed order view reads the same ones ([[order-line-proofs-widget]]).

Related: docs/memory/commerce/order-line-proofs-reminder.md, docs/memory/commerce/order-line-proofs-widget.md, docs/memory/commerce/order-line-proofs-model.md, docs/memory/platform/file-copy-chat-attachments.md
