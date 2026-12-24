---
name: assistant-screen-mcp
description: The open panel screen over MCP: workspace.screen.get and workspace.screen.fill for a person's own connection, the screen permission, the card "Claude has 12 fields for this screen", what is refused
module: assistant_panel
---

## How does Claude see and fill a person's screen from outside the talk?
- `GET /workspace/screen` (`workspace.screen.get`) and `POST /workspace/screen/fill` (`workspace.screen.fill`), both MCP tools: `includes/workspace/api_screen.php`. The rest is in `ai_screen_outside.php`.
- No second engine: reach, closed screens, keys and values are `ws_ai_screen_reach()`, `ws_ai_fill_look_clean()`, `ws_ai_fill_check()`, `ws_ai_fill_run()`; the browser writes with the same `run()` (`assistant-screen-fill.md`). `ws_ai_fill_file()` takes a talk's request id or a look's id (`s<user>-<hex>`).

## Who may?
- The scope `workspace:screen` (group `screen`, "Your open screen"), one for both routes, with no read half: no consent preset, assistant key or plugin default holds it. A connection made before lacks it and works on; its answer says where it is ticked (`api/api-mcp-missing-permission.md`).
- `ws_api_person_only()`: an application key gets 403 whatever its scopes. A look belongs to the person and the connection that made it; for anybody else it is 404. A disabled account's token is 401.

## How does an idle column hear of it?
- With the bell's look (`check_unread_notifications`, `ui/panel-background-polls.md`): `window.pgAssistantScreen` adds `assistant_screen: {page}` and the answer says `look` and `fill` (id, rev). It then goes every 10 s, only while the switch is on, the column open and the tab in front; off, the bell's 20 s remain.
- The same call refreshes both stamps. It needs the session's own switch and open column, and loads `ai_screen.php` alone, without the Workspace: a function called there loads its own module.
- In front: a visible tab; of two windows side by side the one last used (`localStorage` `pg_assistant_front`). The answer names it: `title`, `screen`.
- The column then posts `assistant_screen` (`do`: look, card, take, dismiss).

## What does a look answer?
- `seen`, `look`, `title`, `screen`, `text`, `fields`, `note`, `last_fill`; else `reason`: off, shut, away (a stamp gone stale: no such tab in front) or late (15 s). On a closed screen the text comes, no fields. A product's variants table is never in it: it is filled from the talk alone.

## What happens to a fill?
- It writes nothing. Between the talk and the writing box stands "Claude has 12 fields for this screen" (the connection's name) with the values, "Fill" and "Dismiss". "Fill" fetches the values, once and only as the card showed them (`rev`); then the usual card with "Undo", and a Close.
- `state` in the answer: shown, elsewhere (another screen is in front; the card shows if the person comes back before that screen is loaded again) or waiting. After 10 minutes it is expired.
- The same values again are the same card (`repeated`), dismissed ones do not come back. Other values for the look are laid over the waiting ones and the card is drawn anew.
- One card a person: another connection gets 409 `screen_busy`, unless the waiting card's screen is no longer in front. Also 409 `screen_off`, `screen_shut`, `screen_away`; 422 when no field may be written.

## What is kept?
- `data/temp/assistant_outside_*`: gone with the switch, a look's file after an hour. The text is dropped once read, the values once written.
- The last look, for the line "Claude looked at this screen, 14:32": `assistant-screen-last-look.md`.

## Tests?
- `tests/assistant_screen_outside_test.php`. On a sandbox: `PHP_CLI_SERVER_WORKERS`, since a look waits for the column's own call.

Related: assistant-screen-fill.md, assistant-screen-look.md, assistant-screen-fill-claude.md, api/api-oauth-consent-presets.md
