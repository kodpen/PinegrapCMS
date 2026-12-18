---
name: api-drawer-refused-save
description: Application Access's edit drawer after a refused Save: opened again on the tab of the fault with what was typed, the focus on the faulty field, the permission counts and the Send e-mail line right
---

## What does a refused drawer Save show?
- The error, and the same drawer open again on the tab of the fault (Overview for name, description, IP list, rate, with Advanced unfolded for the last two; Permissions for Send e-mail without approval), with every typed value of every tab; the head keeps the saved name (#16364). Before, the drawer closed and the typed values were lost.

## How are the typed values handed back?
- `api_app_drawer_typed()` (`includes/api/app_drawer_view.php`, pure) keeps only the drawer's own fields, cut to 5000 characters; no secret or token is ever handed back. Session `api_drawer_typed`, read once, as the AI agent tab's `api_agent_typed`; the script opens `openApp(id, {tab, fold, focus, typed})` over the saved row (`tests/api_app_drawer_typed_test.php`).

## Where does the focus go?
- To the faulty field once the drawer is open, scrolled into view (`api_app_drawer_fault_field()`): Name, Description, the IP chips' typing box, Rate limit, or the Send e-mail switch with its fold opened. It stayed on Name, the drawer's first field, and the IP list sat below the fold at 390. (#16433)

## Why are the permission counts recounted in openApp()?
- The picker (`assets/js/api_app_access.js`) recounts after a change, click or key; `openApp()` sets the radios without one, and the reopen on page load has none, so "0 / 38 chosen" showed until the first click (#16424). `openApp()` calls `pgAppAccess.refreshAll()`.

## What if a ticked mailbox was removed before Save?
- It is not handed back (`$box_ids`, the boxes that exist now), and the mail section's `set()` (`app_mail_send_view.php`) drops unknown ids too: with none left the switch reads Off and Save asks for a mailbox again. It stayed on with a blank mailbox name, the hidden field posted the removed id and Save was refused again (#16425).

Related: docs/memory/api/api-settings-hunt.md, docs/memory/api/app-mail-send-screen.md
