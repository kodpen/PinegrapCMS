---
name: decisions-made-product-356
description: Decisions made, product part 356 (2026-12-25, owner polls 498, 500, 502): the shop's return period, no font field for PDFs, "Confirm my address"; a refund attempt's rules
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-355.md`.

## Is the shop's return period the real rule? (owner, 2026-12-25, agent channel poll 498, message 7768)
- Before: a buyer could ask for a return for 14 days, fixed in the code; "Return period (days)" on the SEO screen went to the page markup alone, so a shop told search engines 30 and refused on day 15.
- Asked with three choices: counts once saved in its new place; counts with the update; 14 stays. Owner: "Evet, kaydedilince geçerli".
- Decided: two periods. The legal one comes from the shop's country (EU and EEA, United Kingdom, Türkiye 14 days; Brazil, South Korea, China 7), cannot be set lower there, and is the shop's own number elsewhere. The shop's own period moves to the E-Commerce settings; a buyer may ask until the later day, and the markup reads the same number.
- A running shop changes in nothing by itself: the old number counts once saved in its new place, and System Status says so. Who pays the shipping of a return after the legal period is a setting, "the shop" first.
- Architect: the country list is one array in one function; one function answers until which day a line may be returned. A period per product or group is not in it.

## Does a shop get a font of its own for PDFs? (owner, 2026-12-25, poll 500, message 7804)
- Asked with three choices: an upload field with a one-press download, the field alone, no. Owner: "Hayır, uyarı yeter".
- Nothing is added: a shop writing in Chinese, Japanese, Korean or Thai prints from the browser and the warning of #20290 stays. Not proposed again unless a shop asks.

## How does a member prove their address? (owner, 2026-12-25, poll 502, message 7825)
- Before: only "Forgot password" or a provider sign-in proved it, and an ordinary sign-up never did, so nearly every new account was unproven.
- Asked with three choices: a button with a two-way link; a button that always asks for a new password; no button. Owner: "Düğme, iki yollu bağlantı".
- Decided: "Confirm my address" in My Account mails a link. Opened in the session that pressed the button, the address is proven and nothing is taken away; opened anywhere else it is the "Forgot password" way with what the decision of 2026-12-15 removes. No schema.
- Architect: the link is the reset link (`user.token`); the session keeps a hash of the token it asked for. A new account's welcome mail carries the same link. The button also stands above an unproven account's support requests and where a privacy request waits. Create User and Import Users prove nothing.

## How does a refund attempt behave? (architect, 2026-12-25, under owner poll 501)
- The row is committed before the service is asked; `attempt_key` is sent as the idempotency key where the service takes one. States: asked, done, refused, unclear, checked.
- While an order has an attempt that is asked or unclear, no door sends a new refund: the screen names the attempt, the API answers 409 with its id. "asked" with no answer after a few minutes counts as unclear.
- An unclear attempt is settled by asking the service again (a button and the scheduled run) or by a manager's "I checked", paid or not paid. The API's hour of waiting and the Site Log line found by its text go.
