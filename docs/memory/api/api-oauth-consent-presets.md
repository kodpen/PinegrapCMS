---
name: api-oauth-consent-presets
description: OAuth consent screen presets (Workspace, Design, Content, Store, Accounting, All, Change records too; #1716, #10709): what each ticks, and the one that ticks record writes
---

## What does the consent screen tick?
- A preset, picked by a link to the same page (`pg_oauth_preset`, no script): Workspace, Design, Content, Store, Accounting, All (`pg_oauth_consent_presets()` in includes/oauth/rules.php). None named, or an unknown one, opens as All.
- The boxes ticked are the preset's scopes the client asked for (`pg_oauth_consent_ticked()`); the person may tick any other box the client asked for. Before #1716 every asked box was ticked. A box the site's sign-in application does not hold is not there, and the screen names it: the Workspace and the Tasks in a notice (`api-mcp-missing-permission.md`), the others in one line (`api-oauth-consent-not-held.md`).

## What does each preset hold?
- Every preset: `workspace:read/write`, `tasks:read/write`, so the client can always propose a record change as a card (`workspace.changes.propose`, workspace/workspace-change-proposals.md).
- Workspace: only those. Design (#10709): the reads of `pg_oauth_consent_design_groups()`: design, pages, files, experiments. Content (#10709): the reads of `pg_oauth_consent_content_groups()`: pages, files, calendars, forms, seo, content_review, comments, translations (a module's group).
- Store: the reads of `pg_oauth_consent_store_groups()`. Accounting: `erp:read`, `erp_cash:read`. All: `api_assistant_scopes()` without `api_assistant_scopes_left_out()` (no account, key code, gift card, Site Log, system or memory reads).
- A group the site lacks (module switched off) adds nothing.
- The presets are the MCP tool profiles (#2422): no per-connection tool groups, no schema.

## Which preset ticks the record writes too?
- "Change records too" (key `writes`, #24319), beside All: what All ticks and every write of `api_scope_groups()` (`pg_oauth_consent_record_writes()`), so a write added later enters by itself. The screen still opens with All.
- Owner (2027-01-01), poll 709, message 14649: added to the decision of 2026-10-24 below, which stays. Why: a person who wanted to give full access ticked the boxes one by one and missed some.
- While it is chosen and a record write is ticked, a warning before Allow says that the application changes records without an approval card; under another preset the line on ticking a write by hand stands there.

## Which writes does it leave to the person?
- Architect (2027-01-01), message 14689: a row with `'no_preset'` in its group, whose value is the reason in one sentence.
- `customers:addresses` (only reads), `forms:reply` and `workspace:mail_send` (send in the person's name), `campaigns:sms` (costs money), `users:write` (gives authority, not a record), `privacy:write` (opens erasure requests), `workspace:screen` (reads the open screen), and `records:delete_permanently`. `webhooks:manage` is never given by sign-in.
- The screen lists every box this preset left unticked, by name with its reason, each a link to its box (`pg_oauth_consent_left_out()`): only boxes on the screen, the reads All leaves out in one line.

## Why does no other preset tick a record write?
- Deleting for good is a permission of its own, ticked by hand alone (`api-permanent-delete-permission.md`).
- Owner, 2026-10-24: direct record writes by AI apps stay possible, but presets leave them unticked; the person ticks one by hand. No OAuth ceiling or column against them.
- A client asking for record writes only gets no box ticked: Allow refuses with `access_denied` until the person ticks one.
- tests/oauth_consent_presets_test.php guards: the propose writes in every preset, no other write, known scopes, the store, design and content groups existing with a read.
- Design and Content are the AI guide's area profiles (`agent-guide-overview.md`): an agent working on the designer or the site's content gets that area's reads; `design:write` (proposals) stays ticked by hand like every record write.
