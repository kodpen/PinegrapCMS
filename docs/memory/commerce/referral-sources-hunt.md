---
name: referral-sources-hunt
description: Bug hunt of referral sources on the panel and at checkout (2026-12-18): the double-escaped code on the billing and express order pages, what read clean, what was left
---

## Which area and files?
- All Referral Sources (`view_referral_sources.php`) and its quick edit (`includes/fn/referral_source_list_edit.php`), Create / Edit Referral Source (`add_referral_source.php`, `edit_referral_source.php`, `includes/forms/referral_source_form.php`, `includes/fn/store_lookups.php`), checkout's "How did you hear about us?" pick list and where an order or contact shows the chosen source.
- The External API side was hunted before (`api/store-lookups-offers-api-hunt.md`).

## What was fixed?
- The billing information page drawn by `output_field()` (`get_billing_information.php`) passed each code through `h()`, and `output_field()` escapes an option's value again. A code with `&`, `'`, `"`, `<` or `>` (e.g. "A&B") was posted back as "A&amp;B" and stored so in `orders.referral_source_code` and, with "update my contact", `contacts.lead_source`; the stored code was never preselected again. The code now goes in as it is. Test: `tests/api_store_lookups_test.php`.
- The express order page's drawn select (`get_express_order.php`, the `output_field()` path near "How did you hear about us?") had the same double escape (issue #16457); it now passes the raw code too, and its template select keeps `h()`. Same test.
- The designed (template) billing page (#16499): the option values were `h()` codes while the stored raw code was assigned, so a code with `&`, quotes or `<>` was not preselected on a return visit and a second Continue stored it empty. Each option is now `array('value' => <raw code>, 'escape' => true)`: `liveform::prepare()` compares the raw value and prints it escaped once. An option without `'escape'` is still printed as given. Test: `tests/liveform_test.php`.

## What read clean?
- Quick edit: the screen's checks on all three values, the 50-character limit (`mb_strlen`), the collation-blind clash with other names and codes, the JSON refusal before the access gate, the row read again for the answer.
- Create / Edit: trimmed values, required name and code, sort order 0-999, the escaped refusal, Delete without validation, the not-found guard, the checked id written.
- The list: sort order first by default, then name, as checkout orders it; names escaped and linked.
- Checkout lists sources by `sort_order, name` on every path; a deleted source is no longer offered; an order keeps its code, View Order prints it escaped (`h()`), and the Edit Contact select keeps an unknown stored value as a choice (`core/contact-lead-source.md`).

## What was left?
- The express order page's template select (`$form->set('referral_source', 'options', …)` in `get_express_order.php`) still hands `h()` codes, so such a code is not preselected there on a return visit; fix it as the billing page was.
