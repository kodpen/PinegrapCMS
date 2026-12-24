---
name: podcast-season-hunt
description: Bug hunt that follows a podcast's first season (2026-12-24): show and episode pages, a planned episode, the feed in a podcast app, a 90 MB sound file, alerts, a members' bonus episode, the numbers
module: media_types
---

## Which path did the hunt follow?
- On a sandbox with the Podcast Network template: a show, its episodes with sound file, picture, notes, chapters, transcript and guests, one planned for Thursday 07:00.
- The feed as a podcast app reads it, a sound file of 90 MB uploaded, played in parts and replaced, a shared link's card, a player of another service behind the cookie notice, the alerts by e-mail and push, questions under an episode, a bonus episode for members, the season's numbers, and the next season under the same address.

## What was fixed?
- The feed gave an `.m4a` (also `.wav`, `.ogg`, `.opus`, `.aac`) enclosure the type `application/octet-stream` and the medium `document`, though the address itself answered `audio/x-m4a`; a podcast app passes such an episode over. `get_mime_type()` and `get_file.php` now read one list, `pg_media_types()` (`includes/fn/media_types.php`): a new sound or video type is added there only. Test: `tests/core_test.php`.
- A form on the site sent with a file over `post_max_size` answered "your session expired"; it now answers 413 with the limit (`platform/upload-limits-and-empty-post.md`).
- Create Campaign counted contacts, not addresses: a listener who signed up twice stood as "Newsletter (2)" and got one e-mail (`ui/email-campaign-recipients-by-purpose.md`).

## What read clean?
- A 90 MB sound file: `Range` answers 206/416, `HEAD`, play and wind forward on a phone; a replaced recording (old address 404, the feed's length follows, guid and date stay, so the item does not come twice), also with the same file name.
- A members' episode: its page and its file ask a stranger to sign in, with `Range` and `?v=` too.
- A comment with a rating, its count and moderation link; views the same in Visitors, the record and the hourly figures (7); a second newsletter sign-up in another letter case gets one campaign e-mail.
- Links of 13 public pages; episodes of one day keep one order in every list.

## What was left?
- One person who is comment administrator and the record's submitter gets two e-mails about a comment: `bug` issue.
- The template has no: hour of going out (`aired` is a date), play count, iTunes feed fields, picture of an episode, jump to a chapter, closed season. The podcast's own feed is the outside host's (`design-template-podcast.md`).
- The feed's enclosure is the first media field: with a picture and a sound file both marked as media, the upper one in the form wins.

Related: docs/memory/designer/design-template-podcast.md, docs/memory/designer/rss-feeds-hunt.md, docs/memory/designer/magazine-month-hunt.md, docs/memory/platform/get-file-byte-ranges.md
