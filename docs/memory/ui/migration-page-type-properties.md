---
name: migration-page-type-properties
description: Migration screen classic copy: a page's page type properties keep this site's columns, page ids mapped to the copied pages, other ids 0
module: site_migration
---

## What happens to a classic page's page type properties?
- `pg_migration_page_type_properties()`: only the columns of this site's `<type>_pages` table (a key is a column name in the INSERT; an unknown one stopped the run with "Query failed."), `page_id` the copied page, a `…page_id` the copied page's new id or 0, any other `…_id` (contact group, form field, product group) 0.

## Why?
- Before the Migration bug hunt every key the source sent became a column of the INSERT (never escaped; a newer source's extra column stopped the run with "Query failed." after the pages were written), and a next page, a form item view page or a contact group id named the source's rows.

Related: docs/memory/ui/migration-screen.md
