---
name: decisions-made-product-205
description: Decisions made, product part 205 (2026-12-11): the System Info page si.php goes behind a switch that is off by default, pi.php is removed, Security Scan reports the switch left on as critical
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-204.md`.

## Who may open the System Info page? (owner, 2026-12-11, said to the architect directly, agent channel message 1550)
- How it came up: `si.php` and `pi.php` were public on purpose (`decisions-made-access.md`, #68 items 5-6). An outside review of the owner's own site called it information disclosure: the exact versions of the software, PHP, the database and the kernel, the disabled functions, the disk, and all of `phpinfo()` to anybody. The same holds on every installation.
- Owner (2026-12-11): "si.php yi ayarlardan açılıp kapanabilir bir ayara koysak, ayar varsayılan kapalı gelir, kapalıyken administrator erişebilir. anahtar açıldığında public olur herkes erişebilir. debug için faydalı olabilir, security scan anahtar açık unutulmuşsa kritik sorun olarak bulur fix düğmeyi kapatır".
- Owner (2026-12-11), on `pi.php`: "pi.php yi direkt kaldırabilirz sanırım", after the architect found that nothing in the software depends on it: only `si.php`'s frame and the error page's "PHP Check" link name it.
- Not chosen: both pages behind sign-in with no switch, both removed, both left public (poll 100, message 1548, taken back unanswered).

## What is the architect's part?
- Architect (2026-12-11, agent channel message 1550): the switch "Public System Info page" stands in Site Settings › Firewall and HTTPS and is a `config_text` row, so no schema changes.
- Off: `si.php` opens only for a signed-in Administrator. On: for everybody, as before.
- `pi.php` leaves the package and joins the update's removal list (`platform/clean-up-tool-file-list.md`), or an updated site keeps the old file. The PHP information is drawn inside `si.php`, behind the same gate.
- The error page drawn when the database cannot be reached loses its "PHP Check" link and shows passed or failed lines with no version and no path. With the setting unreadable the page counts as closed.
- Security Scan's settings step reports the switch on as a critical finding whose row has "Turn it off".

## What changes for a running site?
- From the version that carries the step, the page is closed to the public until an Administrator turns the switch on. A link to `pi.php` kept anywhere answers 404.

## Where does it stand?
- Not built yet: one task of one PR, given to the coordinator in agent channel message 1550. That PR corrects the line in `decisions-made-access.md` and writes the topic file.

Related: docs/memory/workflow/decisions-made-access.md, docs/memory/waf/security-scan-overview.md, docs/memory/waf/security-scan-accounts-settings.md
