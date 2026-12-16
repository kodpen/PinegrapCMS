---
name: panel-top-bar-phone
description: Panel top bar (#header) on a phone: below 768px the mascot alone down to 320px, the account button the initials alone, below 576px no quick note, why, the test that keeps it
---

## What does the top bar show below 768px?
- The menu button, the square mascot (the logo link `li.pg-brand-item`, its padding 4px) and the right hand cluster (search, quick note, settings, notifications, account menu, site link). The wordmark (`.pinegrap-logo-word`) and `.pg-navhead` (page title and description) are `display: none` in one `@media (max-width: 767.98px)` block beside the `.pinegrap-logo` rules in `assets/css/backend.src.css`.
- The account button (`#user_menu_toggle.pg-acctbtn`) is the avatar's initials alone in a 44 × 44px circle: the chevron (`.pg-chev`) is `display: none`, the name (`.pg-acctname`) is already hidden below 1024px. It keeps its `title` and opens the account menu's sheet as before. The rule is `.software-container:not(.pg-bar-in-drawer) #header .pg-acctbtn` in a second `@media (max-width: 767.98px)` block, so the drawer's full button is not touched.
- The mascot shows at every phone width down to 320px. Measured on a sandbox (#13273): at 320px the menu button 0-44, the mascot 44-84, search 84, settings 130, notifications 176, the account button 222-266, the site link 276-320: the row is full, nothing overflows. Below 320px the bar would overflow; no block hides the mascot there.
- Below 576px the quick note button (`ul.pg-quick-note-nav`, `ws_notes_quick_markup()`) is `display: none` too: its 44px pushed the mascot off the bar on a phone (owner's report #11187). Notes stay one tap away under My Notes in the main menu.
- Below 576px the "Ask the assistant" button (`ul.pg-assistant-nav`, `includes/fn/assistant_panel.php`) is `display: none` as well, for the same room; the account menu's item "Ask the assistant" opens the Assistant column there (`assistant-panel-screen.md`).
- From 768px up the full logo shows and nothing hides it.

- Page Design Studio prints no top bar; there these rules do not reach the controls in the main menu's drawer (`main-menu-drawer-top-bar.md`).

## Why these widths?
- Owner (2026-12-04, agent channel, issue #13273, seen on a 360px phone): the account menu small and without its arrow, the logo's mascot shown. Before, a `@media (max-width: 389.98px)` block hid `li.pg-brand-item` (controls 348px + mascot 40) and the account button was 68px wide (initials and chevron); since the quick note left the bar below 576px and the button lost its chevron, the 24px won keep the mascot down to 320px.
- 768 is where the full logo stops fitting: the old rule cropped the old lockup to a 14px sliver and the title to a few letters, which the owner saw as cut off, and asked for both to go at phone width (#4529). Since the new logo (owner, 2026-11-04, `ui/brand-logo.md`) a narrow place shows the square mascot, so the mascot came back where the bar has room. The panel's own 1024/1280 breakpoints are untouched.

## What keeps it?
- `tests/panel_header_phone_test.php`: the media blocks (quick note and the 44px account button without chevron included), no `389.98px` block and no rule hiding the logo item at any width, none hiding the mascot outside the 768px blocks, the `pg-brand-item` class in `output_header()`'s markup (`includes/fn/output.php`).

Related: docs/memory/ui/panel-phone-screen-name.md, docs/memory/ui/main-menu-states.md, docs/memory/ui/bootstrap-6.md
