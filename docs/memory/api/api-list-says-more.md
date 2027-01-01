---
name: api-list-says-more
description: What a cut list of the external API answers: page.has_more is true whenever records were left out, with a next_cursor where the order allows one, null where only a narrower filter helps
---

## What does a list that was cut say?
- `page.has_more` is true whenever records beyond the answer exist. `next_cursor` is a string when the rest can be read on, and null when the list has no pages.
