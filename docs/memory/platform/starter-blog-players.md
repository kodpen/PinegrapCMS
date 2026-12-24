---
name: starter-blog-players
description: Starter design's blog: a post's Vimeo, YouTube or SoundCloud player comes from the ID fields of Blog Form and the frame in the page's layout, not from an iframe in the Media field
---

## Why did the posts about a player show none?
- Their Media field held an `<iframe>`. Rich text shown on the site keeps no iframe (`pg_sanitize_rich_text()`); that rule stays (#18579).

## Where does the player come from now?
- Blog Form has three text boxes, `vimeo-id`, `youtube-id` and `soundcloud-id` (the track's number). The blog's list and post layouts hold the frame, each in its own `[[ … ]]`, so it is drawn only for a post with that ID. The video gallery (`video-gallery`) works the same way, and since #18889 its frames have a name and wait too (`title`, `allow`, `loading="lazy"`).
- Media is no longer required, as a post with a player has none.
- The frame's `title` is the post's title. In a block the ID stands before `^^title^^`: the first field of a `[[ … ]]` decides it.
- In a list the frame stands outside the link to the post: a player inside a link cannot be used.
- The layouts are stored twice in `english_default/sql.sql`, once per collection (`a`, `b`): change both.

## Do the News and Magazine templates work the same way?
- No: one address field with the kind `video`, and a play button that loads the service only when it is pressed (`designer/record-update-time-and-video.md`).

## Does a running site get it?
- No. It keeps its own form, layouts and posts, which the owner may have edited; there is no upgrade step.

Test: `tests/starter_blog_players_test.php`.

Related: docs/memory/platform/starter-keyboard-stops.md, docs/memory/platform/starter-site-defaults.md
