---
name: classic-form-list-search-fields
description: Which fields the search of a classic Form List View reads for a visitor, a member and somebody who may edit the form's records; browse and advanced search follow it, stored filters and order do not
module: form_list_filters
---

## Which fields does a classic Form List View's search read?
- A field for office use only is searched for somebody who may edit the form's records, and for nobody else, whether the layout shows the field or not and whatever its type.
- `pg_form_list_view_search_fields()` (`includes/fn/form_list_filters.php`, pure) picks the fields; `get_form_list_view.php` hands it the answer of `pg_sw_can_edit_submitted_forms()`, the reader that draws the pencil on a record: a manager or above, or a user with Manage Forms who may edit the form's folder.
- The standard fields (reference code, submitter, …) are searched where the list shows them ([[classic-form-list-search-record-columns]]); with no field of the form left they are searched alone.

## What of browse, advanced search, the filters and the order?
- Browse and advanced search follow the same rule: a browse field for office use only is not listed (`pg_form_list_view_reader_browse()`), and the tag of such a field is taken out of the advanced search layout (`pg_form_list_view_reader_lacks()`). A value sent for either counts as not sent. A word typed beside the tag in the layout stays.
- The stored filters and the three orders are the choice of the view's owner and read any field. A field named in the address that is not among the view's own is not read.
- The feed, the sitemap and the search index take no search; the form view directory's search reads the submitter's username only.

## Where is it tested?
- `tests/classic_form_list_search_fields_test.php`: each field type beside its office use only twin, for both kinds of reader, and the page's own loop run on them.

Related: docs/memory/designer/classic-form-list-filters-closed.md, docs/memory/designer/signature-list-filter.md
