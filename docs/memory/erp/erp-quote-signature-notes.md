---
name: erp-quote-signature-notes
description: What a sales quote's signature binds (notes, quote date, exchange rate), what stays out, the three readings that keep older signatures unchanged, and the accepted limit
---

## What does a quote's signature bind?
- What the signer was shown: lines, totals, currency, account, the quote's date and its end date, the exchange rate, number and the notes, where the terms stand (`erp_signature_document_hash_quote()`, `includes/erp/signatures.php`).
- The rate is `erp_quotes.exchange_rate`, stored at the save and never read from the day's rate, so a signed quote's PDF does not move with it. It is bound whatever the currency: a home-currency quote stores 1, and asking the store's base currency would turn a changed setting into "changed".
- Line ends are read as one: a browser posts CRLF for notes the API stored with LF, and an untouched save must not read as a change.
- The signing forms post the same hash back (`erp_quote_shown_hash()`; erp-quote-link-accept-lock.md).

## What stays out, and why?
- Architect (2026-12-22): the total in the home currency (`grand_total_base`) follows from the rate and the lines.
- The customer's name, address, tax details, e-mail and phone: the PDF reads them from the account as it stands; a corrected title or an erasure would make a valid signature read "changed". The account's id is bound.
- The seller's details, the logo and the invoice template: presentation, not a term.

## What was wrong before?
- The notes were outside the hash (#17585, fixed in #17677). A signed quote opened again and saved with other notes still read "The quote is unchanged since it was signed." and its PDF printed the signature under the new terms. The quote's date and rate, both printed on the PDF, were outside it the same way (fixed in #17835).

## How is a stored hash checked?
- `erp_signature_document_matches($record, $quote)` is the one check: the signature card of Edit Sales Quote, the PDF (`erp_signature_document_block()`) and the API's `document_changed` ask it. A new reader asks it too and never compares a hash itself.
- True when the stored hash equals any of: today's; the one before #17835, without the date and the rate (`erp_signature_document_hash_quote_without_date_rate()`); the one before #17677, without the notes too (`erp_signature_document_hash_quote_without_notes()`). What an older one covers never changes.
- A column added to the hash is read by `erp_api_quote_select()` as well, or the API reads every signed quote as changed.
- Stored signatures are never rewritten: `document_hash` is inside the seal. No column names the recipe.

## Which limit is accepted?
- Architect (2026-12-22): on a quote signed with an older hash, a later change of only what that hash leaves out (the date and the rate; before #17677 the notes too) is not seen; the stored hash cannot tell. A changed line, figure or end date is seen under all three.

Tests: tests/erp_signature_test.php. Related: docs/memory/erp/erp-quotes.md, docs/memory/designer/signature-document-readings.md
