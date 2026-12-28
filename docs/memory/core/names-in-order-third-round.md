---
name: names-in-order-third-round
description: Names in the language's order: Applications tab categories, Save to Files folders, pick lists, price rule categories, default sharing image forms; sender name of application programme e-mails
module: application_ranking
---

## Which lists joined the language's order in the third round?
- An application programme's Applications tab: the category tabs follow the name they show, not the stored value; entries without a category stay first (`pg_application_categories_in_order()`, used by `pg_application_ranking()` and `edit_application_program.php`). The entries inside a category keep their order by score.
- The image editor's Save to Files folders: the folder's own order first, the name where it is equal.
- Reference, product and page pick lists of collections (`pg_coll_reference_labels()`), the categories of a marketplace price rule, and the forms Site Settings names as sharing the default image.
- All but the category tabs count a number by its size ("Depo 2" before "Depo 10"). Test: `tests/names_order_third_round_test.php`.

## What stays in byte order there, and why?
- The Performance Log (`pg_perf_report_comparer()`): its labels are page addresses, and the order must be fixed because the list is cut to its top rows while it is read.
- `mp_pricing_settings_price_keys()` sorts keys that are only compared; `pg_file_versions_pruned()` sorts version numbers.

## Do the programme's e-mails name their sender?
- Yes: every `email()` call gives `'from_name' => ORGANIZATION_NAME`. The reviewer's link and "please correct your application" did not, so a list of mails showed the bare address (#18477). `tests/site_mails_as_read_hunt_test.php` checks every call, with no exception.

Related: docs/memory/core/names-in-alphabet-order.md, docs/memory/core/names-in-order-second-round.md, docs/memory/core/application-review-ranking.md
