---
name: design-template-feature-requirements
description: A template part whose `requires` its own `features` switch on opens with the template for a role 0 to 2 user (shop pages on a shop-off site)
module: design_template_publish
---

## Do a template's shop pages open on a site whose shop is off?
- Yes, for a user who may run the set-up (role 0 to 2): a part's `requires` counts as met when the site meets it, or the template's own `features` switch it on at Publish on an install that has the feature (`pg_design_template_requirement_met()`). 'ecommerce' is met by 'commerce' (`pg_design_template_requirement_feature()`).
- Publish then switches the shop on with the shop pages in the design. Fixed #13488 (PR #13527): Market, Courses, Charity and Salon had switched the shop on with none of their 11 to 14 shop pages.
- The shop links of the shared parts and account pages open under the same answer ([[design-template-shop-answer]]).
- It holds where the template is opened or installed: `pg_design_template_prepare_from()` (pages, widgets), `pg_design_template_starter_kinds()` with `$user`, `pg_design_template_install()` (so `install_design_template.php` too), and the pages Publish may replace (`pg_design_template_opened_met()` in `design_template_replace.php`).
- The template's product groups, products and fees are made under the same answer: `pg_design_template_prepare_from()` asks it for 'ecommerce' and hands it to `_pg_tpl_root_product_group()` and `_pg_tpl_catalog()`. Until #17575 (#17531) they read `ECOMMERCE`: every listing got group 0, all products of the site, and said "From $0.00" after Publish.
- A site kit and a capability never switch the shop on (`pg_site_capability_template()` drops `commerce` and the catalog while it is off), so neither makes a product there.
- A role 3 user, or a template without the feature in `features`, still gets the template without those parts and no set-up. Previews, the widget gallery and the Templates gallery still read the site as it is (Store, Boutique and Bookshop stay hidden while the shop is off).
- Architect (2026-12-06): option A, from the owner's words of 2026-12-04 (`decisions-made-product-154.md`).
- `tests/design_template_shop_off_test.php` pins the catalog, `tests/design_template_features_test.php` the rest, with the four shipped shop templates opening every page.

Related: docs/memory/designer/design-template-features.md, docs/memory/designer/design-templates-file-format.md, docs/memory/workflow/decisions-made-product-154.md
