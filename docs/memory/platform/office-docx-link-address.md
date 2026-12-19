---
name: office-docx-link-address
description: The Word document Link window's address rule (linkAddress() in pg_office_view.js): when a scheme is read, when https:// is added, a host with a port
---

## When does the Link window read a scheme in the typed address?

- Only when the text starts with letters and a colon and what follows the colon is not a port: up to 5 digits, then `/`, `?`, `#` or the end. `mailto:`, `tel:`, `https://`, `javascript:` stay schemes; `example.com:8080` and `localhost:3000` do not.

## Which bare addresses get https://?

- A host with a dot (`example.com/fiyat`) or a host and port, dot or not (`example.com:8080/docs`, `localhost:3000`). Before the fix of issue #16997 a host and port was read as a scheme and refused.
- `#anchor`, `/docs/a`, `docs/a`, a word, a port longer than 5 digits are refused, as before; an e-mail address gets `mailto:`, a phone number `tel:`.

## Where is it tested?

- `tests/office_docx_link_port_test.php`, in Node; each result is checked against `pg_office_docx_link_value()`, which already takes `https://host:port/…`.
