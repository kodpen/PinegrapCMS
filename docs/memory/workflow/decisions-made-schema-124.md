---
name: decisions-made-schema-124
description: Decisions made, schema part 124 (2026-12-26, architect): seven measured indexes in one step of the open version, and a wide index on ws_messages that was refused
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-123.md`.

## Which indexes does the open version add, and why in one step? (architect, 2026-12-26)
- Owner (2026-12-26): nothing waits for after the release unless he says so, and a table of the open version stands in its final shape. Indexes that screens were measured to need were first put off; they are one step now.
- `visitor_content_hourly` (item_type, item_id, stat_date, views), which replaces `idx_item`; `products` (seo_analysis_current, timestamp); `email_recipients` (email_campaign_id, complete); `ws_mail_conversations` (user_id); `ws_messages` (created_at); `files` (folder); `page` (page_style).
- One step with the idempotent helpers, rerun twice; the PR gives the time the first one takes to build on the largest table it was tried on.
- The first came from the Products screen, which summed thirty days of `visitor_content_hourly` over every product: measured by its worker on MariaDB, 21.3 s to 0.8 s with 5,000 products and 31.6 s to 3.1 s with 50,000 (#21152). A finding of that day, not a rule.

## Which index was refused? (architect, 2026-12-26)
- `ws_messages` (channel_id, id, deleted_at, kind, sender_kind, sender_id, file_group), for the grouped read of new messages (`ws_channel_new_since()`). Measured by its worker on MariaDB 10.11 for a reader with 100,000 unread messages: opening a channel 183 to 96 ms, Today 267 to 134 ms; about 7% on every insert and 4.5 MB for each 100,000 messages.
- No: seven columns on the table the Workspace writes most, for a gain under 150 ms in a case few sites meet. If that read is ever slow on a real site it is bounded (the newest unread, a count that ends in "N+"), which needs no schema.

Related: docs/memory/workflow/decisions-made-product-393.md, docs/memory/data/README.md
