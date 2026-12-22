---
name: api-pages-binned-name
description: Under which name the external API's /pages tells a page in the Recycle Bin (answers, dry run, Site Log lines, page.updated): its own, never pgbin_<id>_; url stays the stored address
---

## Which name does /pages give a page in the Recycle Bin?
- Its own (`staff-directory-form`), as Edit Page and the lists show it: `api_page_name()` (`includes/api/resources/pages.php`), which is `pg_row_shown_name()` on the row. A page outside the bin is told under its stored name, whatever it is.
- It is the `name` of `GET /pages`, `GET /pages/{id}` and `PATCH /pages/{id}`, of the delete's dry run, of the refusal of a held draft, of the resource's Site Log lines and of the `page.updated` event a `PATCH` announces.
- `recycled: true` tells that the page is in the bin.
- `url` is built from the stored name, so it still carries `pgbin_<id>_…` there; it was left as a separate question.
- Symptom before (#17781): `"name":"pgbin_296_staff-directory-form"`.

Tests: `tests/api_page_binned_name_test.php`.
Related: docs/memory/ui/binned-row-name-kept.md, docs/memory/api/api-experiments.md
