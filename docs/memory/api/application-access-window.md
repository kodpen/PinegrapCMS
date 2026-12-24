---
name: application-access-window
description: An application of Application Access opens in a window (a dialog of 980 px, a full sheet on a phone): its tabs, the unsaved mark, the one question on closing, a save that changes nothing
---

## What opens when an application is pressed?
- A window of the look, 980 px wide with a body that scrolls (`ui/dialog-tall-content.md`); a full sheet on a phone. New application stays a sheet of its own (`application-access-new-sheet.md`).
- `openApp(id, back)` in `api_settings.php` is the one door: a row, New application's "already has a sign-in application" card, a Save that was refused, an act on the Events tab and the AI agent tab (`window.pgApiOpenApp`) all go through it. `back.tab` names the tab; without one it is General, or Events when `back` is given.
- No link of another screen opens an application: they lead to the list, or to `#events`, the card of the site's own webhooks.

## Which tabs, in which order?
- General, Permissions, Events, Connect, Logs; Devices and AI agent only for an application that has them.
- The foot says "{n} of {m} permissions", then Cancel and Save. A locked application, and a tab with nothing to save (Connect, AI agent), show Close alone.

## How is a change that is not saved shown?
- The tab whose fields differ from what the window opened with carries a dot and the words "Unsaved changes" for a screen reader.
- Closing with a change asks once; a window with none closes at once.

## What does a Save without a change do?
- Nothing: no write, no line in the Site Log. The posted values are compared with the row.

## Where is a new key or token shown?
- On the page the answer draws, once, as before: never in an address, in the page's stored state or in the history.
