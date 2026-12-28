---
name: assistant-chain-quote-moves
description: A sales quote accepted, rejected, opened again and e-mailed by an assistant: what each action runs, whom the mail goes to, why it goes once, its place in a chain
---

## Which actions does the quote's kind have, and what does each run?
- `accept`, `reject`, `reopen` (no fields): `erp_quote_set_status()`, with the moves, the right and the refusals of the quote's own screen. An invoiced quote moves no more. They mail nobody; the card says so and whether the move can be taken back.
- `email` (optional `subject`, `message`): `erp_quote_mail_send_linked()` (`includes/erp/quote_links.php`), the one function the quote's screen calls too: issue the guest link, send with the PDF, then revoke the older link, or drop the new one when the mail failed.
- All of it stands in `includes/workspace/change_quote_moves.php` (`ws_quote_*`); `changes.php` holds only the keys. An invoiced quote can still be e-mailed, as on its screen (`erp_quote_mail_refusal()`).

## Whom does the mail go to?
- The person who presses sees the address in a box, filled in as the quote's screen fills its own (`erp_mail_paper_recipient()`), and can change it. Empty or wrong: refused with the reason, nothing sent. The question before the press names what stands in the box.
- The address is part of the press alone: in no field, snapshot, decision, message or tool answer. Another member of the channel reads "The person who applies it sees the address it goes to." An SMTP error is kept with "…" in the address's place.
- A switch beside it, off at first, adds a new guest link; it shows only on an open quote nobody signed, as the waiting steps before it leave the quote (#22547): elsewhere the press would be refused.
- No "Approve all", tier, leave, job or application can send it, since none of them can give an address.

## Why does it go once?
- Two presses: the change is claimed by the first, and the send takes a lock per quote.
- A chain continued after a break: a mail of the quote that went after the chain was proposed counts as done (`ws_quote_already()`). One that is still queued is not taken for sent and is not sent again either.
- A mail that failed stops the chain at that step with the reason. The steps before it stay, and the press can be made again with another address.

## How do the moves stand in a chain?
- "Write the quote, mail it" and "accept it, make the invoice" are one card each. A step is judged on the quote as the steps before it leave it (`ws_quote_chain_followed()`, `ws_quote_left()`).
- A step needs the one before it only when the quote as it is now would refuse it.
- For a quote not written yet the address comes from the account of the step that writes it.

## What does the assistant know?
- `can_now` of a quote: invoice, accept, reject, reopen and email, each possible or why not (`ws_quote_now()`), with no address.

Tests: `tests/workspace_change_quote_moves_test.php`, `tests/erp_quote_links_test.php`.

Related: docs/memory/workspace/assistant-chain-return-quote.md, docs/memory/workspace/assistant-chain-apply.md, docs/memory/workspace/workspace-change-choices.md, docs/memory/erp/erp-quote-guest-link.md
