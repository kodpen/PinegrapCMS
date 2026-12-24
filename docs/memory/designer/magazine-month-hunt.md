---
name: magazine-month-hunt
description: Bug hunt that follows a small magazine's month (2026-12-23), from a draft to an old article put back live; what was fixed, what held, what was left
---

## What was the path? (#19049)
- On a sandbox, site clock US/Central on a server in UTC: the Magazine template with pretty URLs, the Hello Pinegrap blog with its category collection, the classic blog. Two writers, an editor, a reader.
- An article sent with a cover, sent back, planned, live, corrected, renamed, taken off and put back; two planned for one minute; a category renamed, deleted, saved as incomplete; a letter held, approved, deleted; a writer's account deleted; the feed, sitemap, share card, structured data, lists, section and author pages, Visitors, and what the newsletter flow reads, compared after each step.

## What was fixed? (each tried before and after)
- Find & Replace changed an article's title and left its address at the old title until the next ordinary save: `ui/find-and-replace-results.md`.
- The Comments list and Edit Comment did not say which article a letter was on, only "story" and a code: `ui/list-table-quick-edit-comments.md`.
- Visitors, Traffic named the busiest article by an address, and counted one renamed that week as two: `visitors/visitor-record-rows.md`.

## What held?
- A planned article is in no list, feed or sitemap and answers 404 before its minute; two of one minute keep one order in every list.
- A correction moves an article nowhere: lists go by publication date. The change shows as `article:modified_time` and the sitemap's `lastmod`.
- A new title: a 301 from the old address, the canonical, share card, feed link and sitemap follow, and so do views and letters (kept by record).
- A renamed category: feed and structured data print the new name.
- Counts of letters follow an approval and a deletion. A deleted article takes its letters, their bell rows and its old addresses with it.
- A deleted writer: their articles stay under the byline, the planned ones go live, the waiting ones stay on the desk; the panel says "by [Unknown]".
- Newsletter flow ("Read the records of a list"): planned articles count by the day they went live; an old article put back under its old date is named as left out.

## What was left? (files held by other PRs, or not tried)
- #19061: a title without Latin letters is refused as "already in use" with pretty URLs on.
- #19062: share card and structured data date a planned article by the day it was written.
- #19063: a deleted or incomplete category prints its code in the feed and the structured data.
- #19064: a corrected title gives the feed item a new guid, so readers get it twice.
- #19065: an article put back may not return to Fediverse followers (read in the code).
- #19066: "More from the magazine" lists the open article itself.
- Not walked: a picture gallery in an article (the templates carry one cover), merging two categories (there is no such action: each article is changed), clock changes, a real mail or feed reader.

Related: docs/memory/designer/content-planned-ahead-hunt.md, docs/memory/designer/rss-feeds-hunt.md, docs/memory/platform/record-rename-address.md, docs/memory/designer/design-template-magazine-publishing.md
