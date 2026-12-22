---
name: command-palette-full-name
description: Panel search box (Ctrl+K): a contact's first and last name typed together find the contact and their orders; word order, doubled spaces, a NULL half, what it costs
---

## Is a first and last name typed together found?
- Yes, the contact and the contact's orders: `pg_panel_search_person_sql()` asks a query with a space of both name columns joined (`pg_panel_search_name_sql()`), a query of one word of each column. Before, "Ayşe Yılmaz" was in no single column and found neither (#17645). Spaces typed twice or saved at the end of a name count as one; I, İ, ı and i are one letter, as in the other matches.
- "Yılmaz Ayşe" finds nothing: the box looks for the text as typed, not word by word like the panel lists.
- A contact whose first or last name is NULL shows the other half; it showed "Unknown", since `CONCAT()` with a NULL is NULL.
- Users are searched by username and address only; bookings keep the name in one column.
- Cost (100,000 contacts, 200,000 orders, MariaDB 10.11): the plans are the same, a scan as before; a full name takes about a tenth longer, one word the same. `CONCAT_WS()` instead of `COALESCE()` and `TRIM()` halves that extra.
- Pinned by `tests/panel_search_full_name_test.php`.

Related: docs/memory/ui/command-palette.md, docs/memory/ui/command-palette-records.md
