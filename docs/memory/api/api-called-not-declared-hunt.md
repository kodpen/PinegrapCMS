---
name: api-called-not-declared-hunt
description: Campaigns, webhooks, repricing, purchase orders, submissions, addresses and Workspace records called on a sandbox, each answer sent back: what was mended, what is no fault
---

## What was called?
- Campaigns (e-mail, SMS, profiles), webhooks, variant sets, menus and items, marketplace repricing, purchase orders, content review, submissions, storefront addresses; the Workspace's messages, polls, scheduled messages, memory, tables, mail, canvases and personal plans.
- Each record was made with its fields filled, read, sent back field by field and whole; its list paged while records were added; its MCP tools called with good and wrong values; its rehearsal compared with the real call and with the tables' contents.

## What was mended (PR #23532)?
- The `url` a page-linked menu item answers, sent back in `PATCH /menus/{id}/items/{item_id}`, replaced the page link by a fixed address (`api_menu_item_link_kept()`). `page_id: 0` beside it still asks for the fixed address.
- `position` alone in `PATCH /workspace/tables/{id}/columns/{column_id}` answered 422 `nothing_to_change`, so a column could not be moved by itself.
- `bcc: null`, which a manual campaign answers, was refused with 409 `campaign_bcc_automatic_only`; only an address is refused there now (`api_campaign_takes_bcc()`).
- `GET /webhooks/events` answers about 320 KB, and a tool has no `fields`: `event` asks for one event, an unknown one is 422.
- A list row left with no field by `?fields=` came as `[]`; it is `{}` (`api_response_fields_kept()`).
- `measures` of a variant set's update is null when no variant was added; the document said an object always (`VariantSetMeasures?`).

## What looks like a fault and is none?
- An unknown query name (`?nope=1`, `?sort=` where the list has none) is ignored over REST by rule (`api-endpoint-rules.md`); a tool refuses it.
- `page.has_more` is false on the lists without a cursor: channel messages (page with `since_id` / `before_id`), threads, approvals, agent requests.
- `since_id=0` on a channel's messages means not sent: it answers the newest page.
- `POST /workspace/polls/{id}/vote` with no option takes the vote back.
- A purchase order's e-mail and a mail reply rehearse 200 where the real call fails only because the mail server cannot be reached: a rehearsal opens no connection.
- `config`, `perf_stats` and `api_device_rate` change on any request: not a write of the rehearsal.

## How is a rehearsal proved to write nothing?
- `CHECKSUM TABLE` of every table before and after the call, then the same call for real: the status and the error's code and field must match.

## What was not reached?
- A real marketplace, SMS provider and incoming mail server.

Related: docs/memory/api/api-every-answer-walk.md, docs/memory/api/api-dry-run.md, docs/memory/api/api-menus-hunt.md
