---
name: decisions-made-product-75
description: Decisions list, product part 75 (2026-11-17): pictures drawn by themselves and by the server (poll 143); looks of the notification block (142) and the meeting link page (144); CH3b's change (145)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-74.md`.

## Are translated pictures drawn by themselves? (owner, 2026-11-17, agent channel poll 143, message 9281)
- He tried picture text translation on dev and wrote in the architect's window: "çeviri çalıştı ancak çeviri ekranından tasarım tuvalini açıp çevir düğmesi bastım da oldu. bunu otomatik yapacak bir sistem geliştirmemiz lazım. lansman sonrası bu özelliği ses getirecek şekilde duyurmayı planlıyorum".
- Asked with three choices (an open panel draws in the background; the server too with nobody there; it stays a button), he chose "Evet, ayrıca kimse yokken sunucu da çizsin".
- So a picture saved in the Artifact Canvas, or one whose translation changed, has its texts translated and its languages drawn with no press: an open panel draws in the background, and with nobody in the panel the server draws the pictures it can (plain text and shapes); the others wait for a panel. The poll told him the server's picture may differ a little from a browser's.
- Architect (2026-12-27): the server also draws a picture layer whose file any visitor can open (`pg_file_open_to_everyone()`, asked at each drawing): a file of the site, raster kinds only; an SVG waits for a panel. "Plain text and shapes" was what the server could do, not his choice.
- It replaces his 2026-11-16 line that only a signed-in person draws (`decisions-made-product-64.md`). Unchanged: the source picture is shown until a language is drawn; a language is drawn only once every text is translated (poll 131); the buttons stay.
- Built in #10409, #10428, #10433 and #10448: `core/picture-text-auto-draw.md`.

## Is the "Bana Haber Ver" block's look accepted? (owner, 2026-11-17, agent channel poll 142, message 9277)
- "Evet, böyle çıksın" to one sheet of nine pictures (VP3 #10288): the first state (heading, text, "Bana Haber Ver"); after a yes "Bildirimler açık." with "Durdur"; the line that says how to allow when the browser blocks notifications; "Bildirimler açılamadı. Lütfen yeniden deneyin." under the button when it fails; dark; the same states on a phone.
- The poll told him: the block shows nothing while "Ziyaretçi bildirimleri" is off (as on every site at first) or in a browser that cannot subscribe; its texts and colours are changed in the visual editor.

## Is the meeting link page's look accepted? (owner, 2026-11-17, agent channel poll 144, message 9289)
- "Evet, böyle çıksın" to one sheet of nine pictures (SL2 #10073, `book_with.php`): the member's services with length and price; the month, the free days and times; the form (name, e-mail, phone, note, the consent box) with the time held for 10 minutes; the form sent empty; the confirmation with the meeting address and "Takvime ekle"; a wrong or dead link; services, times and form on a phone.
- The poll told him in words what the sheet lacked: a time taken meanwhile says "Bu saat az önce alındı. Lütfen başka bir saat seçin." and the times are drawn again.

## Which change did he want on CH3b? (owner, 2026-11-17, agent channel poll 145, message 9290)
- In poll 115 he had chosen "A change is wanted" for "the person the event names" on a flow's task box (CH3b #10077) and written none. Asked which, he typed: "hatırlamıyorum kapatabiliriz."
- The architect's reading, told to him under the poll: the change is withdrawn and the screen goes as it stands; he writes there if he meant the PR itself.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workflow/decisions-made-product-74.md
