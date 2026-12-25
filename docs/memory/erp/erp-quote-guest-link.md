---
name: erp-quote-guest-link
description: Sales quote guest link (#3761, 2026.11.0 step 11.0.64): erp_quote_links, erp_quote.php, one live link, expiry, acceptance through erp_signatures and erp_quote_set_status(), WAF, e-mail
---

## What is it? (#3671, #3761)
- A customer without an account opens a sales quote by link (`erp_quote.php?t=`), reads it and accepts it with a drawn signature, declines it or asks for a change (erp-quote-link-decline-and-change.md). No payment on the page (erp-not-built-on-purpose.md).
- Code: `includes/erp/quote_links.php` (loaded by the ERP bootstrap), page `erp_quote.php` (root, URL-called), buttons on `edit_erp_quote.php`.

## What does the table keep? (`erp_quote_links`, `upgrade_2026_11_0_erp_quote_links()`, in `get_tables()`)
- `quote_id`, `token_hash` CHAR(64) UNIQUE (SHA-256 of the token), `token_hint` (first 6 characters), `expires_at`, `used_at`, `revoked_at`, `created_at`, `created_by`; unix seconds, 0 = not yet. Rows are never deleted.
- Token from `pg_short_link_new_token()`, shown once, never stored.

## Which rules hold?
- One live link: `erp_quote_link_issue()` calls `erp_quote_link_revoke()` (sets `revoked_at` on live rows) before the new row. Only an open quote without a signature gets a link (a quote signed and opened again takes no second signature; #5462). It answers the new row's `id` with the token.
- `erp_quote_link_issue(…, false)` leaves earlier links live; the caller keeps one (`erp_quote_link_revoke($quote_id, $keep_id)`) or drops the new one (`erp_quote_link_drop()`).
- A link runs to the end of the quote's `valid_until` day as it stands (`erp_quote_link_runs_until()`), so a date moved on moves it; `expires_at` only records the date at issue.
- The card says "works until" only while the state is open.
- `erp_quote_link_state()`: revoked, closed when changed after signing (`signed_changed`), used (only while `erp_quote_state()` is accepted or invoiced, else closed; #11860), declined, expired (past the quote's date, which the page names), accepted (quote accepted another way), closed (`erp_quote_state()` not open, `signed` set by `erp_quote_link_quote()`, or `erp_quote_status_refusal($quote, 'accepted')` refuses: expired, invoiced, cancelled, rejected), open. Asked on every open of the page.
- Lookup `erp_quote_link_for_token()`: by hash. Unknown and revoked tokens get one neutral 404.

## How is a quote accepted?
- `erp_quote_link_accept()` runs in one transaction under the quote's row lock (`SELECT … FOR UPDATE`, as `erp_quote_to_invoice()`); details and why: erp-quote-link-accept-lock.md. Order: state open, refusal asked, posted `d` matches (`erp_quote_link_shown_matches()`), claim (`used_at = 0 AND revoked_at = 0`, one row), `erp_signature_store()`, `erp_quote_set_status(…, 'accepted', 0)`; any refusal rolls all back. Never a bare status write.
- The panel's signature card says "through the guest link" for `user_id` 0.

## What does the page show on each line?
- Description, quantity, unit price, discount, VAT % and line total (with taxes) from `erp_quote_line_amounts()`. A second tax has its own total (`erp_quote_tax_split()`).
- Under 576 px each line is stacked, its figures named by `data-label` (`pg-cart-quote-stack`).
- The bell tells of an acceptance: erp-repeat-and-signature-notices.md.

## What protects the page?
- `waf_sensitive_scripts()` lists `erp_quote.php` beside `cart_quote.php` (30/min). `noindex`, `no-store`, `no-referrer`, `DENY` framing; GET changes nothing (mail scanners); POST needs `validate_token_field()`. CSS: `cart_quote.css`.

## How does the link reach the customer?
- Edit Sales Quote card "Guest link": Create guest link (URL shown once with Copy, then the hint and end date), Stop the link (#5466).
- The e-mail form's optional switch "Add a guest link…" issues a new link with `$replace` false and puts it in the quote e-mail (`erp_quote_mail_send(…, $link_url)`); the address is the quote account's invoice/account e-mail as before.
- The new link replaces the old one only after a successful send (then the Site Log line); a failed send drops the new link and the earlier one still works (#3939, PR #4068).
