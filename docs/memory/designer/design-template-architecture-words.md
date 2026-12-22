---
name: design-template-architecture-words
description: Architecture template wording (2.1.2): its own keys where a shared key's Turkish is another screen's word (Service, Setting, Landscape, Consultation Requests, On site, Feature, Interview)
---

## Which keys does the template not use, and why?
- A shared key carries the Turkish of the screen it was written for, which reads wrong on a studio's site. The template has keys of its own instead; the shared keys keep their Turkish.
- `Service` ("Servis") and `Services` ("Servisler"): `Studio Service` ("Hizmet") labels the field of the project, the enquiry and the consultation; `Our Services` ("Hizmetlerimiz") names the page, the menu item and the footer column.
- `Setting` ("Ayar") and `Landscape` ("Manzara"): `Surroundings` ("Çevresi") is where a project stands, `Landscape design` ("Peyzaj tasarımı") the credit.
- `Consultation Requests` ("Danışma Talepleri") and `My Consultations` ("Danışmanlık Taleplerim"), Law's words: `Requests for a Consultation` ("Ön Görüşme Talepleri") for the staff list, its links and the form's name, `My Consultation Requests` ("Ön Görüşme Taleplerim") in the account.
- `On site` ("Şantiyede") stays the stage of a project and a step of the process; the consultation's meeting place is `At your site` ("Projenin yapılacağı yerde").
- `Feature` ("Özellik") and `Interview` ("Görüşme"): the press pieces are a `Feature article` ("Dosya yazısı") and a `Press interview` ("Röportaj"). A job application's status keeps `Interview`.

## What changes on an installed site?
- Nothing: an installed design keeps the texts it was made with; a design opened again gets the new ones.

## Which tests cover it?
- `tests/design_template_architecture_test.php`: the `test_architecture_…` word tests read every file of the template.

Related: docs/memory/designer/design-template-architecture.md, docs/memory/designer/design-template-salon-words.md
