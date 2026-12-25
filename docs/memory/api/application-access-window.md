---
name: application-access-window
description: An application of Application Access opens in a window (a dialog of 980 px, a full sheet on a phone): its tabs, the unsaved mark, the one question on closing, a save that changes nothing
---

## What opens when an application is pressed?
- A window of the look, 980 px wide with a body that scrolls (`ui/dialog-tall-content.md`); a full sheet on a phone. New application is a window of its own, 760 px (`application-access-new-sheet.md`).
- `openApp(id, back)` in `api_settings.php` is the one door: a row, New application's "already has a sign-in application" card, a Save that was refused, an act on the Events tab and the AI agent tab (`window.pgApiOpenApp`) all go through it. `back.tab` names the tab; without one it is General, or Events when `back` is given.
- No link of another screen opens an application: they lead to the list, or to `#events`, the card of the site's own webhooks.

## Which tabs, in which order?
- General, Permissions, Events, Connect, AI agent, Devices, Logs; Events, AI agent and Devices only for an application that has them.
- The foot says "{n} of {m} permissions", then Cancel and Save. A locked application, and a tab with nothing to save (Connect, AI agent), show Close alone. The links to the API documentation and Connections stand at the end of the Connect tab.
- Save and Cancel are 44 px high on a phone (`api_app_window_style()`).

## How is a change that is not saved shown?
- The tab whose fields differ from what the window opened with carries a dot and the words "Unsaved changes" for a screen reader.
- `assets/js/api_app_window.js` (`window.pgAppWindow`) compares each tab with a snapshot taken once the stored values are in; what a refused Save hands back counts as unsaved.
- Closing with a change asks once ("Keep editing", "Discard the changes"); a window with none closes at once. A phone's second Back closes a dialog past its `hide` event: the window then opens again on "Keep editing".
- A button that posts one tab (a subscription's Stop, a new secret, a device's Sign out) asks first when another tab holds a change, for the post drops it; Delete does not.

## What does a Save without a change do?
- Nothing: no write, no line in the Site Log. The posted values are compared with the row (`api_app_save_changes()`, `includes/api/app_window.php`) and the answer is "Nothing changed."
- Two people at once: the last Save wins, every field of the form.

## Where is a new key or token shown?
- On the page the answer draws, once, as before: never in an address, in the page's stored state or in the history.
