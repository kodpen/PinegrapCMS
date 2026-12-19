---
name: erp-quote-templates
description: Sales quote templates (#3717, step 11.0.63; API #3921): table, who sees and writes one, what it keeps, shared checks, events, the panel box; the API routes are in erp-quote-templates-api.md.
---

## Where are they kept? (`includes/erp/quote_templates.php`, `erp_quote_templates`)
- Columns: `name` (100), `scope` (`personal` | `site`, a VARCHAR so a new scope needs no migration), `user_id` (owner of a personal row, 0 for site), `form_data` (`{"lines": [...], "currency": "TRY"}`), `created_at`, `updated_at`; KEY (`scope`, `user_id`). In `get_tables()`. Decision #3672.
- `erp_quote_templates_ready()` probes `form_data`; before the update no box.

## Who sees and who writes one?
- `erp_quote_template_visible()`: a personal row only for its `user_id`, a site row for everyone with the ERP right. `erp_quote_templates_for_user()` reads the same rule in SQL.
- `erp_quote_template_write_refusal()`: the accountant's read-only right writes none; a personal row only by its owner; a site row by anyone who may write quotes (as editing a quote).

## What does a template keep?
- Lines, typed by `erp_quote_template_line_keys()`: product, description, quantity, unit, unit price (minor units), discount, VAT, second tax, withholding; empty rows dropped. Never the account, dates, number, notes, offer or source line.
- A line out of the quote's bounds is refused (`erp-quote-templates-hunt.md`).
- And the currency of their prices: "Save as template" writes the quote's currency as `currency` beside `lines` (`erp_quote_template_encode()`, read by `erp_quote_template_currency()`; no schema change). A template kept before #13176 names none. Architect (2026-12-05): changes #3672, which kept lines only. How the fill uses it: `erp-quote-template-fill.md`.
- Saving under a name that exists in the same scope (and owner) writes over it. Names are compared in PHP by `erp_quote_template_name_key()` (spaces tidied, Turkish case fold `pg_list_search_fold()`: İ/I/ı/i one letter, ş and s two), the oldest match wins (`erp_quote_template_name_match()`, `erp_quote_template_existing()`). Never `name = '…'` in SQL: the column's `utf8mb4_unicode_ci` ignores accents, "SABLON" wrote over "şablon" (#4026, PR #4068).
- An overwrite keeps the stored spelling; `erp_quote_template_save_check()` answers that stored name, so the dry run, the reply, the Site Log and `erp.quote_template.saved` name the template written. The POST route and its `name` say so (#4155, PR #4271).

## Which checks and events do the panel and the API share? (#3921)
- `erp_quote_template_save_check()` (refusal, field, tidied name, `form_data`, `owner_id`, `replaces` = the same-name row; the lookup is injectable for tests and answers `['id', 'name']` or null) and `erp_quote_template_delete_check()` (404 not seen, 422 may not change). `erp_quote_template_save()` / `_delete()` call them first, so the panel and the API meet one set of refusals.
- After the write they announce `erp.quote_template.saved` / `erp.quote_template.deleted` (payload id, name, scope) through `erp_event()`: webhooks and the audit trail (label = name, no object-type filter row: a template has no edit screen). The panel writes its Site Log line.

## Where is it used?
- add_erp_quote.php, a "Quote templates" card above the editor: "Fill the lines" (replaces the editor's lines, nothing else), "Delete", and a name + "Only me" / "Everyone" + "Save as template" that keeps the typed lines. Each button submits the editor's own form with `template_action`, so what was typed comes back after the redirect. "Fill the lines" asks first (`data-confirm-content`). As the form's first submit button, Enter in a date pressed it (#3940, PR #4068): `erp_invoice_editor.js` stops Enter in inputs outside the lines on a form with the card; in the name box it presses "Save as template".
- External API: `erp-quote-templates-api.md`.
- Tests: tests/erp_quote_templates_test.php, tests/erp_api_quote_templates_test.php.
