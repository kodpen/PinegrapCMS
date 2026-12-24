---
name: lang-pack-spanish
description: The Spanish panel pack: offered since 2026.11.0 as "Español", its key count, the top-up of later keys, which word was chosen where two competed, English keys with two senses
module: software_languages
---

## Since when is Spanish offered?
- 2026.11.0 (#17547): `es` is a line of `pg_software_language_catalog()` with its own name "Español", left to right, week from Monday ([[software-languages]]).
- Its wording is `includes/local/es/<shard>.json`, terms from [[lang-pack-spanish-terms]].

## How complete is it, and how are later keys added?
- On 2026-12-24: 92,634 of 92,634 Turkish keys after the third top-up (#20233), `lang_pack.php es --check` 0 problems. A key a later PR adds shows in English until a top-up.
- `php tools/lang_pack.php es --missing > <file>`, translate, `php tools/tr_add.php --lang=es --from=<file.json>` ([[lang-pack-translating]]). A sentence that names a button quotes the Spanish label the panel shows.
- `tests/lang_pack_spanish_test.php` stops a top-up that brings back a second word for a settled term, `período`, `vídeo`, « », a space before %, a capital month or day, or a translated slash command.

## Which word was chosen where the steps had two?
- Passkey=Llave de acceso (Access key=Clave de acceso); Hero=Portada; File Manager=Administrador de archivos; Scheduled job=Trabajo programado; Watcher=Seguidor; Rate limit=Límite de frecuencia; Search engine=Buscador; Ban=Bloqueo; a side Drawer=Panel lateral.
- Delivery note=Nota de entrega; Packing slip=Lista de empaque; Purchase order=Orden de compra; Store credit=Crédito de la tienda; Trade-in=Canje; Exchange rate=Tipo de cambio; Statement=Extracto; the GİB e-Invoice and e-Archive=e-Factura, e-Archivo.
- Close the remainder=Cerrar el resto; Opening balance=Saldo inicial; Till=Caja; Storefront=Escaparate; a booking's Deposit=Anticipo; Manager=Gestor; Repeating invoice=Factura periódica.
- "Document language" is "Idioma de los documentos": the accounts import finds its column by that heading (`erp_import_field_synonyms()`).
- Typed values (`/wake`, `/claude`, `/ai`) stay English. Quotation marks are “ ” or " as in the key.

- Pick wave=Oleada de preparación, Pack=Empaquetar; priorities are feminine (Alta, Media, Baja, Crítica); a hot contact=muy interesado; the canvas's Sticker=Pegatina; a walk-in queue's Desk=Puesto on every queue screen, Desks=Puestos (it also heads a coworking page); a reception or rental desk stays Mostrador.
- Debit=Debe beside Credit=Haber; a bank line that is matched=emparejada, a statement is taken in=incorporar. The steps under an assistant's answer are in the past (Leyó, Buscó).
- A count that can be 1 is worded without a plural: "Entregados: {var:1}", "Veces: {n}", "{var:1} unidad(es)".

## Why are "ago" and "from now" worded first?
- `get_relative_time()` builds `{var:1} minute{suffix:1} {var:2}`; Spanish puts "hace" or "dentro de" (the second value) before the count: "hace 2 día(s)".

## How is a date written?
- Day first: "martes, 1 de diciembre de 2026"; short "mar 1 dic 2026" (`date_of` in the catalogue, [[date-language-pattern]]). Day and month names are lower case. A day the code writes month first ("enero 1") stands after a colon: "Comienzo: {var:1}".

## What did the screens show at 1440 and 390 px?
- Opened (#17547, #17665, #17862, #20233): nearly every list, form and report of the panel, the Workspace, the ERP, the queue, courses, the assistant's cards. Not opened: pages a site template builds, the queue's kiosk, lobby and visitor pages.
- Shortened where they broke a line or left their box: "Cerrar oleada", "Siguiente", "Configurar la planificación", the "Edit … Properties" titles.
- Left: "Rechazar todo" and "Aceptar todo" on two lines each; at 390 px "Semana(s)" in an event's repeat select, "Seleccionar todo" beside a sort button.

## Which English keys were one word for two senses?
- `Open` is the state; a button or link that opens says `Open it` (Abrir). The same for `Archive it`, `Schedule it`, `Has left` (`Left` is the side), `Letter of the service` (`Letter` is the post). `tests/open_button_verb_test.php` holds them.

## What is still wrong?
- "Start" is one key for a beginning ("Inicio") and for the button that starts the designer's tour; the button wants a key of its own.
- Not wording: the rich text editor has no Spanish file, and a heading made of `{var:1}` prints the noun with its capital ("Crear Calendario").
