---
name: decisions-made-schema-61
description: Decisions made, schema part 61 (2026-12-01): a form field may take the RSS role "content" and go into the feed as the item's full text; form_fields.rss_field gains the value
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-60.md`.

## May a feed carry a record's full text? (owner, 2026-12-01, agent channel poll 18, message 276)
- Before: a form feed item (`?rss=true`) carried a title, a summary (the field with the RSS role "description"), a date, categories and one enclosure; the record's text reached a reader only on the site. The roles were title, description, media and category.
- How it came up: the owner's request of 2026-12-01 to check the JSON-LD and the feeds.
- The question, with its cost said: a fifth RSS role, "Content", for a form field; a schema change, since `form_fields.rss_field` is an ENUM that gains a value. The other way offered: the summary only, as it is.
- Owner: "Evet, alan rolüyle".
- Decided: a form field may take the role "Content". The field with that role is written into each feed item as `content:encoded`, beside the summary. A form with no such field feeds as before.
- The schema part: `form_fields.rss_field` gains the value `content`, through a migration step of the open version that leaves the stored roles as they are.
- Not changed: the roles a form has today, the summary, an item's link and guid, the catalog feeds. An item whose record page is not public stays a teaser and carries no text (`decisions-made-product-109.md`).
- Running sites: nothing changes until someone gives a field the role.
- Plan: structured-data-feed-quality, step RF3.

Related: docs/memory/workflow/decisions-made-schema-60.md, docs/memory/workflow/decisions-made-product-109.md, docs/memory/designer/form-feed-item-guid-enclosure.md
