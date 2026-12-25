---
name: workspace-setting-change
description: Site settings as a Workspace proposal kind (setting, plan step AR3): the named list of 18 fields, the shared check the cards' saves use, who proposes and applies, what never reaches one, the card
module: settings_fields
---

## What is it?
- Kind `setting` in `ws_change_types()`: settings fields changed from an assistant's answer, applied by a person on the card. `update` only, record id 1 (one settings row; `ws_changes_input()` sets it), no tag, table config.
- One change holds the fields of one card of Site Settings (`pg_settings_fields_refusal()`); two cards are two changes.

## Which fields?
- Only the list in `includes/fn/settings_fields.php` (`pg_settings_field_catalogue()`), approved by the architect (2026-12-16).
- General › Organization (name, address 1 and 2, city, state, zip code, country, phone); General › Date and time (Date Format, Time Format), SEO › Search engines (Web Browser Title, Web Browser Description, Allow large image previews), SEO › Social sharing (Share card), SEO › Structured data (the switch), SEO › AI crawlers (Publish llms.txt), Communication › Chat on the site (Bubble label, Welcome message).
- A field off the list does not exist for an assistant: neither read (`pg_settings_fields_read()` selects the listed columns only) nor proposed. A column an upgrade has not made drops its field (`pg_settings_fields_offered()`).
- Left out on purpose (architect, 2026-12-16): the never list of `plans/assistant-reach-settings.md`, plus Support E-mail, logos and icons, tax fields, Timezone, robots/sitemap/JSON-LD texts, Merchant fields, the chat bubble switch, cookie and legal texts.
- The catalogue's `setting` lines repeat the list: `tests/workspace_setting_change_test.php` holds them equal (kind, limit, label, column; share_card's column `__share_card`, the phone's `__organization_phone`: both in config_text).

## How is a value checked and written?
- Architect (2026-12-16): the cards' UPDATEs are not rewritten. Each listed field's posted value passes `pg_settings_field_value()` in its card's save (general, seo, contact `.save.php`), and the apply passes the same rule: the screen and a proposal write the same value.
- `ws_change_write_setting()` → `pg_settings_fields_write()`: one UPDATE of the named columns with `last_modified_user_id`/`_timestamp`, `pg_config_text_save()` for share_card and the phone, then `pg_system_status_forget()` as the screen does; `pg_page_cache_ws_change_dirties()` lists setting (a Workspace POST marks no page itself). llms.txt is served by `get_llms.txt.php`, so no file is written.
- Audit trail: `ws_change_write()` records config with id 0, as the screen does, labelled "Site Settings · Search engines, on Claude's proposal" (`ws_change_audit_target()` gives `id` and `label`; no record kind, so not in its table map).
- Site Log: "Site Settings · Organization (Organization Name, …) was changed in the Workspace, on Claude's proposal.".

## Who proposes and applies it?
- Offered and applied only to a person who may open Site Settings: roles 0 to 2 (`ws_change_setting_allowed()`, as `pg_settings_reader()`).
- No application key or OAuth connection proposes one (`ws_proposal_closed_change()`, 403 with its own sentence), so `api/api-settings-no-endpoint.md` holds.
- Tier 3 (`ws_change_tier3_types()`): it always asks, no agent applies it at once, no Undo. Not a scheduled action's change or rule record (`ws_scheduled_change_skipped()`, `ws_scheduled_record_types()`), not a bulk kind (`ws_bulk_types()`), not in a job's areas (`assist_areas.php`).
- Pinegrap AI's guide (`ws_ai_changes_guide()`) says id 1 and one card a change.

## How is the card drawn?
- `ws_changes_map()` entry: `type_label` "Site Settings · <card>" (`ws_change_setting_heading()`), `icon` bi-gear, `note` "Changes the whole site." (quiet, under the rows), `alone` true: Apply all (AT15) does not count it. Rows, Compare, Apply, Dismiss as any update; "Applied · 11:33".

Related: docs/memory/plans/assistant-reach-settings.md, docs/memory/api/api-settings-no-endpoint.md, docs/memory/workspace/agent-risk-tiers.md
