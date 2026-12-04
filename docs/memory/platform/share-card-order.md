---
name: share-card-order
description: The share card's order file (cache/share/<kind>-<id>.json): one entry per language and printing page, which entry answers a request, and why a served card keeps it from the sweep
module: share_card
---

## What does the order file hold?
- The titles pages printed for one item's card: `cache/share/<kind>-<id>.json`, written by `pg_share_card_address()` through `pg_share_card_order_put()`. An entry is t (title), s (signature), p (the printing page), l (language), at (time).
- One entry per language and printing page, keyed `<language>#<page>`. A page's new title replaces its own entry, so its old address is stale (404); another page's entry stays.
- Rewritten at most daily for the same title and signature; read again and written under `<order>.lock`, so two languages or pages printed at once both stay.

## Why per page and not per language?
- Fixed in the share card bug hunt: with one entry per language, two pages showing one record or product under different titles overwrote each other on every view, so the first page's shared link answered 404 and the file was rewritten each time.
- An entry keyed by the language alone (written before) is still read, and is dropped when its page writes again.

## Which entry answers a request?
- `pg_share_card_find()`: every entry whose signature matches and signs again against the site's state; the first whose printing page is open (`pg_share_card_public()`). The same title printed by a private page and an open one answers through the open one.

## How long is it kept?
- A served card touches its PNG and its order file, each at most daily (`pg_share_card_keep()`); the daily sweep removes both after 30 days untouched (`share-card-address.md`).
- Fixed in the same hunt: only the PNG was touched before, so a page served from its cache, or an item no page printed any more, lost its order file after 30 days and its still-shared address answered 404.
