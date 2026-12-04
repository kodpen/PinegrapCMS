---
name: iys-settings-card
description: The İYS account's fields (on İYS's page of Connections since CX11d, includes/iys/settings.php): save decision, brand check, cursor keys kept, iys_job switched on, what was not verified
---

## Where is the card?
- The fields are on `connections.php?service=iys`, "Connection details" (since CX11d, `ui/connections-communication-page.md`): markup `pg_iys_settings_fields()`, check and write `pg_iys_settings_check()` / `pg_iys_settings_save()` in `includes/iys/settings.php`, called by `connections.php`.
- `#pgset-iys`, last card of the `contact` pane, shows the connection with "Manage in Connections" (`pg_iys_settings_card_html()`); the pane's save no longer writes the account.
- Fields: switch `iys_enabled`, API user, password (sealed, never drawn back, "Stored" placeholder), İYS code (digits), brand, environment (`live` / `test` = sandbox), mode (`iys_live` 0 = dry run, 1 = live), the channel switch. A new account starts in dry run.

## What do the card's texts say?
- One switch, labelled "E-mail and SMS", stored as `options.email` (field `iys_email`): it gates the whole `pg_iys_run()`, which carries the SMS (`MESAJ`) answers too once `contacts.iys_sms_status` exists (`iys-sms-channel.md`). Off, neither channel is synced. There is no separate SMS switch; one would be a product decision.
- The description names both channels (e-mail and SMS answers pushed daily, İYS refusals pulled back; an e-mail refusal stops e-mail campaigns, an SMS refusal stops marketing SMS) and says a consent İYS does not know stays valid, only a refusal in İYS stops sending (#2430). Before #4092 it spoke of e-mail alone and said a consent missing from İYS counted as not given (#3954). Pinned by `tests/iys_card_text_test.php`.

## How is the brand picked?
- The brand list `pg_iys_brands()` gave is stored in the row's `options.brands`; with a list the card draws a select, before one a digits box (empty = take it from İYS).
- On save İYS is asked (token + brand list) when the user, a typed password, the İYS code or the environment changed, when the account is switched on, while no brand is set or no list is stored. A change of mode or channel switch alone asks nothing.
- One brand and none chosen → taken. Several and none chosen → saved without a brand, notice "pick the brand"; the card's warning ("not complete") stays and the job does nothing. A chosen brand İYS does not list → marked, nothing written. No brand at all → İYS code marked.
- İYS refused or could not be asked → saved unchecked with a notice (the answer reader does not tell a refusal from an outage).

## What does a save write?
- `pg_iys_settings_decide()` (pure, tested in `tests/iys_test.php`): `none` (unchanged: no write, no call), `save`, `disable` (off, rest unchanged: `enabled = 0` alone), `forget` (off + empty API user: row deleted). Demo site, schema not upgraded or no encryption key marks the switch.
- `pg_iys_settings_options()` merges the card's keys into the options read just before the write, so `push_id`, `pull_after` and any later key survive a save even when the job moved them after the pane was drawn.
- A save that changes the environment, the İYS code or a stored brand sets `push_id` 0 and `pull_after` '' (bug hunt PR, 2026-12-04): the cursors kept from the sandbox left every answer sent while testing out of the live İYS and read live changes from a sandbox cursor. A first İYS code or a brand chosen where none was stored keeps them.
- A save with İYS on calls `pg_iys_job_switch_on()`: `iys_job` joins `config.job_dispatch` when the general job runs the jobs.

## What is not verified?
- No İYS account existed: the card was checked by unit tests and a stubbed render only; the token and brand calls, and the first live run against the sandbox, are still to be done once the owner gives test credentials: fill the card in test environment and live mode, then run `iys_job.php`.

Related: docs/memory/platform/iys-client.md, docs/memory/platform/sms-provider-layer.md, docs/memory/platform/sms-and-iys-rules.md
