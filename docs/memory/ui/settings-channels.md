---
name: settings-channels
description: Site Settings › Channels (Workspace) as folded rows: Channel templates, GitHub repositories, Link previews, Calls; each row's closed line and pill
---

## How is the Channels pane drawn?
- As folded rows through `pg_settings_fold()` (`ui/settings-fold-rows.md`), SC1. Order: Channel templates, GitHub repositories, Link previews, Calls (`ws_channels_fold_order()`, `includes/workspace/channels_fold.php`). Row keys are the cards' ids without `pgset-`.
- Each card is still drawn by its own function (`ws_templates_settings_card()`, `ws_github_links_settings_card()`, `ws_link_preview_settings_card()`, `ws_calls_settings_card()`); ids, field and button names, the save (`workspace_channels.save.php`) and the search words are unchanged. A part whose card is not drawn has no row.

## What does each row say closed?
- Channel templates: "6 templates · 1 in the archive" (every template the card lists, built-in and archived ones too; the archive part only when one is archived). No pill.
- GitHub repositories: "2 repositories linked", "1 repository linked" or "No repository is linked yet". No pill; nothing is linked here (`ui/connections-one-place.md`).
- Link previews: "A card under a message's first web address", pill On or Off; on a demonstration site "A demonstration site reads no web addresses." with Off, as the card's own pill.
- Calls: "Voice and video calls · your own relay server" (a relay address is set) or "· no relay of your own", pill On or Off.
- No row asks for attention: the pane opens on Channel templates.

## Where are the line functions tested?
- `tests/settings_channels_fold_test.php`: lines, pills, the rows keeping the cards' names and search labels, the pane through the fold.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md
