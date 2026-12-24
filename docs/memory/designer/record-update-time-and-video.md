---
name: record-update-time-and-video
description: The field kinds `video` (a YouTube or Vimeo address, a play button by <field>__player) and `updated` (an update time later than the publication); News and Magazine articles
module: record_video_update
---

## What did a reader miss? (#19355, #19356)
- A News or Magazine article published at 9:00 and changed all day said 9:00 in the evening, while search engines were told the last save. And there was no way to put a video into an article: rich text prints no player, a rule that stays (`platform/starter-blog-players.md`).

## When does an article say it was updated?
- When an editor fills the office field "Updated at" (`updated_at`) for a change worth telling, as the Correction field works. A plain save shows a reader nothing.
- The field's kind is `updated` with `after` = `publish_date` (`form_fields.rules`, [[custom-form-kind]]; no schema step). `pg_record_update_stamp()`: it counts when it has come and is later than that field; otherwise the page reads it as empty, so "Updated:" leaves with its box (`pg-hide-if-empty`).
- Every list, the breaking strip and the article page show it beside the publication time in that time's format: "5 minutes ago" in a list, the site's own date form and time zone on the article page.
- `article:modified_time` and `dateModified` give it while it counts, else the last save (`pg_record_modified_time()`), never before the published time; so does the sitemap's `lastmod` with the last save ([[article-published-date]]).

## How does an article carry a video?
- The writer or an editor puts its address into "Video" (`video`, kind `video`, a text box). `pg_video_address()` reads the forms YouTube and Vimeo give: address bar, Share, Shorts, live, embed, an unlisted Vimeo video with its key, a start time.
- Another address is refused at every save: the site's form, Edit Submitted Form, the record page's edit form and the API (`pg_cf_video_refused()`). One stored before the kind was set draws nothing.
- `^^video__player^^` prints a play button (`pg_video_player_html()`), 16:9, over the record's share picture (plain without one), with the field's label and the service's name. Only its press puts the player there and starts it: youtube-nocookie.com, or Vimeo with `dnt=1`, built from the video's ID, never from the typed text. Without scripts it is a link to the video's page. In a condition or an attribute the token gives the player's address.
- The services are one list, `pg_video_services()`: a new one is a row there. A video file of the site's own stays an upload field.
- In the two templates the button stands on the article page alone, which shows live articles; the desk shows the address as text. There it takes the cover photo's place (`show_if` `video__player` is empty on the photo, both in one `pg-field-value` box), over the photo's caption and credit; lists, the share image and an article without a video keep the photo.
- Architect (2026-12-24): the kind asks for no approval; the page's filter decides, as for a visitor's text and pictures. The switch in the Style Designer says so.

## What does the cookie notice do with it?
- Nothing is asked of the service before the visitor presses play, no picture either, in any country (architect, 2026-12-24). So "Hold video players until consent" (`workflow/decisions-made-product-319.md`) has nothing to hold here; it stays for the starter blog's frames.

## What is left?
- Classic record pages and the feeds print neither. Shorts play in the 16:9 box. No `VideoObject` in the structured data: the day of the upload is not known, and nothing is invented there. An update time set for the future reaches a kept page late, by the page cache's lifetime. Nobody asks the service whether the video still exists.

Tests: `tests/record_video_update_test.php`, `tests/design_template_news_test.php`, `tests/design_template_magazine_test.php`. Adding both to a running site: [[record-update-time-and-video-by-hand]].
