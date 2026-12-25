---
name: activitypub-put-back
description: An article taken off the site and put back goes to Fediverse followers under a new address (/r/42, then /r/42/2), dated when it was put back; which address answers 410, what knows the new one
module: activitypub_outbox
---

## Why does an article put back get a new address?
- Taking it off sends a Delete. Mastodon writes a tombstone for that address (`activity/delete.rb`) and refuses every later Create of it (`activity/create.rb`, `tombstone_exists?`), so before #19065 the article stayed away from its followers for good.
- Moving a live article's publication date ahead takes it off and its coming out puts it back: the same path. Pages (`p`) and records (`r`) alike.

## What is the new address?
- `<actor>/r/42` first, `<actor>/r/42/2` after the first Delete, `/3` after the second. The number is read from the log (`ap_outbox` rows with no inbox, never deleted), no column: `pg_ap_live_addresses()` (pure).
- An article never deleted keeps the address it has, and nothing is sent again after the update. Off and on again between two sweeps: no Delete went out, the address stays.
- Taking a form or folder off Settings › Fediverse and choosing it again puts back everything in it: each article under a new address, 20 a sweep; a form's records keep their own dates, a folder's pages are dated now.
- One put back before the update keeps its old address, which Mastodon refuses; taking it off and on once more brings it back.

## Which `published` does it carry?
- The moment its new address went out, also in later Updates. A record its form's choice brought back keeps its own date (`activitypub-late-record-date.md`). Mastodon puts a post in home timelines only when `published` is under 6 hours old (`Status::REAL_TIME_WINDOW`); with the first date it would stand on the profile alone.

## What answers at an object's address?
- `/@<handle>/r/<id>[/<n>]` and `/p/…` (`router.php`, `activitypub.php` route `object`, `pg_ap_object_answer()`): the live address the Article (a browser goes to its page), a deleted one 410 with a Tombstone, one never sent 404. Taken off but the Delete not logged yet: 404, as it may come back at that address.

## What takes either address?
- A reply to any address of the record goes under the record (`pg_ap_reply_ref()`). A like or boost is stored under the first address (`pg_ap_object_base()`), one row per person, so liking both counts once and an Undo of either removes it.
- The outbox collection shows a record's newest activity only, whatever its address.

## What do other servers do? (public source, read 2026-12-24)
- Misskey, Pixelfed and WordPress' ActivityPub plugin keep no tombstone for a remote post: they delete the row and would take the old address again; a new one works there too. Not read, the network refused the source: Pleroma, Akkoma, GoToSocial.

## Where are the tests?
- `tests/activitypub_put_back_test.php`. Run on a sandbox (a site in London, a receiver with tombstones and the 6 hour window): off, on, changed, planned date moved, a page moved to a private folder and back.
- The outbox itself: `activitypub-outbox.md`. The planned date: `activitypub-planned-post-date.md`.
