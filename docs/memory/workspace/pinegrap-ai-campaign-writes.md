---
name: pinegrap-ai-campaign-writes
description: PP4e writes: kinds campaign, contact_group and event_location (ai_campaign_kinds.php); rights, ids, the leave, the shared contact group delete, what changes.php still owes
---

## What do they add?
- Three kinds of `ws_change_types()`, from `ws_ai_campaign_kinds()` in `includes/workspace/ai_campaign_kinds.php`, joined through `ws_ai_content_kinds()` and loaded at the end of ai_content_kinds.php.
- `campaign` (update, delete): status ready/paused/cancelled, subject, body (plain-text campaigns only), from_name, from_email, reply_to, send_at, purpose, as `POST /campaigns/{id}` and `/schedule`. A sent (complete) campaign is refused, and the UPDATE skips one that completed meanwhile. A delete takes its queued recipients and group rows. A new campaign (it builds its recipients) and bcc stay on the screen and the API.
- A campaign's from_email and reply_to are tested with `validate_email_address()`, the campaign screen's and the Site API's test (bug hunt, 2026-12-21: PHP's e-mail filter took `a@b.c` and an address at an IP); empty stays allowed, as the API takes it.
- `contact_group` (create, update, delete): name (unique whatever its case), description, email_subscription, subscription_type open/closed. A delete only of a group holding no contact a hand put in, through `pg_contact_group_delete()` (includes/fn/contacts.php), which `DELETE /contact-groups/{id}` now calls too. Members stay on the contact screen and `POST /contact-groups/{id}/members`.
- A contact group's description is a `long` field of 255, so its line breaks are kept as the screen keeps them (bug hunt, 2026-12-21; as `text` they were folded into spaces).
- `event_location` (create, update, delete), only where calendars run: a name unique among locations, written by `pg_calendar_location_save()` / `_delete()` as `/calendars/locations` does; the stored pages are made old.

## Who may propose and apply them?
- Pinegrap AI while its application holds the kind's read and write scope (`ws_ai_campaign_scopes()`, asked through `ws_ai_content_scopes()`): campaigns, contact_groups, calendars. Claude and an application through `workspace.changes.propose`.
- Applying (`ws_ai_campaign_allowed()`): a campaign with the e-mail right, below the manager role only one the person made; a contact group with the contacts right, below the manager role only one given to the person and no new one; an event location with the calendars right, roles 0 to 2.

## How does Pinegrap AI find their ids?
- contact_group and event_location are `search_records` / `read_record` kinds (`ws_ai_campaign_read_kinds()`); a campaign already was one of record_ai_site.php.

## What does a leave apply at once?
- campaign is classed asks with ask_always and every field tier 3: a send, and what a ready campaign sends, is asked every time. contact_group and event_location are may; a delete is tier 3.

## What does changes.php still owe?
- `ws_change_check()` has no case for the three kinds yet (changes.php was held by PP4d), so a proposal is stored unchecked; every writer calls `ws_ai_campaign_check()` before it writes. The case line `case 'campaign': case 'contact_group': case 'event_location': return ws_ai_campaign_check(...)` is the next change of changes.php.

Related: pinegrap-ai-agenda-writes.md, pinegrap-ai-content-writes.md, designer/studio-assistant-design-routes.md, docs/memory/plans/pinegrap-ai-claude-parity.md
