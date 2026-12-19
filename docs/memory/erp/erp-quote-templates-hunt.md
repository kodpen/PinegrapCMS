---
name: erp-quote-templates-hunt
description: The bug hunt of ERP sales quote templates (2026-12-19, PR #16795): lines out of bounds refused, failed writes reported, the API list text; what read clean and what was left
---

## Which area was it?
- `includes/erp/quote_templates.php`, `includes/erp/api_quote_templates.php`, the template part of `add_erp_quote.php`, `tests/erp_quote_templates_test.php`, `tests/erp_api_quote_templates_test.php`.

## What did the hunt fix?
- "Save as template" kept a box the editor could not read ("abc", "-3"): `erp_invoice_form_read()` gives it as -1 and only the quote's own check (`erp_manual_lines_build()`) refuses it. The template then filled a quantity, discount or rate of -1 into every quote. The API took a negative quantity or price, or a rate over 100, the same way.
- Now `erp_quote_template_line_refusal()` (pure) holds each line to the quote's bounds: quantity and unit price not negative, discount, VAT, second tax and withholding share 0 to 100. `erp_quote_template_save_check()` asks it (field `lines[n][box]`, the panel marks that box) and `erp_quote_template_lines_from_api()` asks it (field `lines[n].box`, 422).
- An empty quantity or price (0) is still kept: the quote asks for it when saved.
- A failed UPDATE (overwrite) or DELETE was reported as done, with its event: both now answer "The template could not be saved." / "could not be deleted." and announce nothing.
- The API's list route said a template keeps no currency; it names the kept `currency`.
- Pins: `test_erp_quote_template_save_refuses_lines_the_quote_refuses`, `test_erp_quote_template_writes_check_the_query`, `test_erp_quote_template_lines_from_api_bounds`, `test_erp_api_quote_template_list_names_the_currency`.

## What was read clean?
- Rights: another user's personal template is not found (panel fill and delete, API read and delete, 404); a site template is written by anyone who may write quotes; the read-only accountant writes none (screen gate, `erp_api_quote_templates_readonly()`).
- CSRF (`validate_token_field()` before any template action), escaping of names in the box, notices and errors; same-name overwrite with the Turkish fold; the 100-letter name cut; an empty template refused; deleted products let go on fill; prices left empty in another currency; the dry run stops after every check.

## What was left?
- `erp_quote_template_existing()` reads a failed SELECT as "no template of that name", so a save could add a second row of the same name; the oldest still wins on the next save.
- On "Fill the lines" a failed product lookup reads as "every product deleted": the lines keep their text and lose their product, with the warning.
- An API line dropped as empty (no product, no description) shifts the row number of a later refusal by one.

Related: docs/memory/erp/erp-quote-templates.md, docs/memory/erp/erp-quote-templates-api.md, docs/memory/erp/erp-quote-template-fill.md
