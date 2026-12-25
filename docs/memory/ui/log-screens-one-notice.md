---
name: log-screens-one-notice
description: Log screens (Performance, Firewall, 404, Site Log, Sends, Audit trail) when a read fails or a table is missing: one notice each, a dash for a figure or list, never a zero or an error page
module: log_notices, messages_sends
---

## What does a log screen show when the database does not finish a read?
- The screen stands, with one notice above its figures: "The database did not finish reading these records. Try again, or choose a shorter period." On the 404 Log, which has no period, the notice ends at "Try again."
- A figure that was not read is a dash, and so is a list. An empty list's sentence is only printed for a read that finished.
- What changed (PR title "one notice for a log that could not be read to the end"): a failed list on the Site Log and on Sends, and any failed read on the 404 Log, was an error page; the Firewall Log's list said "Query failed." in its card without the notice.

## Which helpers draw it?
- `includes/fn/log_notices.php`, pure, loaded with `require_once` by the six screens (`tests/log_notices_test.php`):
- `pg_log_unread_notice($unread, $has_period = true)`: '' when all was read. Make it after the last read it speaks of.
- `pg_log_missing_table_notice($text)`: Performance, Firewall and 404 logs and the Audit trail, each with its own sentence. The 404 Log keeps its Short Links / 404 Log switcher above it.
- `pg_log_unread_list($card = true)`: the dash in place of a list, with a card of its own or inside the screen's card.
- A read that may fail uses `db_q()`: `db_item()`, `db_items()` and `db_values()` end the request in an error page.

## What about the figures on Sends?
- `pg_messages_sends_tiles()` gives null, drawn as a dash, for a figure of which one read failed. Symptom fixed: when the waiting recipients of campaigns could not be read, "Queued" silently showed the queues' count alone.
- `pg_messages_sends_queue_counts()` reads each of the three queues, `pg_messages_sends_counts_total()` adds them up.

## What if the Site Log's oldest entry or the Audit trail is not read?
- Site Log: the screen stands with the notice, View All has a dash as its first day (`site-log-period.md`) and Delete All Site Logs is left out, as nothing says there is a log. It was an error page.
- Audit trail: a failed list is a dash. When the choices of Type or Action were not read, the notice stands and the select offers All and the value already chosen. A missing table shows the update sentence. All three were an error page.

Related: docs/memory/ui/waf-log-unread.md, docs/memory/ui/performance-log-screen.md, docs/memory/ui/log-screens-one-clear.md, docs/memory/ui/log-screens-shared-filters.md
