---
name: short-link-list-paging
description: The Short Links list is read by the server 100 rows at a time (list_table_rows): its source, what the search finds in SQL, how each column sorts, what still covers every link
module: short_link_list_edit
---

## Why is the Short Links list not printed whole?
- It was in browser mode, meant for small lists. An import makes a redirect for every old address: 3,200 links took 8.5 s to open (issue #21076). It is a server list of the list table driver now.

Related: docs/memory/ui/server-paged-lists.md, docs/memory/ui/list-table-quick-edit-short-links.md
