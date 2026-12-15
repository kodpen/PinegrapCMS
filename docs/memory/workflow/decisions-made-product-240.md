---
name: decisions-made-product-240
description: Decisions made, product part 240 (2026-12-15): an SMTP port that does not answer is repaired on the same host's other secure port, stored and told; every mail follows E-mail sending's choice
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-239.md`.

## What does the site do when the SMTP port it was given does not answer? (owner, 2026-12-15, said to the architect)
- Before: two answers of a Workspace mailbox failed on a running site; taking it for the port, the owner changed 465 to 587 by hand. The cause was elsewhere (below), but a wrong port is found by hand only.
- Owner: "port yüzündense kullanıcı için doğru portu bulacak otomatik birşeyler ekleyelim", and of his own change: "o konuda ele alınabilir".
- Decided: it widens `decisions-made-product-153.md` from a failed certificate to a port that does not answer. When the connection itself fails (cannot connect, timed out, the server does not speak the port's TLS mode), the site tries the same host's other secure port with full verification, sends there and stores the port when it connects and verifies, and says what it did on the screen and in the Site Log.
- Architect (2026-12-15): the pairs and the rules are decision 153's (587 or 25 to 465 implicit TLS, 465 to 587 STARTTLS; verification never switched off; no sign-in over an unverified connection; the port stored only while the route still names the same host and the failed port). A refused sign-in or a refused message is not a port failure and tries nothing.
- Neither port answers: nothing is stored, and the failure says both were tried and that outgoing mail ports may be closed on this server.
- Running sites: a port that answers is never probed or touched. Covers the system, campaign and Workspace mailbox routes, a test and a real send alike.

## Which way does a mail leave that is neither system nor campaign? (owner, 2026-12-15, said to the architect)
- Owner: "mail() fonksiyonu kalmış yerleri ayarlardaki seçime eşitleyecek düzeltmeyi yapalım".
- Decided: a mail with no server and no connected account of its own leaves the way E-mail sending says system e-mail leaves (connected account, sending service, SMTP server), whatever its type; only campaign mail has a way of its own. PHP `mail()` is used only when the site has set up none of them.
- Before: a Workspace mailbox answering "through the site" (type `workspace`) asked neither, fell to PHP `mail()` and failed as Permanent on a host that switches it off, while system mail left through the SMTP server.
