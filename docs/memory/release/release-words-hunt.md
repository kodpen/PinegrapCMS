---
name: release-words-hunt
description: Bug hunt "is what 2026.11.0 says of itself true" (2026-12-28): how a changelog line was tried, what was mended, which lines need a switch they do not name, what was not tried
module: panel_screens
---

## How was a line tried?
- Its own words typed into the panel's search (Ctrl+K) on a fresh sandbox, in English and Turkish, then the screen opened and the thing done. A feature the search cannot find reads as missing to the person who comes from the release notes.
- A fresh site has the Workspace, Courses, visitor notifications, llms.txt and the AI crawler rules off, and no job runs until the general job is set up: "nightly" and "every day" hold from then on.

## What was wrong?
- 24 screens of the release stood in the menu and not in the search (`ui/command-palette-chips.md`).
- Texts called the Page Design Studio "visual designer", "visual editor" or "Visual Page Editor", and led to settings that do not exist (E-Commerce › Payment, Security, API, Settings › Connections).
- The Workspace's home and tour named the task command `/gorev` in every language. A text outside Turkish names a command by its `en` name of `ws_command_registry()`; Turkish by its `tr` one.
- Changelog lines corrected are named in the PR's body, never written by it (`release/upgrade-changelog-rules.md`).

## Which lines need something they do not name?
- The Page Design Studio's Assistant ("Bind this list to", "Move to variables", Compare) and "Ask the assistant" on every screen: nothing of them is drawn until the Workspace is on and an assistant is set up. "Describe it" says so on its own card.
- The Workspace lines: the switch under Site Settings › Features › Modules. Automation flows and Data tables work without it.
- "Export this view to Excel" is not drawn on a list with no rows (Orders of a new shop).

## What was not tried?
- What needs an account outside (payment services, carriers, marketplaces, Google, Xero, Paraşüt, GitHub, Slack, Pinegrap AI, Claude), calls between two browsers, e-mail in and out, passkeys.
