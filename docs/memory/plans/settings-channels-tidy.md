---
name: settings-channels-tidy
description: Plan: Site Settings › Channels (Workspace) as folded rows (Channel templates, GitHub repositories, Link previews, Calls), steps SC1 to SC3
priority: 6
---

## What is asked?
- Owner (2026-11-21): every old settings screen made modern. Channels is four open cards; the scan left "the filled New template button, mixed labels" (`settings-scan-findings.md`). Drawn closed: `ui/settings-last-panes-drawing.md`, board A.

## What is there today? (`includes/settings/workspace_channels.php`, 58 lines, read 2026-11-28)
- The pane prints four cards made under `includes/workspace/`.
- `ws_templates_settings_card()` (`templates.php`, `pgset-ws-templates`): a row a template with Copy, Edit, "Move to the archive" or "Bring it back", the marks "Built-in" and "In the archive", "New template".
- `ws_github_links_settings_card()` (`github_links.php`, `pgset-ws-github`): a sentence with the count and "Manage in Connections"; drawn only for a person who may manage the links.
- `ws_link_preview_settings_card()` (`link_preview.php`, `pgset-ws-link-preview`): one switch. `ws_calls_settings_card()` (`calls_settings.php`, `pgset-ws-calls`): the calls switch, background effects, STUN addresses, the relay (TURN) with its secret.
- Saved by `workspace_channels.save.php` (53 lines).

## What must it never do?
- Change a field's or a button's name, id or value, a drawer's id, the save or what it writes; one Save a pane; card ids, anchors and search words stay.
- Show the relay's secret: the box stays empty with "Saved".
- Connect GitHub here: the row says how many repositories are linked and leads to Connections (`ui/connections-one-place.md`).

## Which rows, and what does each say closed?
- Channel templates: "6 templates · 1 in the archive".
- GitHub repositories: "2 repositories linked"; "No repository is linked yet". No row when the card is not drawn today.
- Link previews: "A card under a message's first web address" with the pill "On" or "Off"; on a demonstration site its own sentence.
- Calls: "Voice and video calls", then "your own relay server" or "no relay of your own", with the pill "On" or "Off".

## How are the rows drawn open?
- Channel templates: list rows (the template's tile and name, "Built-in" or "In the archive" as a grey pill, the actions as ghost buttons; on a phone under a "More" menu), five rows then "Show all N" (`ui/settings-assistants-long-lists.md`); "New template" quiet with a plus.
- GitHub repositories: today's sentence and "Manage in Connections" as a quiet button; nothing is linked or removed here.
- Link previews: the switch as a `pg-switch` row with one line of help.
- Calls: the switch, then the groups "Background effects", "Connection (STUN)", "Relay server (TURN)"; the fields under the switch shown while it is on and posted either way; every label in the one label weight.

## Which steps? (one at a time; tests red first)
- SC1 (M) The fold: rows, lines and pills as pure functions in `includes/workspace/channels_fold.php` with its test; the pane through `pg_settings_fold()`.
- SC2 (M) after SC1: the four rows opened as above; the scan's Channels line deleted.
- SC3 (S) after SC2: close-out. `ui/settings-channels.md`, the survey's lines corrected, this file deleted.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/workspace/workspace-settings-row-names.md
