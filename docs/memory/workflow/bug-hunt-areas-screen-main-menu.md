---
name: bug-hunt-areas-screen-main-menu
description: Hunt of screen-main-menu (2026-11-29, PR #12484): five screens that marked no row, the ERP count against its Overdue list, what read clean
---

## What was the area?
- `screen-main-menu` of `bug-hunt-areas-11.md` (MB1 to MB4): every row's count and active mark, the Workspace's side list, after PL2, PL2b and PL2c moved the menu's Workspace code into `includes/workspace/frame.php`.

## What did it fix? (PR #12484)
- My calendar and Meeting link opened the Workspace list (`ws_side_screen()`) but marked no row: the active-row switch of `output_menu()` lacked them. Customers Report and Referrals Report (Visitors panel) and Delivery problems (Orders panel) marked no row either. Each is now a case of the switch.
- `tests/menu_active_row_test.php` reads every screen `output_menu()` links to, and every file of `ws_side_screen()`, against the switch. A new panel entry fails it until its screen names a row; `view_sessions.php` (two panels) and `api.php` (the list's endpoint) are the listed exceptions.
- The ERP row's red count included sales invoices returned in full, which its Overdue list leaves out (`main-menu-counts.md`).

## What read clean?
- On a `setup_sandbox.sh` instance, Workspace and ERP on, at 1,440 and 390 px, light and dark: the Forms, Products, ERP, Workspace and Automation flows counts after the move, the hint of the active row, no PHP message, no script error, no horizontal scroll.
- Every count loads its own file or one `functions.php` loads; the pinned Incoming e-mail and My Notes rows and the person's status row find their functions in `frame.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/ui/main-menu-counts.md
