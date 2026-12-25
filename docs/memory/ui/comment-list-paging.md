---
name: comment-list-paging
description: The Comments list (view_comments.php) reads its rows from the server a page at a time: source, columns, rights asked on every batch, select all, figures
module: comment_list_edit
---

## How does the Comments list read its rows?
- A page at a time on the list table driver, as Contacts and Short Links do; a site with thousands of comments no longer draws them all when the list opens (#21093).
