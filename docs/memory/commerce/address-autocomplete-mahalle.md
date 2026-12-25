---
name: address-autocomplete-mahalle
description: Address autocomplete: a Turkish pick writes the neighbourhood (mahalle) as "<name> Mah." before the street in Address 1, or into Address 2 when Address 1 is full; each provider's field
module: address_autocomplete
---

## Where does a Turkish pick put the neighbourhood (mahalle)?
- Architect (2026-12-02): a Turkish pick keeps its mahalle (issue #12866, PR #12908; it was dropped); only new picks, stored addresses untouched, no column.
- `neighbourhood` is Turkish only: Google `administrative_area_level_4`, else `neighborhood`; Mapbox `neighborhood`, else `locality`; Photon `district`. Other countries leave it empty and keep `district` as before.
- `pg_addr_boxes()` writes Address 1 as "<name> Mah. <street line>" ("Caferağa Mah. Moda Caddesi 12"); a trailing Mahallesi, Mah., Mah, Mh. or Mh is cut first (`pg_addr_neighbourhood_name()`).
- Not written with no street, when the street already holds the name (`pg_addr_fold()`, accents and case ignored) or when it is the İlçe's name.
- Over `pg_address_line_length()` (`address-line-widths-step.md`): Address 1 stays the street, "<name> Mah." goes into Address 2 only when the answer has no street_2; the form fills Address 2 only while empty.
- The suggestion label names it after the street (`pg_addr_label()`; Mapbox's `full_address` through `pg_addr_label_with_neighbourhood()`). Google's list text is Google's own: its address is known only after Place Details.

Related: docs/memory/commerce/address-autocomplete.md
