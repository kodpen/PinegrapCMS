---
name: busy-news-day-hunt
description: Bug hunt of a local news site on a very busy day (2026-12-24, #19344): one story written, corrected, moved, taken back and shared; what each list, feed, card and mail says of it
module: site_search, site_push_panel
---

## What was walked?
- On a sandbox, the News template, site clock US/Central on a server in UTC, page cache on: a writer on a phone, two editors, a reader. A story sent with a photo, published, renamed twice, given another photo of the same file name, moved from U.S. to Politics, corrected, saved by two editors at one moment, commented on 402 times, taken off, put back.
- After each step the front page, section, author and search pages, feeds, sitemap, share tags, structured data, Visitors and the notification screen were compared.

## What was fixed? (each tried before and after)
- "Pick a page or record" on Send a notification offered the old title of a corrected story and a story taken off the site, and missed a new one: `ui/visitor-push-panel.md`.
- Site search found a new story only after the next daily pass: `designer/search-index-resumable-pass.md`.
- Edit Submitted Form offered a media button whose video never reached the page and was lost with the next save: `designer/rich-text-profiles.md`.

## What held?
- A new title, section, photo and a story taken off reach every list, feed, the sitemap, the share tags and `dateModified` with the next request; the address (`?r=`) and the feed's guid stay.
- A story taken off answers 404 with the newest stories, its photo closes, its comments leave the front page's recent list.
- Two editors who change different fields both keep their change; every save is in the History.
- 200 requests, 16 at a time: every view counted once in both counters, no deadlock. 402 comments: 20 a page, no more queries than with two.
- Visitors names the story by its title of now, with one row for the day (a single hour's busiest line still shows the address).

## What was left?
- #19353: the breadcrumb of every article names the U.S. section.
- #19354: the front page and the articles are never kept by the page cache, and one look at them ends it for the visit.
- #19355: no "Updated" time on an article. #19356: no way to put a video into a story.
- #19357: two editors' changes of one text overwrite each other unseen. #19358: a replaced photo's old address dies at once.
- Not tried: a real CDN, mail, feed reader or push service; the newsletter flow; the Fediverse; a German panel.
- Walked since: the page cache on with an article corrected, planned and deleted: `core/site-walks-left-untried-hunt.md`.

Related: docs/memory/platform/record-live-time.md, docs/memory/designer/design-template-news-publishing.md
