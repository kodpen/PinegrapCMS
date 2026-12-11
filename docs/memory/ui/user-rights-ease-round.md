---
name: user-rights-ease-round
description: Ease round ER4 on Create User / Edit User / Import Users: rights rows under five named sections, the "What this account can do" line under the role cards, what stopped the job, what is left
---

## What job was tried, and what stopped it?
- Job: add a colleague who may see orders and nothing else, as a first-time user, at 1440 and 390 px, light and dark.
- Eleven rights rows stood in one list with no grouping; "Commerce" said "Products, shipping, tax and orders", orders last, and "Packing only" sat beside it with no word on which one sees orders.
- Nothing said what the chosen role and rights added up to: the operator had to read every row and every drawer.
- There is no orders-only right: the store right (`manage_ecommerce`) opens products, shipping and tax as well. The owner kept it so on 2026-12-11 (`workflow/decisions-made-product-211.md`).

## How is the rights section laid out now?
- `pg_user_permission_ui()` gives each group a `section`; `pg_user_permission_sections()` (pure) orders them by `pg_user_permission_section_titles()`, keeping the build order inside a section.
- A `.pg-group-label.pg-perms-section` names each section: "Work on the website" (content, shared, calendars, ads), "Work with contacts and visitors" (contacts, visitor reports), "Run the store and the books" (commerce, packing, ERP), "Work with the team" (workspace), "See private pages as a visitor" (private content).
- The Commerce row reads "Orders, products, shipping and tax" (its own key).
- An off row shows no count pill (`.pg-perm.is-off .pg-perm-pill`): the page types a new account starts with read as given before.

## What is the "What this account can do" line?
- `pg_user_rights_summary()` draws a Result line (`.pg-result`, `role="status"`) under the role cards on all three screens; `pgUserRightsSummary()` in `backend.src.js` writes it from the controls on every change and from `pgUserPermissionRole()`.
- Roles 0-2: one sentence each (`data-pg-role-N`). Role 3: each switched-on row's `data-pg-says` sentence, then "Also:" with the labels of ticked switches in a column-gated row's drawer (and the contacts pair), then "Nothing else in the panel."; nothing on says so and points to the rights below.
- Nothing posted changes: `tests/user_rights_ease_test.php` pins every field name and value the rights section and the role cards post.

## What is left?
- Switch labels (16 px) and help lines (14 px) on Account and Password are the panel-wide Bootstrap sizes, larger than look A's text; a panel-wide fix, not this screen's.
- Whether "Packing only" should read as the narrow order right (an orders-only right was kept out, see above).
- On a phone each row's title drops under its switch and icon (`.pg-perm` wrap rule).

Related: docs/memory/ui/user-permission-rows.md, docs/memory/ui/user-shared-form.md, docs/memory/ui/panel-ease-round-rules.md
