---
name: contact-list-duplicates-view
description: All Duplicate Contacts: addresses compared without case, the groups' order, the user's copy first, 2,000 rows a page, the view refused to the user role
module: contact_list
---

## How does the view find and order duplicates?
- `pg_contact_list_view('all_duplicate_contacts')` lists the contacts that share an address, compared with `mb_strtolower()`, or a phone number ([[contact-duplicates-by-phone]]); no date range, no group picker, no advanced filters.
- `pg_contact_list_duplicates_order()` keeps a group together, the groups by their first address and those without one last, and puts, within each address, the copies tied to a user account first, comparing the addresses without case as `merge_contacts()` pairs them. Before, it compared them as typed: `Bob@Example.com` with a user account stayed below `bob@example.com` (#13754).

## How many rows are printed?
- `PG_CONTACT_DUPLICATES_PAGE` (2,000) a page, a group never cut (`pg_contact_duplicates_page()`), with a pager above the list (`pg_contact_duplicates_pager_html()`, `page` in the address). All at once ran out of memory from about 12,000 (#22988).
- The page's search, sort, selection and Export this view to Excel cover the page only, as the pager's note says. The title counts the whole view (`headTotal()` in `pg_list_table.js`), and Merge, Export and Delete Contacts act on the whole view.
- `pg_contact_list_kept_source($user, $filter, $page)` reads one page; without `$page` the whole view, as `edit_contacts.php` and quick edit need.

## Who may read the view?
- Manager and above. `view_contacts.php` refuses it to the user role, and `pg_contact_list_source()` returns null for any view `pg_contact_list_view_allowed()` does not offer the role (`pg_contact_list_filters($role)`).
- Before #13754 the source took the view from the request: the rows action and `edit_contacts.php` (`pg_contact_list_selected_ids()`) still read the duplicates view for the user role.

Tests: `tests/contact_list_hunt_test.php`, `tests/contact_duplicates_test.php`.
Related: docs/memory/ui/contact-list-filters.md, docs/memory/ui/list-table-driver-lists.md
