---
name: record-update-time-and-video
description: The field kinds `video` (a YouTube or Vimeo address, drawn as its player by <field>__player) and `updated` (an update time that counts when later than the publication); News and Magazine articles; adding both to a running site by hand
module: record_video_update
---

## What did a reader miss? (#19355, #19356)
- A News or Magazine article published at 9:00 and changed all day said 9:00 in the evening, while search engines were told the last save. And there was no way to put a video into an article: rich text prints no player, a rule that stays (`platform/starter-blog-players.md`).

## When does an article say it was updated?
- When an editor fills the office field "Updated at" (`updated_at`) for a change worth telling, as the Correction field works. A plain save shows a reader nothing.
- The field's kind is `updated` with `after` = `publish_date` (`form_fields.rules`, [[custom-form-kind]]; no schema step). `pg_record_update_stamp()`: it counts when it has come and is later than that field; otherwise the page reads it as empty, so "Updated:" leaves with its box (`pg-hide-if-empty`).
- Every list, the breaking strip and the article page show it beside the publication time in that time's format: "5 minutes ago" in a list, the site's own date form and time zone on the article page.
- `article:modified_time` and `dateModified` give it while it counts, else the last save as before (`pg_record_modified_time()`). The sitemap's `lastmod` stays the last save.

## How does an article carry a video?
- The writer or an editor puts its address into "Video address" (`video`, kind `video`, a text box). `pg_video_address()` reads the forms YouTube and Vimeo give: address bar, Share, Shorts, live, embed, an unlisted Vimeo video with its key, a start time.
- Another address is refused at every save: the site's form, Edit Submitted Form, the record page's edit form and the API (`pg_cf_video_refused()`). One stored before the kind was set draws nothing.
- `^^video__player^^` prints the player (`pg_video_player_html()`): built from the video's ID, never from the typed text; youtube-nocookie.com, Vimeo with `dnt=1`; named by the record's title; lazy; nothing starts by itself. In a condition or an attribute the token gives the player's address.
- The player stands on the article page alone, which shows live articles; the desk shows the address as text, so nobody's draft loads a player.
- The kind itself asks for no approval: a page that shows a visitor's records unfiltered would draw their videos. Put the player on a page with the "live" filters.

## What does the cookie notice do with it?
- What it does with the starter blog's players: the frame carries no `data-pg-consent` mark and loads with the page. "Hold video players until consent" (`workflow/decisions-made-product-319.md`) names both services and will hold it when it is built.

## What is left?
- Classic record pages and the feeds print neither. Shorts play in the 16:9 box. No `VideoObject` in the structured data. Nobody asks the service whether the video still exists.

Tests: `tests/record_video_update_test.php`, `tests/design_template_news_test.php`. Adding both to a running site: [[record-update-time-and-video-by-hand]].
