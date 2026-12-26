---
name: form-list-overview
description: Start file of the form data list (form_list_view system widget) notes: which file says what about its filters, viewer filter, search box, sorting, count and empty state
---

## What is the form data list?
- The system widget "Form List View" (`form_list_view`): the records of one form or collection, one card or row each, with a search box, filters, two orders, pages and an empty state. Drawn by `_render_system_widget_form_list()` in `includes/fn/widgets.php`; set in the designer's Options, "List Settings" and "Filters".

## Which records does it show?
- Filters whose field is gone or whose operator is unknown: [[form-list-filters-fail-closed]].
- Filters valued from the page address, and what the page's head then says: [[form-list-url-filters]].
- The visitor's own records (submitter, editor, watcher): [[form-list-viewer-filter]].
- The newest record of each submitter: [[form-list-one-per-submitter]].
- Records of cancelled orders and given back tickets are left out unless "Cancelled and given back tickets" is on: [[order-made-form-record-state]].

## What does its search box read?
- The names "Searchable fields" offers, what a switch writes, for whom each is searched: [[form-list-search-choices]].
- How a reference code, a number or a sender is matched: [[form-list-search-record-columns]].
- What it says when nothing matched: [[form-list-search-empty]].

## How are the records ordered and counted?
- A check box or a multiple pick list as the order: [[form-list-sort-multi-value]].
- The number of results and the flags that follow it: [[form-list-result-count]].

## And the classic page type?
- The markup of the classic form list view's Browse and Search: [[form-list-browse-search-markup]].

## How is a part added?
- The search and the filters stay beside the viewer filter in one query, in the count and in the rows alike; a list never shows by search what it would not list.
- A new setting is read with its default in the renderer, offered in the designer's "List Settings" and written with `_patchSysCfg()` as a change of that one key.
