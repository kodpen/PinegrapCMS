---
name: assistant-permission-card
description: The card "Permission needed" under an assistant's answer: when a tool's stop raises it, who sees "Give the permission", what the yes writes, the request asked again once, each stale press
module: assistant_permission
---

## What does an assistant do when its application lacks a permission?
- Owner (2026-12-24, `plans/flow-draft-in-assistant.md`): "izne ihtiyacı varsa asistan sorar bu kadar basit." The answer carries the card "Permission needed" under it: the application's name, the permission by its Application Access label, one sentence on what the request wanted.
- An application's rights grow only by a person's confirmed click on that card, never by a tool, a request's words, a page's content or an answer. A stop for the person's own right is a sentence, never this card.

## What raises it?
- Pinegrap AI: `ws_ai_permission_stop($row, $result)` in `includes/workspace/ai.php`, the one place every tool's result passes. It reads the result's `permission` list, or the shared refusal "Pinegrap AI's application lacks the permission …"; `lacks: person` raises nothing. A tool with its own wording must return `permission`.
- Claude: the API's missing-scope refusal (`includes/api/response.php`) calls `ws_ai_permission_claude_stop($scope)`.
- Only a permission Application Access offers, the application really lacks and its owner may hold is kept.

## Where is it kept and drawn?
- Key `permission` of `data/assistant_talk/request-<id>.json`, for a Studio request too (not `data/design_ai/`): scopes, app_id, by, state, at; once given also given_by, given_at, again. No table or column.
- One builder, `ws_ai_permission_card()` in `includes/workspace/assistant_permission_card.php`, and one card, `assets/js/pg_assistant_permission.js`, in the panel's Assistant column, a talk, a channel's answer and the Studio's Assistant. The Studio passes its own classes (`look`). The script sits in two bundles, `pg_assistant` and `style_designer_ai` (the shared list of `tests/js_bundles_test.php`); a second load returns at once.
- Sample: Design examples, "Assistant talk"; the script keeps a card by its id, so each pane has its own.

## Who sees the button, and what does the yes write?
- Who may open Application Access, hold the permission themselves and is not outranked by the application's owner (`pg_assistant_permission_can()`). Others read "An administrator gives this permission in Application Access."
- The confirm names the application and the permission. `ws_ai_permission_give()` reads again whether the person may see the request, the application, the offer and the person's right; `pg_assistant_permission_give()` in `includes/fn/assistant_permission.php` is the ONE giver (Site Settings and the Studio's picker use it through `designer_ai_permission.php`). It writes `api_apps.scopes`, an audit record and a Site Log line.
- `ws_ai_permission_ask_again()` queues the request once more in the asker's name, where that person may still ask there.

## What does a stale press say?
- Pressed twice: "The permission was given and the request was asked again."
- Given elsewhere: "The application has this permission now. Write the request again."
- Switched off: "This application is switched off in Application Access."
- Another application chosen: "Another application is chosen for this assistant now."
- No longer offered: "Application Access does not offer this permission."
- Not a request the person may see, or no such card: "The card could not be found."

## Why did the panel answer blank when the giver ran?
- `includes/api/db.php` and `auth.php` end the process without `PG_API_ENTRY`; `pg_assistant_permission_load()` defines it first.
- A unit test does not call it: the real `api_query()` family it loads replaces the stand-ins of `tests/catalog_group_writer_test.php` in the one test process.

Tests: `tests/assistant_permission_card_test.php`, `tests/designer_ai_permission_test.php`.

Related: assistant-talk-overview.md, ../designer/studio-assistant-permission.md, ../workflow/decisions-made-product-207.md
