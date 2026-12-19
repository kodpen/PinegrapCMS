---
name: activitypub-inbox-hunt
description: Bug hunt of the ActivityPub inbox, inbound replies and moderation (2026-12-19): what was fixed, what read clean, what was left as an issue.
module: activitypub_inbox
---

## What was fixed?
- An activity or Undo object whose `type` is a list (JSON-LD allows it) printed "Array" into the inbox log and the Undo's reason with a PHP warning. Now `pg_ap_inbox_type()` reads a list as no type; such an Undo is ignored.
- An inbox log line could be as long as the body (a 250 KB actor address). `pg_ap_inbox_log_line()` cuts it to 1,000 bytes.
- An actor block matched byte for byte: the same account written `https://Mastodon.Example./users/bob` or with `:443` got through, and a block typed with a capital host never matched. Both sides now go through `pg_ap_actor_block_form()`.
- A Follow, Like or Announce with an actor, object or activity id over 255 characters was stored cut short (or not at all under strict SQL, logged as done): its Undo and the Delete of its actor never found the row. The plan now ignores it.
- A server block typed in its own letters (`bücher.example`) was refused as no host; it is stored in its ASCII form with `idn_to_ascii()` (`platform/activitypub-moderation.md`).

## What read clean?
- Key-to-actor check (`pg_ap_inbox_authorized()`), the key's owner on the key's host, the unsigned Delete of a gone actor (exact match, 404/410 only), Undo Follow / Undo Like scoped to the sender, Delete of a note scoped to note and sender, Create checks (attributedTo, note on the sender's host, Public addressing), reply text bounded to 10,000 characters, a reply stored once per note and sender.
- A domain block written with a port, trailing dot, capitals or as a subdomain; a percent-encoded or non-ASCII host fails `api_http_check_url()`'s lookup, so no key is fetched from it.
- Remote fetches: 1 MB cap, 10 s timeout, `check_address`. The log holds the key id, never the signature or a key.

## What was left?
- An Update of a reply is ignored: an edited Fediverse reply keeps its first text on the site. Whether an edit of a published reply goes back to moderation is a product question (bug issue).
- `<script>` and `<style>` contents stay in a reply's text as words (escaped on output; `tests/activitypub_comments_test.php` pins it).
