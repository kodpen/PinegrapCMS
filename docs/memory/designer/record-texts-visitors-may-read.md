---
name: record-texts-visitors-may-read
description: The texts and picture a record gives its page's head, link previews and other places outside its layout come from the fields visitors may read; which folder its search item is filed under
module: form_list_filters, seo, widgets
---

## Which fields give a record's title, description, category and picture to visitors?
- Those with that RSS element that are not for office use only: `pg_form_list_view_search_fields()` and `pg_form_list_view_rss_fields()` ([[form-list-texts-outside-the-list]]). A read that picks a field by its RSS element selects `office_use_only` too, as a row without it counts as open.
- `get_submitted_form_title($id, true)` is for staff who may edit the form's records.

## Which folder is a classic list's record filed under in the site search?
- The one a designed list's record is: `pg_sw_search_index_folder()` ([[designer-records-site-search]]).

## Which field is a record's address name made from?
- The first filled slug field, else the first filled Title field not for office use only, else none: it opens at `?r=<code>` ([[record-without-address-name]]). `pg_coll_address_field()` answers for every writer and for "already in use"; its rows carry `office_use_only`. A slug field counts for office use only too: it is picked for the address.
- An address made earlier stays: `pg_coll_address_stays()` is true when the record's first Title value is for office use only and no slug is filled, and `update_submitted_form_address_name()` then returns the stored name, whichever title was edited.

## How is a new reader kept to the rule?
- A test reads the product's PHP for places that take a field by its RSS element and fails for one that asks neither `pg_form_list_view_rss_fields()` nor `office_use_only`. One read by staff is named in its list with the reason.

Tests: `tests/record_texts_open_fields_test.php`.
