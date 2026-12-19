---
name: workspace-watch-events-hunt
description: Bug hunt of site events heard in Workspace channels (2026-12-19): queue, prototype and review-due events checked against the flow's creator; a record moving back to an older status is told again
module: events
---

## What was read?
- `includes/fn/events.php`: `pg_announce()`, `pg_event_record()` (one `ws_events_in` row; the on-demand events and the Workspace-off rule), `pg_event_workspace_payload()`, `pg_event_payload_depth()`.
- `includes/workspace/watch.php`: `ws_events_process()`, `ws_events_start()`, `ws_events_rule_matches()`, `ws_events_record_of()`, `ws_events_creator_sees()`, `ws_events_fill_values()`, `ws_watch_channels()`, `ws_watch_line()`, `ws_watch_write()`.

## What was fixed?
- Flows started on walk-in queue numbers, guests' answers on prototypes and `content.review_due` for any member who waited for them: `ws_events_creator_sees()` had a branch for each, but `ws_events_checks_creator()` named only the workspace's own events, `booking.*` and `page.*`, so the branches never ran (in `ws_events_start()` nor in `ws_step_trigger_values_for()`). It now names `queue.*`, `prototype.*` and `content.review_due` too. Test: `tests/watch_test.php`.
- An order moved paid → shipped → paid within `WS_WATCH_QUIET` left the channel saying shipped: the quiet check skipped any system line with the same text in the window. `ws_watch_write()` now reads the channel's newest system line holding the record's tag in the window and skips only when it says the same (`ws_watch_is_repeat()`, pure). A burst of one event still leaves one line. Test: `tests/watch_test.php`.

## What read clean?
- `ws_events_process()`: oldest first (`ORDER BY id`), at most `WS_EVENTS_BATCH`, each row claimed by `UPDATE … AND taken_at = 0` with one affected row, so overlapping runs (ws_tick, the general job, the workspace job) never take one event twice; taken rows swept after `WS_EVENTS_KEEP`.
- `ws_watch_channels()`: tagged channels and the customer's (contact, user account, current account); only `public` and `private`, not archived, `watch = 1`. Discussions (`thread`) and guests' rooms (`guest`) never hear it.
- `ws_watch_line()`: the tag and what happened, never an amount or an address; the tag is drawn per reader by `ws_refs_resolve()`.
- `ws_events_start()`: one queue row per matching action per event, the event and payload carried in `context` (without `_depth` / `_flow`); placeholders filled at run time by `ws_events_fill_values()` with the creator's rights.

## What was left?
- With the Workspace off a leave rule alone does not keep its event: decided, see `workspace-flows-leave.md`.
