---
name: reference-label-by-id
description: How the name of a stored product or page answer is read (Submitted Forms, a form's Summary, feed categories, articleSection): by its id, so also beyond the newest 500; what stays an id
---

## Where does the name of a stored product or page come from?
- `pg_sw_feed_reference_label()` reads it by the stored id. Before (#19646) it looked in the choices a pick list offers, which hold the newest 500, so in a shop with more an older product's answer stood as its id.
- The pick lists themselves still offer the newest 500.

## What stays an id?
- What the pick list would not offer the reader either: a disabled or binned product; a page in an archived or binned folder, or one the reader has no view access to.
- A name two offered products share has the id after it, "Shirt (12)", as in the pick list.

## What does it cost?
- The ids of one list are read together and kept for the request; a page's access is asked once.
