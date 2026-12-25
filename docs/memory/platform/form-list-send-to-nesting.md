---
name: form-list-send-to-nesting
description: Form List View item links name the list page without its own send_to (pg_form_list_back_url()), so hops through item pages never nest send_to and crawlers meet a bounded URL space (#14213)
module: forms
---

## What send_to do a Form List View's item links carry?
- The current address passed through `pg_form_list_back_url()`, which is `pg_url_without_send_to()` ([[return-address-send-to]], the rule of the sign-in links): every `send_to` parameter is dropped (also the spellings PHP reads as `send_to`: `send.to`, `send+to`, `send%5Fto`, `send_to[]`), the rest of the query and any fragment stay, and a query left empty loses its `?`.
- It is used in `get_form_list_view.php` for the layout's `r=^^reference_code^^` links and the `url` of filter rows and items. A list prepared for an e-mail still names the list page itself.
- One level back is all the item view's Back button needs.

## Why?
- `REQUEST_URL` kept the request's own `send_to`. A list drawn on a page opened with `send_to` (a "related posts" list on the item view) wrapped it inside the next link, so every item page linked to new, longer addresses without end.
- GPTBot walked those chains on a live site; the database hit `max_user_connections` (1203) and the DB guard answered 503 to the owner (#14213).

## What was not changed?
- No `rel="nofollow"` was added: the layout links are the site's own HTML, and with the nesting gone the address space is bounded.
- Designer form list widgets link with `?r=` only and carry no `send_to`.
