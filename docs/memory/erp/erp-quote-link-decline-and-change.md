---
name: erp-quote-link-decline-and-change
description: The quote guest page's "Decline the quote" and "Ask for a change" (#20556): the lock, where the note is kept, the limit, who is told, erp.quote.change_requested, customer_answer in the API
---

## What may a customer do on a quote's page besides signing? (#20556)
- "Ask for a change" (a note is required): the quote stays open, the link alive. "Decline the quote" (a note is optional): the quote goes to rejected, the link is used up. Before, the page only took a signature, and a customer who did not want the quote left no word.
- A line at the page's foot gives the e-mail address quotes are sent from (`erp_reconciliation_sender()`) and the organization's phone as a link that dials (`platform/organization-phone.md`); a revoked or unknown link shows none. The phone in Settings › Bookings is for bookings.
- Code: `includes/erp/quote_answers.php`; `erp_quote.php` posts `act` (`decline`, `change`), `note`, `t`, `d` and the form token. A GET changes nothing.

## What guards an answer?
- `erp_quote_link_answer()` works as `erp_quote_link_accept()` does (erp-quote-link-accept-lock.md): one transaction, the quote's row lock first, then the link's state, the shown hash, the write. Two tabs or a second press wait for the first.
- Any refusal rolls back; the page gives the typed note back and keeps its box open.
- The same request sent twice is kept and told once. `ERP_QUOTE_CHANGE_LIMIT` requests may wait on one link; a save, a status move or a new link starts the count again (`erp_quote_changes_waiting()`).
- `erp_quote_link_state()` answers `declined` for a used link of a rejected quote without a signature. Opened again, the quote needs a new link: the old one reads `closed`.

## Where is the note kept?
- In the quote's trail: `erp_audit_log.detail` of `erp.quote.rejected` or `erp.quote.change_requested`, never in `erp_quotes.notes`, which is printed. The line is the only copy, so `erp_quote_answer_kept()` looks for it before the commit.
- Plain text, at most `ERP_QUOTE_NOTE_MAX` letters; a longer one is refused, not cut. Erasing a person empties it (`pg_privacy_erase_erp_audit_fields()`).

## Who is told?
- The bell of whoever may use the ERP (`erp_quote_declined`, `erp_quote_change`) and an e-mail in the staff's language to the quote's maker. A maker whose account is gone, disabled or without the ERP right: whoever made the link, else the shop's address (`erp_quote_answer_reader()`).
- Edit Sales Quote shows the answers that wait above the quote; once staff did something with the quote they stand in the card "Earlier answers of the customer". The Audit trail prints the note under the line.

## What do the API and the flows see?
- `erp.quote.rejected` carries `answered_by` (`customer`, `staff`) and `note`; `erp.quote.change_requested` carries `note`. Both start a flow. A request for a change moves `updated_at`, so `updated_since` finds the quote.
- `GET /erp/quotes` gives `customer_answer`: the last answer (`kind`, `note`, `answered_at`, `waiting`), or null.

Tests: tests/erp_quote_answers_test.php. Related: docs/memory/erp/erp-quote-guest-link.md, docs/memory/erp/erp-repeat-and-signature-notices.md
