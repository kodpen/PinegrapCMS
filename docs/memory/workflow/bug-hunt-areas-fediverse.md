---
name: bug-hunt-areas-fediverse
description: Bug hunt of the Fediverse (ActivityPub) feature (2026-12-02): inbox, signatures, blocks, Undo, outbox, replies; what was fixed, what read clean, what was left
---

## Which area and files?
- `includes/fn/activitypub.php`, `activitypub_inbox.php`, `activitypub_outbox.php`, `activitypub_comments.php`, `activitypub_moderation.php`, `activitypub_settings.php`, the root files `activitypub.php`, `ap_inbox.php`, `settings_fediverse.php` and the `/fediverse/*` API routes. Hunted in PR `[iş] Bug hunt — Fediverse (ActivityPub)`.

## What was fixed?
- Every reply from Mastodon kept "@handle" at the start of the comment: Mastodon links a remote account's mention to its profile page (the actor's `url`, the site's home), not to its id. `pg_ap_note_text()` now drops a leading link to either whose text starts with "@" (`platform/activitypub-comments.md`).
- A blocked domain got past the block by writing its host with the root's trailing dot (`spam.example.`): `pg_ap_host()` now drops that dot.
- An Undo of a Follow of another account (signed by the sender and passed on to this inbox) removed the sender as a follower: the Follow's object must be the site's actor.
- An Undo with no activity id and no kind and object removed every reaction of the sender stored without an id; it is ignored now, and an Undo by kind and object alone matches only its key.
- A reply whose note id lay on another server than its sender was stored, and the sender's Delete (taken only from the note's own server) could never remove it: such a note is ignored (`platform/activitypub-inbox.md`).

## What read clean?
- Signature checks (algorithm, signed headers, Digest, the hour's window, the key owner on the key id's host, the cached key read back through the same rule, one refetch on rotation), the block order before any key fetch, the unsigned Delete of an actor honoured only on 404 or 410, Delete of a note scoped to its sender, the follower upsert and the Accept's single delivery.
- The sweep plan (Create, Update, Delete, the first sweep's baseline), the claim of a delivery row, the retry ladder and the give-up at the sixth attempt, Try again, the outbox collection's newest activity per object, the `/fediverse/*` routes' paging and scope.
- Replies: the thread a `p`, `r`, `c` or page address finds, the published and comments-open checks, the duplicate check, the site's reply sent back as a Note.

## What was left?
- A remote reply is stored on a page whose comments need a sign-in ("Require login to comment"): whether such a page takes Fediverse replies, holds them for moderation or refuses them needs a decision (issue opened by this hunt).
