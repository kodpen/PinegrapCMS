---
name: decisions-made-product-465
description: Decisions made, product part 465 (2026-12-29, owner): the credit limit's warning is enough in the ERP; ARRET, BAJA and STOPP are stop words on every site; the Google Translate line is drawn
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-464.md`.
- All of this part is the owner's, answered by polls in the agent channel on 2026-12-29.

## Is an invoice typed in the ERP refused over the credit limit for orders that wait for their invoice? (#22929)
- Owner (2026-12-29, poll 648): no. "Uyarı yeterli" (the warning is enough).
- With the limit set to refuse, checkout and the counter sale count the customer's orders on account that have no invoice yet. An invoice typed in the ERP counts what the customer owes alone (`erp-credit-owed.md`); its draft's warning names the waiting orders and their sum. No invoice that passes today is stopped.
- Not chosen: the same sum in all three places. The issue closes without a change of code.

## Which words in an answer to a marketing SMS take the customer off the list? (#23421)
- Owner (2026-12-29, poll 649): "ARRET, BAJA, STOPP: her sitede" (on every site). The three join STOP, STOPALL, UNSUBSCRIBE, CANCEL, END, QUIT, IPTAL, RET and DUR. Accents are ignored, so ARRÊT counts.
- Whatever the site's languages: a customer answers in a language of their own, and taking somebody off by mistake is safer than leaving them on. Not chosen: a word counts only where its language is switched on.
- What a stop word writes stays as decided (`decisions-made-workspace-23.md`).

## Is the "powered by Google Translate" line drawn? (#23513)
- Owner (2026-12-29, poll 650): "Çiz, çalışan sitede kapalı başlasın" (draw it; on a running site it starts off).
- The switch in Settings › Languages did nothing, on or off. Now, while it is on, a page that shows a Google translation nobody reviewed carries the attribution line.
- An updated site gets the switch turned off once, by a data step that can run again and changes no schema; a new installation starts with it on. So a running site's page does not change by itself. How it works: `core/content-translation-attribution.md`.
- Not chosen: the line on every running site at once; the switch taken away.
