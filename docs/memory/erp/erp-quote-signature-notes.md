---
name: erp-quote-signature-notes
description: What a sales quote's signature binds: the notes are part of its document_hash (#17585); the two readings that keep older signatures unchanged, and the accepted limit
---

## What does a quote's signature bind?
- What the signer was shown: lines, totals, currency, account, end date, number and the notes, where the terms stand (`erp_signature_document_hash_quote()`, `includes/erp/signatures.php`).
- Line ends are read as one: a browser posts CRLF for notes the API stored with LF, and an untouched save must not read as a change.
- The signing forms post the same hash back (`erp_quote_shown_hash()`; erp-quote-link-accept-lock.md).

## What was wrong before?
- The notes were outside the hash (#17585, fixed in #17677). A signed quote opened again and saved with other notes still read "The quote is unchanged since it was signed." and its PDF printed the signature under the new terms.

## How is a stored hash checked?
- `erp_signature_document_matches($record, $quote)` is the one check: the signature card of Edit Sales Quote, the PDF (`erp_signature_document_block()`) and the API's `document_changed` ask it. A new reader asks it too and never compares a hash itself.
- True when the stored hash equals today's hash or the older one without the notes (`erp_signature_document_hash_quote_without_notes()`). What the older one covers never changes.
- Stored signatures are never rewritten: `document_hash` is inside the seal. No column names the recipe.

## Which limit is accepted?
- Architect (2026-12-22): on a quote signed with the older hash, a later change of the notes alone is not seen; the stored hash cannot tell. A changed line, figure or date is seen under both.

Tests: tests/erp_signature_test.php. Related: docs/memory/erp/erp-quotes.md, docs/memory/designer/signature-document-readings.md
