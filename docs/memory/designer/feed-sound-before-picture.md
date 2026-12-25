---
name: feed-sound-before-picture
description: Which media file of a record a form feed sends as its enclosure when a picture and a sound or video are both marked as media: the sound or video, whatever the form's order; where the picture goes then
module: widgets
---

## Which file is the enclosure when a record has a picture and a sound?
- The first sound or video, whatever the order of the form's fields; a record without one sends its first media file, as before. Two sounds: the upper one in the form.
- Architect (2026-12-24): RSS allows one enclosure an item, and a podcast app passes over an item whose enclosure is a picture. Before, the upper field of the form won.
- What counts as a sound or a video is the one type list, `pg_media_types()` (`includes/fn/media_types.php`): a type added there goes before a picture with no other change.

## Is the picture lost?
- Under the Structured data switch no: every media file of the record, the picture too, is also a `<media:content>`, in the form's order ([[feed-pictures]]).
- With the switch off the feed declares no namespace that carries a picture, so it is left out of an item that has a sound.
- The share picture (og:image) is chosen apart and takes pictures only ([[record-media-field-share-image]]).

## Which feeds does it hold for?
- Both form feeds, the designed list or record page and the classic list: they write through `pg_sw_feed_pictures_xml()`.

Tests: `tests/form_feed_items_test.php`.
