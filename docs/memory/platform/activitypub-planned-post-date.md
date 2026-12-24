---
name: activitypub-planned-post-date
description: The date a post planned ahead carries to Fediverse followers: the moment its record page first shows it, not the day it was written (pg_ap_record_published())
module: activitypub_outbox
---

## Which `published` has a record's Article?
- When the record was sent (`forms.submitted_timestamp`), or the later moment its record page's one "date at most now" filter first shows it: `pg_ap_record_published()`, by the rule the flows use (`ws_flow_records_live_field()`, `ws_flow_records_date()`, `workspace/workspace-flows-records-window.md`). Two such fields, or none: the day it was sent.
- A date in that field before the day before it was sent is an old text's own: the Article keeps it (`pg_ap_record_own_date()`), so it does not fill followers' timelines; `pg_ap_record_published()` still gives the day it was sent.
- A record that opened by another way later is dated when it came on: `activitypub-late-record-date.md`.
- Before #18878 always the day it was sent. A follower's server files a post under this time, so a post written a week ahead arrived a week down the timeline.

## Are posts sent before sent again?
- No. The activity's address and the sweep's comparison keep the record's change time; only the date inside the Article is new.

Test: `tests/activitypub_outbox_test.php`. Related: docs/memory/platform/activitypub-outbox.md, docs/memory/platform/record-live-time.md
