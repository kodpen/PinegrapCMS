---
name: pick-pack-recipient
description: How a pick wave's Addresses, the printed pick list and Pack name an address: the person and the firm on one line, their order by country, the "Ship to" name, right-to-left names
module: pick_waves
---

## How is an address named?
- `pg_pick_recipient_name()` (`includes/fn/pick_waves.php`) is the one writer: "Ann Lee · Blue Catering Ltd". Before, only the person stood there, and a shop that sends to thirty firms opened each order to know the firm.
- The order of the two is the one of the address block and the packing slip (`pg_address_rows()`, `address-in-country-order.md`): the person first; the firm first in Australia, Brazil, or an address in Japanese letters. So it also reads the street, town and state, for their letters; they are not shown.
- No person: the "Ship to" name of the cart stands for them, so two addresses of one firm stay apart ("Office · Blue Catering Ltd"). The buyer's own word ("myself", in any language, `pg_own_recipient_is()`) is left out beside a firm: the firm alone.
- The same name twice is written once, whatever the letter case (Turkish i too) and spaces; a firm of spaces is none.

## Where does it stand?
- Pick wave: under the order number on Addresses, and in the slip button's label for a screen reader. Printed pick list: under each order code. Pack: a line of its own above the scan card (`.pg-pack-recipient`; the heading stands in the top bar, which cut the firm off, so it names the order alone), the buttons after a scan, the select.
- `pg_pick_recipient_beside()` puts it after an order number in plain text, set apart by U+2068 and U+2069 where the directions differ: the date after an Arabic name was laid out as part of it. In markup it is `pg_rtl_isolate()`.

## Who does not get it?
- The site API and the assistant's reading of a wave (`GET /pick-waves/{id}`) and `order.packed` name no recipient, so no firm. The "Make a wave" drawer shows counts only.
- "Packing only" sees it: the packing slip it prints holds the same address.

Tests: `tests/pick_waves_test.php`. Related: docs/memory/commerce/pick-pack-waves.md, docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/pick-pack-slip.md
