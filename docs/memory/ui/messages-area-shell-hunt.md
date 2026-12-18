---
name: messages-area-shell-hunt
description: Bug hunt of the Communication area shell (2026-12-18): the tab strip ran past its line on tablets and phones; what read clean (gates per role, menu row 9, badge, doors, active row)
module: messages_area
---

## What was fixed?
- The tab strip (`pg_messages_tab_strip()`) folded its labels into icons only under a 576 px window. With all seven tabs (an administrator who reads a mailbox) the full-label strip is 783 px in English, 841 in Turkish and 900 in German, so from 576 px to about 900 px (a tablet, a narrow window) Surveys and Channels sat past the right edge, reachable only by a sideways swipe nobody is shown.
- At 390 px, on Automatic sends ("Otomatik gönderimler") the strip was 392 px in a 358 px line: Channels was cut off; at 360 px even Incoming e-mail's strip overflowed.
- Now (`backend.src.css`, `.pg-messages-tabs`): the strip is a size container. Below 60rem of its own width only the open tab shows its label; below 36rem the strip fills the line and the open tab's label ends in an ellipsis. Its own width, not the window's, so the main menu open or folded counts. Test: `test_messages_area_tab_strip_folds_by_its_own_width` in `tests/messages_area_test.php`.

## What read clean?
- Gates, on a sandbox, roles 0, 1, 2 and role 3 with each right: Campaign Manager (Campaigns, Automatic sends, Templates, Sends, New campaign), contacts right with a group (Surveys alone, which leads to Results), Workspace right (Incoming e-mail with a readable box, Automatic sends through the Flows gate). Every menu entry, strip tab and link inside each tab opened without "Access denied"; no tab hidden that its viewer may open.
- Incoming e-mail's tab follows `ws_mail_list_visible()` as its screen does; with no box or mail tables it is left out and the screen refuses alike.
- Row 9's badge and its Incoming e-mail entry carry the same unread count; the pinned row 27 too, and it lights on `messages_mail.php`.
- The active row: row 9 on every tab, sub-screen and door (add/edit campaign, profiles, survey edit and results, site notifications, the sends calendar, SMS campaign).
- The strip's labels, the menu entries and the badge's hover are all translated.

## What was left?
- Nothing in the shell. The unread count reads the "all" view while the tab opens on "incoming"; the content tab's hunts own that list.
