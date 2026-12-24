---
name: content-planned-ahead-hunt
description: Bug hunt of content planned ahead by two people (2026-12-23, #18878): held drafts published at their time, kept lists without the post, Fediverse date, dashboard hour; what read clean, what was left
module: page_schedule, record_live_time
---

## What was the path?
- A post and a page planned ahead, one also to come down, by two people in two time zones; the hour comes; lists, feed, sitemap, page cache, Fediverse, dashboard. Pages: `page.publish_at` / `unpublish_at`. Posts: a `publish_date` field and the "at most now" filter; there is no calendar of planned pages or posts.

## What was fixed?
- The general job published a scheduled draft that an open release bundle or experiment holds (`page-schedule.md`).
- "Publish a page" as a Workspace proposal did the same; `ws_assist_pn_check()` now answers the hold's sentence.
- Kept pages and `sitemap.xml` missed a post at its minute (`platform/record-live-time.md`).
- A Fediverse post planned ahead carried the day it was written (`platform/activitypub-planned-post-date.md`).
- Dashboard, Content and design: a planned page's hour stood in the reader's zone, while Page Settings and the page panel name the site's; it is the site's now.
- Dashboard, Going live: a planned page in the Recycle Bin was counted.

## What read clean?
- On a sandbox: a page goes on and comes off once when the pass runs twice; sitemap and page cache follow; a post before its minute answers 404 and is in no list, feed or sitemap.
- Read only: moves out of Drafts by the Pages list, File Manager, API and proposals (none publishes a draft); copies start without times; the flow box "Read the records of a list" dates a post by its live moment; summer time (`page-revisions-schedule-hunt.md`).

## What was left?
- #18887: "Put on the site" on the designs list still publishes a held draft.
- A feed item is dated and ordered by the day its post went live (#18886, `form-feed-item-dates.md`); it was the day it was written.
- #18892: on Edit Submitted Form a second save puts back an older publication date or status.
- Not walked: two languages planned for two days (a page's languages share its times), the calendar's drag (no planned content on it).

Related: docs/memory/designer/page-schedule.md, docs/memory/designer/page-revisions-schedule-hunt.md
