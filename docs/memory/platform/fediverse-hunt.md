---
name: fediverse-hunt
description: Bug hunts of the Fediverse (ActivityPub) feature, 2026-12-11 and 2026-12-18: what was fixed, what read clean, what was left
module: activitypub, activitypub_inbox, activitypub_moderation, activitypub_outbox, activitypub_settings
---

## What was fixed?
- Erasure of a Fediverse account that only follows the site or liked a post: the run reached `pg_ap_forget_actor()` only through its comments, so the follower row and reactions stayed. Now `ap_followers` and `ap_reactions` are erasure entries of their own (`api/api-fediverse.md`).
- A delivery to a blocked server: a block dropped only the queued rows, so "Try again" on a failed row posted to the blocked server, and a row due when the block came was sent. Now a block drops queued and failed rows and the delivery job checks each due row (`activitypub-moderation.md`).
- A reply written on the site showed in Deliveries as the server alone, `type` null in `GET /fediverse/deliveries`: `pg_ap_delivery_view()` now reads `<actor>/c/<id>#create` as Create (`ui/settings-fediverse-lists.md`).

## What read clean?
- Inbox: the order of checks (block, signature, key owner), Follow / Undo / Like / Announce / Delete plans, the unverified Delete of a gone actor, replay safety.
- Replies as comments: thread lookup, the sign-in refusal, the stored row and its mails, a Delete of the note.
- Settings › Fediverse save: handle checks, the block value check before the save, Lift the block, Try again's notice, Look me up's verdicts; the list rows escape every remote value.
- `GET /fediverse/followers` and `/deliveries`: paging, the state filter (an enum in the schema, escaped).
- WAF: `ap_inbox.php` in the API scripts and its own `ap_inbox` bucket.

## What did the second hunt (2026-12-18, #16202) fix?
- A direct or followers-only reply to a published post became a comment, shown on the page under auto-publish. The inbox now takes only a note addressed to the public (`activitypub-inbox.md`).
- A key document naming another account on its own host as owner was trusted without asking that account: an upload on a Misskey or Pleroma host could sign as its admin. The owner's document must now list the key (`activitypub-actor.md`).

## What read clean on 2026-12-18?
- Signature checks (signed headers, digest, window, rotation), the block order, Undo, the Delete of a note (sender and note must match), a reply to a form reply (page 0: refused, no page), the sweep and the outbox collection, the fold rows' escaping.

## What was left?
- An edited reply (Update of a Note) is ignored, so the site keeps the first text; taking edits needs a moderation rule for an approved comment that changes.
- A note's content warning (`summary`) is dropped: the hidden text shows openly.
- A site reply held for moderation and published later is never sent as a Note (only `add_comment.php` sends).
