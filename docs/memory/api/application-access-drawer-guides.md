---
name: application-access-drawer-guides
description: What an application's window holds (head, tabs, General, Connect) and the connection guides of api_app_guides(), also step 3 of New application; which guide suits which application
---

## What does an application's window show?
- `#api_window`, a dialog (`application-access-window.md`), drawn by `api_app_drawer_view()` (`includes/api/app_drawer_view.php`). `openApp()` in `api_settings.php` fills it.
- Head: the kind's tile, the name, "Integration · key and secret · Acts as: the application itself" (OAuth and team devices: "sign-in", "the person who signs in"), the list's state as a pill, Close.
- Tabs (`pg-seg`): General, Permissions (its count beside it), Events, Connect, AI agent (`application-access-agent-tab.md`), Devices (Connections on OAuth), Logs.

## What is on General?
- Four facts, the figure cards' compact form (`.pg-figures.pg-figures-sm`, Active `.is-good`, errors above 0 `.is-bad`): Status, Last used, Errors in 24 hours, Owner ("Deleted account" when it is gone). Then Details, a card with the Active switch and the key, Summary (Permissions with Go to permissions; Advanced folded: IP list, end date, rate limit) and Danger at the foot: New secret (the old works a day) and Delete with its confirm.
- Connect ends with the links "API Documentation" and "For the services the site reaches: Connections"; it saves nothing, so its foot has Close alone.
- A locked row hides Save, New secret and Danger (`application-access-keys.md`).

## Which guides are there?
- `api_app_guides($at)` (pure; the site's addresses come in), in order: key_secret, token, console, mcp_signin, devices, agent. Each: icon, tone, title, line, acts (application or person), kinds, secret, intro, steps (title, text, a value with Copy or a link), clients, notes.
- MCP with sign-in: the MCP file address, the compact list's (`mcp-compact-list.md`), Connect to Claude (`claude-connect-button.md`); no short or discovery address. Its `clients` are the steps of each assistant app and developer tool (`application-access-assistant-apps.md`).
- One token: the API and the MCP address and `Authorization: Bearer TOKEN` (`application-access-keys.md`). Agent in a channel has `ways` in place of steps (`api_app_agent_ways()`): where it runs, each way's steps, sketch and start text (`application-access-connect-step.md`). The Claude Console guide copies the start text of the polling way.
- Claude Console: `application-access-console-guide.md`.
- Guide texts go through `lang()`; the start text an agent reads stays English (`workflow/decisions-made-product-92.md`).

## Which guide suits which application?
- `api_app_guide_fit($guide, $kind, $has_secret)`: '' or `kind` / `no_secret`. On Connect every guide is a folded row (`pg_settings_fold_row()`); one that does not suit is greyed (`.api-guide-off`, readable ink, no opacity) and its first line inside says why; the first that suits opens.

## Where else are the guides shown?
- In step 3 of New application, under the one token: `api_app_connect_step()` turns what Create or a new secret handed over in the session (with `start` and `token`) into the step, with the starting point's guide (`api_app_guide_for()`) as numbered steps, then "Connecting another way?" with the other guides that suit. What the step holds: `application-access-connect-step.md`.
- A guide that names a key and a secret names the token first, where the other side takes one (#20332). The automation platform alone asks for the pair.

## Which parts does it use?
- Architect (2026-11-20): no new facts recipe; `.pg-figures-sm` added in "Look A: figure cards". Steps: `.stepper.pg-stepper-cards` (`ui/step-rail.md`). Design examples draws both (DX2, DX3). A fold row in `.pg-card-inner` gets a top border.
- `includes/settings/fold.php` opens under `PG_API_PANEL` too.

Related: docs/memory/api/application-access-new-sheet.md, docs/memory/api/application-access-keys.md, docs/memory/ui/screen-composition-rules.md
