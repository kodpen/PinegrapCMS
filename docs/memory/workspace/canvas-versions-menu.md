---
name: canvas-versions-menu
description: Versions in the message menu of a canvas in a channel: for which canvases and whom it stands, the drawer it opens, and the sentence of Undo that names it
---

## Where are a canvas's earlier versions after an Undo in the channel?
- In the message's menu: More › Versions. It opens the joined card's Versions drawer (`workspace/canvas-card.md`) for a canvas of one part too. The questions of Undo on a canvas and on a live page name that path, built from the menu's own labels (`lang('More')`, `lang('Versions')`), so a renamed entry renames the sentence.
- Before: the question said "The edit stays among the versions", and a drawing alone had no way to them: the Artifact Canvas opened from a channel has no Versions button (it opens without the file's id).

## Who has the entry?
- `file.canvas_versions` of a message's payload (`ws_canvas_versions_offer()`, `includes/workspace/canvas_card.php`, pure): null for no entry, else {can_restore: {drawing, page}}.
- Two parts: every reader, as the card's own Versions button.
- A live page alone: every reader from its second version on (View source shows them each version); Put back for whoever may write in the channel.
- A drawing alone: from its second version on, only for whoever may put one back, since a drawing version has no Show: the rule of `canvas-restore-rule.md`.
- A file of a group of files and the Files tab have no entry: neither shows Undo.

## How is the drawer filled?
- `PGWsPageCard.versions()` (`workspace_page_card.js`): a joined card brings its list (`file.joined.versions`); a canvas of one part asks `ws_canvas_versions` {message_id} when the drawer is opened, so a message's payload carries no list. The All / Page / Drawing switch shows only when both parts have versions.

## What does Put back this version ask?
- `ws_canvas_part_restore()`, which asks the rule the offer is made by, `ws_canvas_restore_may()` (`canvas-restore-rule.md`).
- Until this change the action was missing from `pg_panel_actions()` (`includes/panel/actions.php`), so the button answered "Invalid action." on the joined card. A new `ws_` action needs its name there and its class in `ws_direct_action_classes()`.

## How was it checked?
- `tests/workspace_canvas_card_test.php`: the offer, the sentence against the menu's label, the registered actions. On a sandbox: a drawing, a page and a two-part canvas edited by an agent, undone, found in the drawer and put back.

Related: docs/memory/workspace/canvas-restore-rule.md, docs/memory/workspace/canvas-card.md, docs/memory/workspace/agent-canvas-edit.md, docs/memory/workspace/message-menu-groups.md
