---
name: erp-quotes-hunt
description: The bug hunt of the ERP quote screens (2026-12-11): five phone faults fixed on the list, Edit Sales Quote and the guest link page; what was read clean and what was left
---

## Which area was it?
- `erp_quotes.php`, `add_erp_quote.php`, `edit_erp_quote.php`, `get_erp_quote_pdf.php`, `erp_quote.php`, `includes/erp/quotes.php`, `quote_links.php`. Opened on a sandbox at 1,440 and 390 px, light and dark: empty, no match, a row of every state, a signed quote, the longest account name (255 letters), an account named `<b>Tag & Co</b>`, a failed save, a failed e-mail. The list's filters and account note: `erp-money-screens-hunt.md`.

## What did the hunt fix?
- On a phone a free-text cell was squeezed by the table's auto layout to a few letters, its row up to 3,000px tall: the list's Account, the read view's line Description, the E-mail history's Recipient (with its error under it). They take `min-width:14rem`; the table scrolls sideways. `pg-cell-wrap` (8rem, 96px on this panel) still wrapped a name one word a line.
- The guest page (`erp_quote.php`) broke "Danışmanlık" inside the word (`overflow-wrap: anywhere` in `cart_quote.css`); its Description head takes `min-width:10rem`.
- An empty or unmatched quote list put its sentence in a cell as wide as the table, cut at a phone's edge. It now draws the look's empty state (`ws-empty`) in place of the table, without the "latest 300" note.
- Pins: `tests/erp_quotes_hunt_test.php`, `tests/erp_list_names_wrap_test.php`.

## What was read clean?
- Rights: the read-only accountant gets no action, and `validate_erp_access()` refuses every POST of the quote screens; the heading escapes the account name.
- Turn into an invoice (lock, refusal, draft at the quoted prices), status moves, screen signature, guest link issue/revoke/accept, e-mail with or without a new link, a failed save keeping what was typed, Copy, the PDF and its signature.

## What was left?
- The screen signature stores the drawing, then moves the quote to accepted and ignores the answer; a Cancel landing in between keeps a signature on a cancelled quote (the guest link has this under a lock, `erp-quote-link-accept-lock.md`).
- The editor's totals preview prints "−0,00" for Discount with no discount (shared invoice form).

Related: docs/memory/erp/erp-quotes.md, docs/memory/workflow/bug-hunt.md
