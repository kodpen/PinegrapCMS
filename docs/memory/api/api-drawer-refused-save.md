---
name: api-drawer-refused-save
description: Application Access's edit drawer after a refused Save: reopened on the fault's tab with what was typed, the sentence and focus at the faulty field, rejected IP chips marked
---

## What does a refused drawer Save show?
- The error, and the same drawer open again on the tab of the fault (Overview for name, description, IP list, rate, with Advanced unfolded for the last two; Permissions for Send e-mail without approval), with every typed value of every tab; the head keeps the saved name (#16364). Before, the drawer closed and the typed values were lost.

## How are the typed values handed back?
- `api_app_drawer_typed()` (`includes/api/app_drawer_view.php`, pure) keeps only the drawer's own fields, cut to 5000 characters; no secret or token is ever handed back. Session `api_drawer_typed`, read once, as the AI agent tab's `api_agent_typed`; the script opens `openApp(id, {tab, fold, focus, typed})` over the saved row (`tests/api_app_drawer_typed_test.php`).

## Where is the refusal written?
- Under the field it names, in the drawer, with the look's field error part `pgFieldInvalid(field, true, sentence)`: red edge, the sentence below, `aria-describedby`. Name, Description, Rate limit: under the input; Allowed addresses: under the chips box (`ui/feedback-chips-and-row-switch.md`); Send e-mail without approval: under the row's text. It was only in the page's notice, which the drawer covers at 390 (#16453).
- `api_app_drawer_refused($app_id, $post, $fault, $message, $rejected)` hands `message` (plain text, drawn with textContent) and `rejected`; the page's notice stays as it was, with no second copy in the drawer. A refusal that names no drawer field is written at the top of the open tab (`#d_refusal`).
- The IP list hands every entry that failed (`api_app_ip_allowlist_bad_all()`); those chips take `theme-danger`, the sentence names the first. An IPv4 entry or wildcard with an octet past 255 (999.1.1.1) is refused too (`api_app_ip_octet_too_big()`): the firewall's wildcard form took it, and it matches no address.
- The mark, sentence and chip tone go on the first change: typing in a box, a chip added or removed, the switch turned. Opening another application clears them; the next refusal marks again.

## Where does the focus go?
- To the faulty field once the drawer is open, scrolled into view (`api_app_drawer_fault_field()`): Name, Description, the IP chips' typing box, Rate limit, or the Send e-mail switch with its fold opened. It stayed on Name, the drawer's first field, and the IP list sat below the fold at 390. (#16433)

## Why are the permission counts recounted in openApp()?
- The picker (`assets/js/api_app_access.js`) recounts after a change, click or key; `openApp()` sets the radios without one, and the reopen on page load has none, so "0 / 38 chosen" showed until the first click (#16424). `openApp()` calls `pgAppAccess.refreshAll()`.

## What if a ticked mailbox was removed before Save?
- It is not handed back (`$box_ids`, the boxes that exist now), and the mail section's `set()` (`app_mail_send_view.php`) drops unknown ids too: with none left the switch reads Off and Save asks for a mailbox again. It stayed on with a blank mailbox name, the hidden field posted the removed id and Save was refused again (#16425).

Related: docs/memory/api/api-settings-hunt.md, docs/memory/api/app-mail-send-screen.md
