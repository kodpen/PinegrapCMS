---
name: erp-quote-templates-api
description: The external API routes of sales quote templates (#3921): list, read, save with the optional currency (#13176), delete, and the ErpQuoteTemplate object.
---

## Which routes are there? (`includes/erp/api_quote_templates.php`)
- #3921: `GET /erp/quote-templates` (one page, all visible), `GET /erp/quote-templates/{id}` (404 when not seen).
- `POST /erp/quote-templates` (name, scope, optional `currency`, lines as `POST /erp/quotes` takes them; 201 new, 200 written over). `currency` must be a code the store has (`erp_quote_template_currency_known()`), else 422; left out, the template names none.
- `DELETE` + `POST …/delete`. Writes: `erp:write` + `dry_run`, 503 before the update.
- `erp_quote_template_lines_from_api()` maps the API lines (unit → unit_code).
- Object `ErpQuoteTemplate`: id, name, scope, `mine`, `currency` ('' when none recorded), lines, updated_at; never the owner. No `template_id` on `POST /erp/quotes`: a client sends the lines itself.

## What does the currency field do? (#13176, PR #13495)
- Read: the template's kept currency, '' for one that names none. Write: optional; the quote screen fills the prices only into a quote of that currency (`erp-quote-template-fill.md`).

Related: docs/memory/erp/erp-quote-templates.md
