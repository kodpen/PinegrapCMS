---
name: page-cache-customer-posts
description: Which POST of a signed-in customer empties the page cache and which does not: the list of scripts a customer can post to, what each changes on a public page and what marks it
module: page_cache
---

## Does a customer's purchase empty the page cache?
- No: a cart or checkout POST of a signed-in customer leaves the kept pages alone, a staff member's still empties them. What such a POST does change on a public page (a product sold to the last piece, one back on sale) marks the cache itself.
