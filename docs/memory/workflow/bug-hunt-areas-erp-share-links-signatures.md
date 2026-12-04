---
name: bug-hunt-areas-erp-share-links-signatures
description: The bug hunt in ERP links sent to counterparties and the signed quote (2026-12-04): invoice public link, quote guest link, quote signature; three faults fixed, what was read clean, what is left
---

## Which area was it?
- `erp_invoice.php`, `includes/erp/invoice_public_link.php`, `erp_quote.php`, `includes/erp/quote_links.php`, `includes/erp/signatures.php` and the signature and Guest link cards of Edit Sales Quote. Quotes and purchase orders as a whole: `bug-hunt-areas-erp-quotes-purchase-orders.md`.

## What was fixed?
- A guest link ran to the quote's valid until date as it was when the link was made. A quote whose date was moved on (an edit, or Open again on an expired quote, which adds 30 days) refused the customer at the old date. The link now runs to the end of the quote's date as it stands (`erp_quote_link_runs_until()`); `expires_at` stays as the record of the date at issue (`erp/erp-quote-guest-link.md`).
- The Guest link card said "A guest link starting with … works until …" for a link that no longer accepts: the quote signed on the screen, expired, cancelled, rejected or invoiced since. It now asks `erp_quote_link_state()` and says the link is still out but does not accept the quote as it stands; "Stop the link" stays.
- Sign and accept pressed on an empty pad (guest page and Edit Sales Quote) said "The signature could not be read. Sign again." It now says "Draw the signature in the box before signing."

## What was read clean?
- Invoice public link: 64-hex token from `random_bytes`, SHA-256 kept, `hash_equals`, id and token both asked, one bare 404 for draft, cancelled, purchase, revoked or wrong token, a new token kills the old, issue only on an issued sales invoice, no address in the activity log, WAF allowance, no-store/no-referrer/DENY.
- Quote guest link: token shape and hash lookup, one live link, a deleted or unknown quote reads as an invalid link, GET changes nothing, the claim and the signature under the quote's row lock, a used link reads accepted only while the quote is accepted or invoiced, names and notes escaped on the page and in the e-mail.
- Signature: one per document (unique key), seal over the record, image hash, the PDF prints none for a changed quote or a broken record, the drawing served to the ERP right only (`get_file.php`), PNG re-encoded through GD with size limits.

## What is left?
- Signing on Edit Sales Quote takes no row lock and does not read the answer of its status move, unlike the guest page (`erp-quote-link-accept-lock.md`): a cancel by another person in the same instant leaves the signature on a cancelled quote. Rare; not changed here.
- The signature hash still leaves out the notes and the exchange rate (asked in the earlier hunt).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-quote-guest-link.md
