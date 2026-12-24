---
name: photo-contest-hunt
description: Bug hunt of a museum's photo contest with public votes (2026-12-24, #19343): the entry form's pictures, approval, the public gallery, votes, the jury, export and the page after the end
module: application_my_reviews, collections
---

## Which story was walked?
- On a sandbox, Turkish, 390 and 1440 px: a designed form with a photo field, entries held by an office Status field, a public list and record page, comments with stars, an application programme with a panel reviewer and an outside juror, 500 entries.

## Why could a juror not open the photos?
- The scoring screen linked an upload at its site address. `get_file.php` opens it to those who may read the record, so before the entry was published an outside juror got the sign-in page and a panel reviewer a 403.
- Now the link is the review's own page with `&file=<id>` (`my_reviews.php`, `application_juror.php`). `pg_application_review_file_send()` runs after the page's own check (own review, not removed, link open) and sends only a file the screen shows: of that entry, not in a field blind review hides, not office use only. The upload folder's access is not asked.
- A picture or PDF is shown, anything else is downloaded; `private, no-store`.
- The files follow what the screen shows: a panel reviewer who still reads their sent review opens its files there; an outside juror's link ends with the round.

## What else was fixed?
- A form's image field took a HEIC named `image.jpg` and refused `IMG_1.HEIC` without advice (`platform/heic-photo-refused.md`).
- The feed printed "There is not an RSS description specified in the form." to readers under every record without one, designed and classic. The element is left out now; RSS allows that beside a title.
- The desk's scores read 7.40 on a Turkish site; now `pg_format_number()`, and `data-decimal` for the script's total.

## What read clean?
- A hidden, replaced or deleted entry: its page, picture, list, feed and sitemap close together when changed in the panel.
- A photo turned by its Exif data; Turkish file names; an entry sent a minute before the close, and one opened before and sent after it (refused, Back keeps the answers); page links with 500 entries; a juror asking for another's review or another entry's file.

## What was left?
- Gallery pictures go out as sent (36 MB for the first screen), a record cannot be liked (lists order by stars since #19876, `record-list-order-by-stars.md`), the scoring screen shows a photo as a link: #19377, #19378, #19379, each needs a decision.
- A file named `.jpg` that is no picture at all is taken.
- Turkish words of the desk taken from other screens: "Entries" reads "İçerikler", "Started" "Başlangıç", the "Application" card "Uygulama". The keys are shared (the designer's folder view, dates, connected apps), so the desk needs keys of its own.

Tests: `tests/photo_contest_hunt_test.php`.

Related: docs/memory/core/application-review-overview.md, docs/memory/designer/record-view-counts.md, docs/memory/platform/image-derivatives.md
