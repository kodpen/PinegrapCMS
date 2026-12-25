---
name: form-list-texts-outside-the-list
description: The fields of a form a list's site search text, RSS feed and page script carry (the ones a visitor's search of the list reads), and the one function that says so
module: form_list_filters, widgets
---

## Which fields do a form list's site search text, feed and page script carry?
- Those a visitor's own search of the list reads ([[classic-form-list-search-fields]]), never a field for office use only (PR #20644).
- `pg_form_list_view_search_fields()` with `$edits` false says it; `pg_form_list_view_rss_fields()` adds the RSS element, `pg_form_list_view_script_fields()` the script's keys.

Related: [[classic-form-list-search-fields]], [[classic-form-list-search-record-columns]], [[site-search-index-text]]
