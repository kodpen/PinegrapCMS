---
name: checkout-page-code-variables
description: Which variables of submit_order() a checkout page's Pre-Save and Post-Save Hook Code can read, the 19 names it lost, and the daily Site Log line that names them
module: page_code_names
---

## Which variables does a page's own code find in `submit_order()`?
- Pre-save and post-save code is eval'd inside the function and reads its variables; one that is gone reads as empty, without an error. So a move out of it hands the figures back under their old names: `$minimum_order`, `$offer_use`, `$customer_quantity`, `$stock_hold`, `$opt_in_written`, and `$product`, the order's last line.
- Architect (2026-12-27): 19 names are not kept, none of them says anything a page could need. Loops and notices: `$product_description`, `$tax_rule_notice`, `$over_line_id`, `$over_line_error`, `$form_field_name`, `$form_field_error`, `$index`, `$over`, `$lines_in_order`, `$required_product`, `$free_line`. The contact's UPDATE: `$sql_fax`, `$sql_tax`, `$sql_opt_in`, `$contact_old_email`, `$audit_before`. Whichever query ran last: `$query`, `$result`, `$row`.
- `test_submit_steps_a_pages_own_code_finds_its_variables` holds both lists; a name in neither is red.

## How does a site learn that its page's code reads one of the 19?
- `submit_order()` calls `pg_page_code_names_tell()` (`includes/fn/page_code_names.php`) where it reads the codes from the page, before either runs. One line for each code in the Site Log names the page, the field and the variables, never the code; once a day a page (`config_text` `page_code_names_<page id>`).
- It reads the code's text with PHP's tokenizer: a name whose first use is not a write counts as read. No warning handler: the site's code may set its own, and `isset()`, `??`, `$query`, `$result` and `$row` raise no warning.
- Not seen: `$$name`, `compact()`, `extract()`, a name written only in a branch before it is read. Told though harmless: a name handed to a site's own function that fills it.

Related: docs/memory/commerce/submit-order-checks-split.md
