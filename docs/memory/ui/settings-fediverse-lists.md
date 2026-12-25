---
name: settings-fediverse-lists
description: Settings › Fediverse, the buttons beside the save (Look me up, Block, Lift the block, Try again) and the followers, blocks and deliveries lists: rows, caps, pills, words
module: fediverse_settings_fold, activitypub_settings
---

## What do the buttons do?
- Named submit buttons (`settings-card-own-button.md`): save first, then the job. `ap_lookup` asks `https://<host>/.well-known/webfinger?resource=acct:<handle>@<host>` (`pg_ap_lookup()`, no `check_address`: the site's own host) and `pg_ap_lookup_verdict()` says found, unreachable, an HTTP status, not WebFinger, or another actor.
- `ap_block_add` (kind and value, checked by `pg_ap_block_normalize()` before the save writes; the notice names the stored value through `h()`, a block not written warns), `ap_block_remove` = block id, `ap_retry` = delivery id (`pg_ap_delivery_retry()`: only a failed row, back to queued, attempts 0, due now).
- Try again's notice (`pg_ap_delivery_retry_notice()`, #14647): with the account on after the save, "queued again and goes out with the next scheduled job"; with it off (switch off or handle invalid in the row just saved), "queued again, not sent while the account is off: it goes out once the account is switched on", in the Deliveries row's words (#14638). The delivery job sends nothing while the account is off (`pg_ap_outbox_run()`, bug #14639).

## What do the lists show?
- No table: followers, blocks and deliveries are `pg-list-row`s (`pg_fediverse_fold_*_row()`). Followers (newest 200), deliveries (`pg_ap_delivery_log()`, failures first, newest 50) show five, failed first (`pg_fediverse_fold_list_cut()`), then "Show all N" opening `pgset-fediverse-followers-all` / `-deliveries-all`. Lift and Try again carry `form=` for the drawer copies.
- A delivery's title is its type and server: Create, Update, Delete, Accept; a reply written on the site (`<actor>/c/<id>#create`) reads as Create (`pg_ap_delivery_view()`; it showed the server alone, and the API's `type` was null).
- A delivery's pill: Waiting grey, Sent teal, Failed rose (`pg_fediverse_fold_state_pill()`); its line "1 attempt" / "2 attempts". Blocks: uncapped, pill Account/Server, "Lift the block" (not `lang('Lift')`: that key is a real-estate feature, Turkish "Asansör"), the block form one line under them (danger, small, with its confirm).
- The follow and queue times in a row are `get_absolute_time(… 'format' => 'plain_text')`: the default HTML `<time>` went through `h()` and showed as markup (bug hunt, 2026-11-29).

## How long is a delivery tried?
- Six attempts: at once, then after 1, 5 and 30 minutes and 2 and 6 hours, 8 h 36 min in all; a refusal that will not change ends it at once. The help line and `GET /fediverse/deliveries` say "about eight and a half hours"; they said "about a day". It is the mail queue's ladder, which keeps six attempts (`platform/activitypub-outbox.md`); the webhooks have a longer one of their own (`api/api-webhook-events.md`).

Related: docs/memory/ui/settings-fediverse.md, docs/memory/platform/activitypub-moderation.md
