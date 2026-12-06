---
name: bug-hunt-areas-firewall-settings-fold
description: Bug hunt of Site Settings › Firewall and HTTPS folded rows (firewall_settings_fold.php, 2026-12-06): four faults fixed in the rows' lines and attention, what read clean, what was left
module: firewall_settings_fold
---

## What was looked at?
- `includes/fn/firewall_settings_fold.php` (order, names, icons, every `pg_firewall_fold_<part>()` line and pill, `pg_settings_limits_overview()`) and the facts `includes/settings/firewall.php` and `prep.php` hand them. Test: `tests/settings_firewall_fold_test.php`.

## What was fixed?
- Countries: with the firewall off or in Monitor mode the row opened with "yours is refused" and the card said the site's pages do not open, though the restriction runs only while the firewall is on and refuses only in Block mode. Now attention only in Block mode; Monitor says "yours would be refused in Block mode".
- Limits, Bots, Addresses, Countries: with the firewall off they still read "Unknown bots are refused" or "300 requests a minute from one address". Now they end with "not applied while the firewall is off" when they hold something it would apply.
- Trusted proxies: behind an unlisted reverse proxy on a private network (a container network, a load balancer), the operator's address is private and every visitor shares it; the cards warned, the row said "None listed" and stayed closed. Now "every visitor reads as one address" and attention. Loopback is left out, as the Trusted Proxies card leaves it out (a site opened on its own machine, the sandbox).
- HTTPS: over plain HTTP through an untrusted proxy reporting HTTPS the card says Secure Mode cannot be turned on yet; the row now says "a proxy reports HTTPS but is not trusted" and asks for attention.

## What read clean?
- Row order and faces, the Security Scan line (worst open severity, high or critical opens the row, 300-row cap), the Logs line, the bans sentence and its count past 25, the Limits value rows, HSTS named only with Secure Mode, the CSP mode only with headers on.

## What was left, and why?
- In Monitor mode the Limits and Addresses lines do not say that automatic bans wait: Monitor records rate refusals too, so the line is not false, only incomplete.
- The Firewall card's "Add the address shown in brackets to Trusted Proxies" names no address when the peer is loopback and nothing was forwarded (`prep.php`, outside this area).
- A site on a plain local network (operator browsing from 192.168.x.x straight to the server) also gets the Trusted proxies attention: the card warns there too, naming both causes.
