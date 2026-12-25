---
name: pinegrap-ai-campaign-writes
description: Change kinds campaign (a new one too), contact_group and event_location (ai_campaign_kinds.php): rights, ids, the leave, the recipients counted, who sees the groups
---

## What do they add?
- Three kinds of `ws_change_types()`, from `ws_ai_campaign_kinds()` in `includes/workspace/ai_campaign_kinds.php`, joined through `ws_ai_content_kinds()` and loaded at the end of ai_content_kinds.php.
- `campaign` (create, update, delete): status ready/paused/cancelled, subject, body (plain-text campaigns only), from_name, from_email, reply_to, send_at, purpose, as `POST /campaigns/{id}` and `/schedule`. A sent (complete) campaign is refused, also one completed meanwhile. A delete takes its queued recipients and group rows. bcc stays on the screen and the API.
- A new campaign (`includes/workspace/ai_campaign_new.php`): plain text, contact_group_ids, excluded_contact_group_ids, email_address, through `pg_email_campaign_text_check()` and `_create()` (includes/fn/email_campaign_create.php), which `POST /campaigns` calls too. Kept paused, so status is refused.
- Its guide says who sends a ready one, job on or off: `ws_ai_campaign_status_guide()`.
- A campaign's from_email and reply_to are tested with `validate_email_address()`, the campaign screen's and the Site API's test (PHP's e-mail filter took `a@b.c`); empty stays allowed.
- `contact_group` (create, update, delete): name (unique whatever its case), description, email_subscription, subscription_type open/closed. A delete only of a group holding no contact a hand put in, through `pg_contact_group_delete()` (includes/fn/contacts.php), which `DELETE /contact-groups/{id}` now calls too. Its members are the kind `group_members` (`pinegrap-ai-translation-writes.md`).
- A contact group's description is `long` (255): line breaks are kept.
- `event_location` (create, update, delete), only where calendars run: a name unique among locations, written by `pg_calendar_location_save()` / `_delete()` as `/calendars/locations` does; the stored pages are made old.

## What does a new campaign's card say of its recipients?
- "Recipients": how many addresses it takes as the groups are now, while it waits (`pg_email_campaign_recipient_count()`; `pg_email_campaign_find_recipients()` finds them for the count and the pick, and writes nothing). None at all is refused when proposed.
- A reader without the contacts right, or below the manager role without every group named, gets no count and "Contact groups you do not have access to" (`ws_ai_cn_groups_show()`) on the card, in the API's answer and in the difference drawer (`ws_change_reader_field()`).
- The decision, read by the whole channel, leaves out the groups and the one more address (`ws_change_decision_left_out()`).

## Who may propose and apply them?
- Pinegrap AI while its application holds the kind's read and write scope (`ws_ai_campaign_scopes()`, asked through `ws_ai_content_scopes()`): campaigns, contact_groups, calendars. Claude and an application through `workspace.changes.propose`.
- Applying (`ws_ai_campaign_allowed()`): a campaign with the e-mail right, below the manager role only one the person made; a contact group with the contacts right, below the manager role only one given to the person and no new one; an event location with the calendars right, roles 0 to 2.

## How does Pinegrap AI find their ids?
- contact_group and event_location are `search_records` / `read_record` kinds (`ws_ai_campaign_read_kinds()`); a campaign already was one of record_ai_site.php.

## What does a leave apply at once?
- campaign is classed asks with ask_always and every field tier 3: a send, and what a ready campaign sends, is asked every time. contact_group and event_location are may; a delete is tier 3.

## When is it checked?
- When it is proposed (`ws_change_check()` asks `ws_ai_campaign_check()`) and by each writer before it writes.

Related: pinegrap-ai-agenda-writes.md, pinegrap-ai-content-writes.md, designer/studio-assistant-design-routes.md, docs/memory/plans/pinegrap-ai-claude-parity.md
