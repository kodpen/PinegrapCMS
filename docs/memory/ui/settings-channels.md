---
name: settings-channels
description: Site Settings › Channels (Workspace) as folded rows: Channel templates, GitHub repositories, Link previews, Calls; each row's closed line and pill, and how each is drawn open (SC1 to SC3)
---

## How is the Channels pane drawn?
- As folded rows through `pg_settings_fold()` (`ui/settings-fold-rows.md`), SC1; drawn open in SC2 (#12344); the plan closed in SC3. Order: Channel templates, GitHub repositories, Link previews, Calls (`ws_channels_fold_order()`, `includes/workspace/channels_fold.php`). Row keys are the cards' ids without `pgset-`.
- Each card is still drawn by its own function (`ws_templates_settings_card()`, `ws_github_links_settings_card()`, `ws_link_preview_settings_card()`, `ws_calls_settings_card()`); ids, field and button names, the save (`workspace_channels.save.php`) and the search words are unchanged. A part whose card is not drawn has no row.

## What does each row say closed?
- Channel templates: "6 templates · 1 in the archive" (every template the card lists, built-in and archived ones too; the archive part only when one is archived). No pill.
- GitHub repositories: "2 repositories linked", "1 repository linked" or "No repository is linked yet". No pill; nothing is linked here (`ui/connections-one-place.md`).
- Link previews: "A card under a message's first web address", pill On or Off; on a demonstration site "A demonstration site reads no web addresses." with Off, as the card's own pill.
- Calls: "Voice and video calls · your own relay server" (a relay address is set) or "· no relay of your own", pill On or Off.
- No row asks for attention: the pane opens on Channel templates.

## How is each row drawn open?
- Channel templates (`ws_templates_settings_card($self_url, $viewer, $form, &$all)`, `includes/workspace/templates.php`): a template is a `pg-list-row` (colour tile, name, a line of tasks, notes and uses, "used 1 time" in the singular; "Built-in" or "In the archive" as a grey `pg-pill`). Copy, Edit and "Move to the archive" / "Bring it back" are quiet labelled buttons from 576 px, under a "More actions" menu on a phone.
- Five templates show, then "Show all N" (`ws_assistants_show_all_html()`, `ui/settings-assistants-long-lists.md`) opens the drawer `pgset-ws-templates-all` with every row; the card hands them back through `&$all`. "New template" is quiet with a plus; one line of help. Workspace Settings (`$form === null`) keeps its old card.
- GitHub repositories: the count sentence and "Manage in Connections" as a quiet button; nothing is linked or removed here.
- Link previews: one `pg-switch` row "Show a card under a message's web address" with one line of help, the demonstration sentence in its place on a demo site.
- Calls: the switch row, then the groups "Background effects", "Connection (STUN)", "Relay server (TURN)" and "Test the connection". The fields under the switch (`data-ws-calls-more`) are hidden while calls are off and posted either way. Every label is `pg-field-label`: one weight.

## What did the tidy never change?
- Field and button names, ids and values, the card ids and anchors, the search words, one Save for the pane and what `workspace_channels.save.php` writes.
- The relay's secret is never printed: the box stays empty with "A secret is stored. Type a new one to replace it." GitHub is connected on Connections only (`ui/connections-one-place.md`).
- The scan's Channels faults (the filled New template button, mixed labels) were fixed in SC2 and are gone from `plans/settings-scan-findings.md`.

## Where is it tested?
- `tests/settings_channels_fold_test.php`: lines, pills, the rows keeping the cards' names and search labels, the pane through the fold.
- `tests/settings_channels_opened_test.php`: the template rows, pills, archive buttons posted with `form=`, the phone menu, the five-row cut and drawer, the switch rows, the calls fields hidden only while off, one label weight.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/workspace/workspace-channel-settings.md
