---
name: erp-make-screens
description: The screens of a make: Make entries (erp_makes.php), New make (add_erp_make.php) and one make with Undo (erp_make.php), the live result, a form sent twice, the line editor's attributes, speed
module: erp_make_list
---

## Which screens does a make have? (#22862)
- "Make entries" (`erp_makes.php`), opened from the toolbar of Stock and cost: number, date, what went in, what came out, cost, note, status; filter Done / Undone, search, sort, Excel. Source: `pg_erp_make_list_source()` (`includes/fn/erp_make_list.php`), on the list table driver.
- "New make" (`add_erp_make.php`): "What went in", "What came out", "Result", and beside them the date, the note and, under "Advanced", "Share the cost by". `?from=<id>` fills it from another make ("Enter it again" on an undone one); nothing is saved by that. A form filled so, or refused, shows each product's code under its name (`erp_make_form_codes()`).
- One make (`erp_make.php?id=`): both lists with the cost of a unit, the summary, "Undo" with a reason. When the rules refuse the undoing the card gives the reason instead of the button.
- After saving and after undoing the screen says which units went to orders already waiting (`arrived-goods-waiting-orders.md`). After undoing it also says how many made pieces were already sold: entered again, the stock would be too high by them, so it names Stock counts (#23187).
- The lists of a make, the products in "Make entries" and "Stock movements" on Stock and cost give the product's code beside its name, and the search of Make entries finds it: three tins of one paint read as the same line three times (PR #23369).
- The parts both screens draw are in `includes/erp/make_screen.php`; the rules stay in `erp-make-rules.md`.

## Who may use them?
- `validate_erp_access()`. The accountant's read-only right opens the list and a make, without "New make" and "Undo"; the form and every POST are refused.
- The log lines "erp make (12) was saved" and "… was undone" name no amount, so a reader without the money right sees them whole (`erp_audit_open_sentence_keys()`).

## How is the result shown while typing?
- `assets/js/erp_make.js` posts the form with `preview=1` to `add_erp_make.php`; the answer is the drawn result (`erp_make_result_html()`) from `erp_make_check()`. No sum is worked out in JavaScript.
- A product used without a cost is named in a warning; the make can still be saved.

## What happens to a form sent twice?
- The form is saved once (`form_saved_once.php`): the second sending answers with the make already saved. Back and sending again gives an empty form, which is refused.
- A form cut by the server's field limit is refused, not saved in part.

## How is a refusal shown?
- The sentence in the alert, the quantity box only marked red: under the narrow box a sentence wrapped to a word a line.

## How do two line lists share the invoice's editor script?
- `erp_invoice_editor.js` starts once for each `[data-erp-editor]` root and numbers lines by whatever prefix their fields have (`make_out[3][quantity]`).
- `data-goods="in"` on the root: goods that come in, no warning about too little stock. `data-hide-price="1"`: the product search leaves the sales price out.
- The root sends `erp-lines:changed` when a line is added, removed or picked.

## What is different on a phone?
- The sum of a line is left out of the tables, so that the cost of a unit is seen without scrolling.

## How fast is it?
- Sandbox, MariaDB 10.11, 5,000 makes with 20,000 products: the list 46 queries and 23 ms with 100 rows shown (268 KB of HTML), a make 47 queries and 15 ms, the form 43 and 14 ms; the frame alone is about 38. A batch reads its products in one query; the date order uses `idx_date`.

Tests: `tests/erp_make_screens_test.php`. Related: docs/memory/erp/erp-make-rules.md, docs/memory/erp/erp-make-ledger.md
