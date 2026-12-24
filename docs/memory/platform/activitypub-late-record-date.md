---
name: activitypub-late-record-date
description: Which published date a record carries to Fediverse followers when it comes on the site long after it was sent (completed, approved, a field changed), and which records keep an older date
module: activitypub_outbox
---

## Which date does a record that opened later carry?
- The moment its first Create went out. Mastodon puts a post in home timelines only while `published` is under six hours old (`Status::REAL_TIME_WINDOW`), so one completed weeks after it was sent stood on the profile alone, dated the day it was sent (#19694).

Related: docs/memory/platform/activitypub-outbox.md, docs/memory/platform/activitypub-planned-post-date.md, docs/memory/platform/activitypub-put-back.md
