---
name: lang-pack-spanish
description: The Spanish panel pack: offered since 2026.11.0 as "Español", its key count, the top-up of later keys, which word was chosen where two competed, what the screens showed
module: software_languages
---

## Since when is Spanish offered?
- 2026.11.0 (#17547): `es` is a line of `pg_software_language_catalog()` with its own name "Español", left to right, week from Monday ([[software-languages]]).
- Its wording is `includes/local/es/<shard>.json`, written in eight steps (#17478 to #17490), terms from [[lang-pack-spanish-terms]].

## How complete is it, and how are later keys added?
- On 2026-12-22: 88,863 of 88,863 Turkish keys after the first top-up (#17665), `lang_pack.php es --check` 0 problems. A key a later PR adds shows in English until a top-up.
- `php tools/lang_pack.php es --missing > <file>`, translate, `php tools/tr_add.php --lang=es --from=<file.json>` ([[lang-pack-translating]]). A sentence that names a button quotes the Spanish label the panel shows.
- `tests/lang_pack_spanish_test.php` stops a top-up that brings back a second word for a settled term, `período`, `vídeo`, « », a space before %, a capital month or day, or a translated slash command.

## Which word was chosen where the steps had two?
- Passkey=Llave de acceso (Access key=Clave de acceso); Hero=Portada; File Manager=Administrador de archivos; Scheduled job=Trabajo programado; Watcher=Seguidor; Rate limit=Límite de frecuencia; Search engine=Buscador; Ban=Bloqueo; a side Drawer=Panel lateral.
- Delivery note=Nota de entrega; Packing slip=Lista de empaque; Purchase order=Orden de compra; Store credit=Crédito de la tienda; Trade-in=Canje; Exchange rate=Tipo de cambio; Statement=Extracto; the GİB e-Invoice and e-Archive=e-Factura, e-Archivo.
- Typed values (`/wake`, `/claude`, `/ai`) stay English. Quotation marks are “ ” or " as in the key.

- Pick wave=Oleada de preparación, Pack=Empaquetar; priorities are feminine (Alta, Media, Baja, Crítica); a hot contact=muy interesado; the canvas's Sticker=Pegatina; a service Desk=Mostrador, Desks=Puestos (it also heads a coworking page).
- A count that can be 1 is worded without a plural: "Entregados: {var:1}", "Veces: {n}", "{var:1} unidad(es)".

## Why are "ago" and "from now" worded first?
- `get_relative_time()` builds `{var:1} minute{suffix:1} {var:2}`; Spanish puts "hace" or "dentro de" (the second value) before the count: "hace 2 día(s)". A wording that keeps the English order prints "2 días hace".

## How is a date written?
- Day first: "martes, 1 de diciembre de 2026"; short "mar 1 dic 2026" (`date_of` in the catalogue, [[date-language-pattern]]). Day and month names are lower case.

## What did the screens show at 1440 and 390 px?
- Opened: the dashboard, Site Settings, orders, shipping, pick waves, products and groups, contacts, campaigns, forms, calendars, File Manager, Designs, the designer, the Workspace (channel, My Tasks, Planning Board, mailbox, Artifact Canvas), the ERP lists and documents, the update screen.
- Not opened: a calendar event, courses, the assistant's talk cards, the pages a site template builds.
- Shortened because they broke a line or left their box: "Edit Featured & New Items", "Format code", the Google Analytics "Tag off · figures not connected" badge, "Close the wave" (Cerrar oleada), the tour's "Next step" (Siguiente), the product screen's section names, the "Edit … Properties" titles.
- Left: the cookie notice's "Rechazar todo" and "Aceptar todo" stand on two lines each; the designer's three palette tabs are cut with an ellipsis, as in English.

## What is still wrong?
- "Start" is one key for a beginning ("Inicio") and for the button that starts the designer's tour; the button wants a key of its own.
- Not wording: the rich text editor has no Spanish file, and a heading made of `{var:1}` prints the noun with its capital ("Crear Calendario").
