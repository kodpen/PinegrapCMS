---
name: bell-record-opened-reads
description: Opening a record's own screen reads its bell rows for the person who opened it (pg_notification_record_opened()); which screen serves which record kind, what reads nothing, the cost
module: notification_records
---

## When does opening a record read its bell rows?
- When its own panel screen is drawn for a person who may open it: `pg_notification_record_opened($kind, $ids, $user)` (`includes/fn/notification_records.php`, `require_once` where used), called after the record is loaded and the access proven. PR #19708; before, only a submission did, and an order opened from Orders or an e-mail stayed unread in the bell.
- It goes by `pg_notification_record_kinds()` and marks only rows the person may see (`pg_notification_visible_to()`); a colleague's rows and rows addressed to somebody else stay.
- The bell's count falls on that page (it is asked when the page has loaded) and in other tabs with the 20-second poll.

## Which screen serves which kind?
| Kind | Screen |
|---|---|
| `order_id` | View Order |
| `return` (no kind of the list: `order_return` rows by their return, `form_id`) | the return's screen |
| `form_id` | Edit Submitted Form, for who manages submissions |
| `comment_id`, `product_id`, `booking`, `calendar_event` | their edit screens |
| `membership` | the contact's edit screen |
| `bundle` | Bundles with the bundle open, not its list |
| `page` (`content_change`) | Content changes: every page on the list |
| `connection` | Connections, when the Needs attention block names the account |
| `prototype_comment`, `prototype_verdict` | the Studio's Comments tab in sight (`proto_comments_seen`), as the list is also fetched for its count alone |
| `launch_line` | the Agency summary drawer (`launch_summary`, op `get`), not the dashboard |

- A new kind gets its call on its screen in the same PR.

## Why does View Order leave a return's row unread?
- `order_return` rows are bound to the order for its delete, but open the return; a refund's due or overdue reminder is not answered by a look at the order. A row with no return id is read by the order.

## What reads nothing?
- A POST, a HEAD request, a page fetched or prerendered ahead of a click (`pg_request_is_prefetch()`), a "log in as" session (the operator looked, not the person), an export, the API. A drawer or tab passes `$drawer = true`, as the panel asks by POST.
- A stopped account whose place is another screen (a person's calendar, notes or files, an MCP server): its bell line reads it.

## What does it cost?
- One SELECT on `notifications` while nothing is unread, no write; 12 ms with 20,000 rows, as the record columns have no index.

Test: `tests/bell_record_opened_test.php`.

Related: docs/memory/ui/bell-read-rule.md, docs/memory/ui/bell-row-deleted-record.md, docs/memory/ui/main-menu-forms-unread.md
