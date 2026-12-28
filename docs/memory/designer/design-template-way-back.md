---
name: design-template-way-back
description: "Back to my account" and "Back to the staff page" on the pages of a shipped design template: which pages get one, where it stands, who sees it, how it is put in
module: design_template_way_back
---

## Which pages lead back to My Account?
- Profile, Change Password, Email Preferences and Address Book have the link in their widget's starter layout (`_swAcctLinks()`).
- Every other page the My Account widget links to that is not in the `public` folder (Inbox, the member's own lists, Staff Directory, a members' area), and the staff page, Favourites and an order's page. `pg_design_template_way_back_targets()` works them out from the template, so a new list page needs nothing written.
- Not the site's public pages My Account also links to (the shop, a request form, the booking page): they are opened from everywhere.
- Not a page that opens one record: a conversation leads back to the inbox, a request to its list.

## Which lead back to the staff page?
- The pages in the `private` folder that the staff page or its bar links to, and the staff directory's entry page. A page My Account links to as well (Inbox) leads back to My Account.

## Where does the link stand, and how does it look?
- As the four pages' own: a line `text-center mt-3 small` with a plain link, at the end of the last container of `main`, or in a container of its own where `main` ends in a widget.
- The Forum's breadcrumb stays above it; the link is the same on every template.

## Who sees it on Favourites and an order's page?
- A signed-in visitor only, by the condition `__visit_signed_in` ([[page-conditions]]): Favourites opens without an account, and a guest sees the order just placed. Any other order's address sends a guest to sign in.
- The condition is on the line; where the line has a container of its own, on that container, so a guest gets no empty space.

## How is it put in?
- `pg_design_template_way_back()` as a shipped template is opened (`_pg_tpl_builtin_load()`), beside the footer's withdrawal link ([[commerce/withdrawal-links]]). `_pg_tpl_include()` gives the file without it.
- A design already installed, and a template made from a design, are not changed.

## What was the symptom?
- Five of the nine pages opened from My Account ended with no way back to it (#22214).

Tests: `tests/design_template_way_back_test.php`.

Related: docs/memory/designer/design-templates-standard-pages.md, docs/memory/designer/design-template-footer-account-links.md
