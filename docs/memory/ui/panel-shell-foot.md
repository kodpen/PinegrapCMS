---
name: panel-shell-foot
description: Panel foot at the window's bottom, none on the Workspace channel view; top bar description ends 16px before the search field; no Ctrl+K there on Workspace screens
---

## Where does the foot (`#footer`, `output_footer()`) stand?
- At the window's bottom when a screen is short, after the content when it scrolls. `body:not(.toolbar) .software-content` is a flex column with `min-height: calc(100vh - var(--pg-navbar-h))` (100dvh where supported), and `> #footer` has `margin-top: auto`. No fixed foot over the content. Built in #11075; owner (2026-11-22, `workflow/decisions-made-workspace-48.md`).
- Before, the foot stood right under the content: in the middle of a short screen, and under the channel's writing box, where it took about 85px of the conversation.
- The foot is 99px high at 1280 (two rows for the guide, one for the product), 53px under a private label, 166px and 95px at 390 (#23755). A screen that fills the window leaves that room: `#explorer_app` (`view_folders.php`) is `calc(100vh - 166px)`, `.ws-app` `calc(100vh - 9.375rem)`; another row in the foot moves both.
- The visual editor (`body.toolbar`) prints no foot and is left out of the rule.
- A flex item is its own formatting context, so a margin of the first or last element inside a direct child of `.software-content` no longer runs out of it. The sweep of every panel screen at 1440px before and after (#11075) found nothing but the foot moved.

## Which screen prints no foot?
- The channel view of `workspace.php`: `body.workspace_channels .software-content:not(:has(.ws-home)) > #footer { display: none }`, and `.ws-app:not(:has(.ws-home))` is `calc(100vh - var(--pg-navbar-h))` high, so the writing box stands at the window's bottom. Today (`.ws-home`, drawn by `showHome()` in the same root) keeps the foot and `calc(100vh - 9.375rem)`, the room of a foot of three rows.
- Hidden by CSS, not left out by `output_footer()`: the script switches between Today and a channel without loading the page, so the server cannot know the view. `output_footer()` prints the same on every screen; a private-label site prints no product lines, only the guide's (`docs/memory/api/agent-guide-panel-foot.md`).

## Where does the top bar's description end?
- From 1400px, where the search field stands in the bar's middle, `.pg-navhead` is at most `min(26rem, calc(50% - var(--pg-searchbar-w) / 2 - 15.375rem))`: 234px for the menu button, logo group and separator in front of it, 16px of gap, less its own 4px end padding. The description ends 16px before the field with an ellipsis; its full text is in the heading's popover.
- The old `50vw - … - 12rem` let the description run 42px under the field at 1400px.
- A private-label logo is never wider than Pinegrap's lockup (149px, `private-label-panel-head.md`), so the 234px hold there too.

## Why no Ctrl+K on a Workspace screen's top bar?
- `body.workspace #header .pg-searchbar-kbd { display: none }`: on a Workspace screen Ctrl+K opens the Workspace's own search, which the list's field in the main menu names.
- The key hint takes the field's own quiet ink, never an `opacity`: at .75 it read 3.7:1 in light and 4.2:1 in dark; now 6.1:1 or more, at rest, hovered and focused (`tests/panel_menu_anchor_kbd_test.php`).
- The field's button has no `aria-label`: its name is the seen "Search...", as WCAG 2.5.3 asks. "Search" beside it failed axe's `label-content-name-mismatch`. The key hint is `aria-hidden` and not part of the name (same test).

## What keeps it?
- `tests/workspace_screen_frame_test.php`: the column and the foot's auto margin, no fixed foot, the channel view's two rules, `output_footer()` deciding the product lines by private label alone, the hidden key.

Related: docs/memory/workspace/workspace-screen-frame.md, docs/memory/ui/panel-top-bar-phone.md
