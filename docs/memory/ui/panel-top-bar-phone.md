---
name: panel-top-bar-phone
description: Panel top bar on a phone: the mascot alone down to 320px, the account button the initials alone, no quick note below 576px, Ask the assistant from 360px, why, the test
---

## What does the top bar show below 768px?
- The menu button, the square mascot (the logo link `li.pg-brand-item`, its padding 4px; under a private label the brand's logo, `private-label-panel-head.md`) and the right hand cluster (search, quick note, settings, notifications, account menu, site link). The wordmark (`.pinegrap-logo-word`) and `.pg-navhead` (page title and description) are `display: none` in one `@media (max-width: 767.98px)` block beside the `.pinegrap-logo` rules in `assets/css/backend.src.css`.
- The account button (`#user_menu_toggle.pg-acctbtn`) is the avatar's initials alone in a 44 × 44px circle: the chevron (`.pg-chev`) is `display: none`, the name (`.pg-acctname`) is already hidden below 1024px. It keeps its `title` and opens the account menu's sheet as before. The rule is `.software-container:not(.pg-bar-in-drawer) #header .pg-acctbtn` in a second `@media (max-width: 767.98px)` block, so the drawer's full button is not touched.
- The mascot shows at every phone width down to 320px. Measured on a sandbox (#13273): at 320px the menu button 0-44, the mascot 44-84, search 84, settings 130, notifications 176, the account button 222-266, the site link 276-320: the row is full, nothing overflows. Below 320px the bar would overflow; no block hides the mascot there.
- Below 576px the quick note button (`ul.pg-quick-note-nav`, `ws_notes_quick_markup()`) is `display: none` too: its 44px pushed the mascot off the bar on a phone (owner's report #11187). Notes stay one tap away under My Notes in the main menu.
- "Ask the assistant" (`ul.pg-assistant-nav`, `includes/fn/assistant_panel.php`) stays on the bar from 360px up, 44 × 44px, in its desktop place (after settings, before the bell).
- Its room: from 360px to 575.98px the site link's 8px `margin-left` is 0 (`(min-width: 360px) and (max-width: 575.98px)` block), so the gap before the link is the cluster's 2px. Measured (#17370): at 360px search 86, settings 132, assistant 178, bell 224, account 270-314, site link 316-360; 375 and 390 the same, nothing overflows.
- Below 360px the button is `display: none` (`(max-width: 359.98px)` block): the row is full at 320px. The account menu's item "Ask the assistant" opens the Assistant column there (`assistant-panel-screen.md`).
- From 768px up the full logo shows and nothing hides it.

- Page Design Studio prints no top bar; there these rules do not reach the controls in the main menu's drawer (`main-menu-drawer-top-bar.md`).

## Why these widths?
- Owner (2026-12-21, agent channel message 4968, #17370): "Ask the assistant" on the phone's top bar, its room from the gap before the site link; the architect set 360px, below which the row is full. Before, it was hidden below 576px and the tester did not find the account menu's item.
- Owner (2026-12-04, #13273, a 360px phone): the account button small without its arrow, the mascot shown. A `389.98px` block used to hide the mascot; the quick note leaving and the chevron's 24px keep it down to 320px.
- 768 is where the full logo stops fitting; a crop read as cut off (#4529). Since the new logo (`ui/brand-logo.md`) a narrow bar shows the square mascot. The panel's 1024/1280 breakpoints are untouched.

## What keeps it?
- `tests/panel_header_phone_test.php`: the media blocks (quick note, the 44px account button without chevron, the button's 359.98px block and the site link's margin from 360px included), no `389.98px` block and no rule hiding the logo item at any width, none hiding the mascot outside the 768px blocks, the `pg-brand-item` class in `output_header()`'s markup (`includes/fn/output.php`).

Related: docs/memory/ui/panel-phone-screen-name.md, docs/memory/ui/main-menu-states.md, docs/memory/ui/bootstrap-6.md
