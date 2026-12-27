---
name: pinegrap-ai-translation-writes
description: PP4f writes: change kinds glossary_term, translation_update and group_members (ai_content_more_kinds.php); rights, ids, what is always asked, the functions shared with the Site API
---

## What do they add?
- Three kinds of `ws_change_types()`, from `ws_ai_cm_kinds()` in `includes/workspace/ai_content_more_kinds.php` (PR #17623), joined through `ws_ai_content_kinds()`.
- `glossary_term` (create, update, delete): language (a target code, or "all" for a term kept in every language, stored as ''), term, translation, keep, case_sensitive, note. The two translation kinds are there only where `pg_tr_ready()`.
- `translation_update` (create): language, with page_id (one page) or group (catalog, services, events, shipping, lists, mails, forms, gallery, pictures, ui), neither for the whole site. Starts "Translate pending".
- `group_members` (update, the id is the contact group's): `add` and `remove` contact ids, `opt_in` with `add` alone. A group filled by rules is refused.

## Who may propose and apply them?
- Pinegrap AI while its application holds the kind's read and write scope (translations, contact_groups); Claude and an application through `workspace.changes.propose`.
- Applying: the translations from the manager role up; members by whoever may change the group, a user-role account only in the groups given to it and only with contacts it already reaches.

## How does Pinegrap AI find the ids?
- `glossary_term` is a `search_records` kind. A `contact_group` it finds is marked read as `group_members` too (`ws_ai_content_rows()`); contacts are the kind `contact`.

## What does a leave apply at once?
- A glossary term is classed may, with Undo for one made or changed; its delete is asked.
- An update sends the texts to an engine that may charge, and members who move are announced and start flows: neither goes back, so both are asks, `ask_always`, every field tier 3, with no Undo.

## What is said where the form is silent?
- The Glossary tab drops a kept term's translation and "every language" of a translated term. Here both are refused in words, so the card shows all that is written; `keep` waits for `translation` (`ws_change_waits_for()`).
- An update with nothing pending ends as failed with "Every text already has a translation: nothing was sent.": the texts are read off the pages only as it is applied.

## Which writes are shared?
- `includes/translate/glossary.php`: the Glossary tab, `/translations/glossary` and the change. `pg_tr_update_refusal()`, `pg_tr_update_open()`, `pg_tr_update()`: the route and the change.
- `pg_contact_group_members_check()` / `_write()` (includes/fn/contacts.php): `POST /contact-groups/{id}/members` and the change.

## How long may a kind's name be?
- 20 characters: `ws_ai_changes.record_type` is VARCHAR(20) and cuts a longer one in silence; the card then never shows and cannot be applied. `group_members` was `contact_group_members` first. `test_ws_change_kinds_fit_their_column` holds it.

## What is left?
- A new campaign has its tool: `pinegrap-ai-campaign-writes.md`. No step names: a translation written or its state set, the pages read again alone, campaign profiles, a group's rules run now. The design routes: `designer/studio-assistant-design-routes.md`.

Related: pinegrap-ai-content-writes.md, pinegrap-ai-campaign-writes.md, workspace-change-moves.md, docs/memory/api/translations-api-updates.md, docs/memory/plans/pinegrap-ai-claude-parity.md
