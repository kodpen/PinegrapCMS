---
name: decisions-made-product-403
description: Decisions made, product part 403 (2026-12-26, owner polls 581, 584, 585, 586 and his word): a service without staff, a ticket without a date, a region's page, a voice message, an open screen
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-402.md`.

## May a booking service run without a staff member? (owner, 2026-12-26, agent channel poll 581)
- "Evet, hizmet personelsiz olabilsin". Such a service keeps its own weekly hours and needs at least one resource; nobody takes its bookings.
- Architect: the agenda and its filter say "No staff member", its bell goes to who manages bookings, "book with" never offers it, the Coworking template uses it. Columns: `decisions-made-schema-128.md`.

## May an event's product be bought without a date? (owner, 2026-12-26, poll 584)
- "Yalnız bilet olan ürün reddedilsin": where the event takes reservations and the product has nothing to ship and no stock of its own, it is refused without a date; a real product is sold as today and its screen says it is also sold without a date.
- Architect: one function, asked by every door: the Order Form, the cart's quick add, the product page, a cart quote, buying again, the API's and the assistant's order doors, a pasted list. Orders already placed are left.

## Which right does a region ask that draws another page? (owner, 2026-12-26, poll 585)
- "Hepsi sorsun": every classic System region that names another page asks that page's right to view, standing regions too; who lacks it is drawn nothing.
- Architect: cached pages are tried; Site Health names the regions that now draw less, read only. The designed form list widget stays as memory has it.

## May an assistant send a voice message in a person's own talk? (owner, 2026-12-26, poll 586)
- "Evet, kişi açıkça isterse": only when that person asks for one in so many words in that talk and a speech service is set up. Only the text to be spoken goes to the service; the person's recordings stay on the site. Other private channels stay closed, as his earlier word has them.
- Architect: one function says whether the tool is offered and may run; without a speech service it is not offered; the ask is judged from the person's own message of that turn, never from a file, a page or a record. The speech service's privacy text names it.

## What does an open screen show after an assistant's change? (owner, 2026-12-26, agent channel)
- His words: "ürün fiyatı güncellendi, arayüzde hala eski fiyat yazdığı için kullanıcı deneyimini kötü etkiledi ... tablo ve edit sayfalarında bir düzeltme yapabiliriz".
- Architect's shape, before the release: the assistant window tells the page which record changed, by one event; a list draws the row again in place; an edit screen takes the new values when nothing is typed, else a line "This record has changed" with "Reload", and a save over the change is refused as a stale save; a record sent to the bin marks its open screen. One listener in the panel's shared script.
