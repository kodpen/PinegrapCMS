---
name: decisions-made-workspace-53
description: Decisions made, workspace part 53 (2026-11-28 on): My Notes redrawn as two cards opening on a note; the list's "Notifications" row taken back, a notification counted on its channel or tool cell
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-52.md`.

## How are the note list and the note told apart in My Notes? (owner, 2026-11-28, channel message 15435)
- His words: "kullanıcılar soldaki not listesi ile sağdaki not detay alanı arasında bir ayırıcı olmadığı ve notlar birbirine yapışık olduğu için karışıklık yaşadılar. her seferinde yeni not oluştur düğmesine basıp soldaki listeyi tek bir notun alanı olduğunu zannettiler. bu ekranı baştan çiz".
- On the architect's sheet (channel message 15434): "çizim uygun, planı yaz".
- The list is a card of its own with a head ("Notes" and the count) and a line under each row; the note is a second card beside it.
- The screen opens on a note: the one last open, else the first of the list. The empty "pick a note" place and its second "New note" go; "New note" stands once, in the toolbar.
- Why: users in tests took the list for one note's text and made a new note each time.
- Nothing of Notes is taken away: tabs, the lock, My highlights, Import, groups and the order stay.
- Drawing: `workspace/notes-screen-drawing.md`. Built by the plan notes-screen-redraw, closed in #12295.

## Does the Workspace list keep its "Notifications" row? (owner, 2026-11-29, agent channel message 15984)
- His words: "Workspace bildirimleri menü açılınca bildirimin olduğu kanal yerine bildirimler sekmesi için gösterilmesi" and "bildirumler sekmesi bu daha önce gelen kutusu olarak vardı kaldırdık tekrar geri konmuş. Kurgusal bir hata yapilmis".
- Decided: the row leaves and "no Inbox entry" of 2026-11-03 (`decisions-made-workspace-6.md`) holds again; a notification is counted on the row of the channel it is in; the bell stays the one list of notifications.
- It takes back the row of 2026-11-28 (`decisions-made-panel-20.md`), proposed without the 2026-11-03 entry in view.
- Architect (2026-11-29): the main menu's Workspace count is the sum of the counts the list draws, so every number has a row that explains it.
- Architect (2026-11-29): opening a channel reads every notification of it (before: mentions, agent answers and guest messages), so no count stays on a place the reader has opened.
- Owner (2026-11-29, poll 272, message 15996), on a line with no channel: "Araç hücrelerinde de sayılsın", the option that read "Görevler, Notlar, Takvim ve Akışlar hücreleri kendi bildirimlerini de sayar; Çalışma Alanı sayısı hepsinin toplamı olur. Sayı, aracı açınca değil kaydı (görevi, notu) açınca ya da zilde okuyunca düşer."
- Architect (2026-11-29): accent in the list means a notification; My Tasks' due count (owner 2026-11-22) stays, drawn quiet while its cell holds none. A cell counts records, not lines; a line naming no record is read by opening its tool's screen. My Tasks lists the tasks with a notification in a top group, whatever their state. E-mail and scheduled message lines stay in the bell alone: the list has no cell for them.
- Owner (2026-11-29, message 16010): these are the look's own choices and wait for no approval.
- Drawing: `workspace/workspace-notification-places-drawing.md` (messages 15994, 16008). Built as `workspace/workspace-notice-places.md` and `workspace-notice-places-reads.md`.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-notes-list-layout.md, docs/memory/workspace/workspace-notification-places-drawing.md
