<p align="center">
  <img src=".github/readme/logo.webp" width="440" height="111" alt="Pinegrap: das Astronauten-Eichhörnchen in seinem Weltraumfenster und der Schriftzug Pinegrap">
</p>

# Pinegrap CMS

[English](README.md) | [Türkçe](README.tr.md) | **Deutsch**

![PHP-Version](https://img.shields.io/badge/PHP-7.1%20--%208.6-777BB4?style=flat-square&logo=php)
![Datenbank](https://img.shields.io/badge/MySQL%205.7%2B%20%7C%20MariaDB%2010.2%2B-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Lizenz](https://img.shields.io/badge/License-MIT-green?style=flat-square)
![Status](https://img.shields.io/badge/Status-Active%20Development-success?style=flat-square)

Pinegrap ist eine quelloffene All-in-one-Website-Plattform in PHP. Eine Website mit eigenem Design, ein Online-Shop, Buchhaltung (ERP), ein Team-Arbeitsbereich und eine externe API leben in einer Codebasis, und eine neue Website ist mit einer fertigen Designvorlage in wenigen Minuten online. Ein eingebauter MCP-Server lässt KI-Apps wie Claude und ChatGPT mit den eigenen Rechten einer Person an der Website arbeiten.

Pinegrap ist aus LiveSite hervorgegangen und wird seit 2017 von Kodpen entwickelt. Es läuft überall, wo PHP läuft, vom geteilten cPanel-Konto bis zum eigenen IIS-Server, ohne Composer-Schritt, ohne Build-Pipeline und ohne externen Dienst, der eingerichtet werden muss.

<p align="center">
  <img src=".github/readme/hero.webp" width="100%" alt="Die Website eines Cafés, geöffnet im Page Design Studio, daneben dieselbe Website auf einem Smartphone">
</p>

<p align="center">
  <a href="https://youtu.be/iNKmNeI_vMo">Pinegrap in 85 Sekunden ansehen</a> ·
  <a href="https://youtu.be/FMUcJ0iMRPk">So ist Pinegrap aufgebaut (15 Minuten)</a> ·
  <a href="https://youtu.be/xpqrF2ETD6k">Pinegrap AI bei der Arbeit</a>
</p>

---

## Links

| | |
|---|---|
| **Website** | [pinegrap.com](https://pinegrap.com) |
| **Funktionen** | [pinegrap.com/features](https://pinegrap.com/features) |
| **Dokumentation** | [pinegrap.com/introduction](https://pinegrap.com/introduction) |
| **Änderungsprotokoll** | [pinegrap.com/changelog](https://pinegrap.com/changelog) |
| **Live-Demo** | [demo.pinegrap.site](https://demo.pinegrap.site) |
| **Videos** | [pinegrap.com/media](https://pinegrap.com/media) |

---

## Demo ausprobieren

[demo.pinegrap.site](https://demo.pinegrap.site) ist eine **Demo-Installation** von Pinegrap für alle, die es vor der Installation ausprobieren möchten: Website ansehen, das Control Panel öffnen und mit dem visuellen Editor eine Seite bauen. Bitte dort keine echten persönlichen Daten oder Zahlungsdaten eingeben.

---

## Designvorlagen

Eine neue Website beginnt mit einem fertigen Design, nicht mit einer leeren Seite. Pinegrap bringt mehr als 50 Vorlagen mit, vom Café, Theater oder Reisebüro bis zum Online-Shop, Nachrichtenportal oder zur Klinik. Jede bringt ihre Seiten, Menüs und Beispielinhalte mit, hat eine Live-Vorschau und bleibt im Page Design Studio vollständig bearbeitbar.

<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce)" srcset=".github/readme/templates-tour-still.webp">
    <img src=".github/readme/templates-tour.webp" width="100%" alt="Sechs Websites aus den Vorlagen nacheinander: ein Café, eine Konferenz, eine Galerie, ein Marktplatz, ein Theater und ein Reisebüro">
  </picture>
</p>

<p align="center">
  <img src=".github/readme/templates-wall.webp" width="100%" alt="Eine Wand aus Startseiten, erstellt mit sechzehn verschiedenen Designvorlagen">
</p>
<p align="center"><sub>Alles echte Seiten einer Pinegrap-Website, aufgenommen so, wie die Vorlagen sie installieren.</sub></p>

---

## Pinegrap AI, Claude und Ihr eigener Assistent

Assistenten, die die ganze Website kennen: Shop, Seiten, Buchhaltung, Arbeitsbereich. Fragen Sie in eigenen Worten; sie antworten mit Ihren Rechten aus den Datensätzen der Website, und die vorgeschlagenen Änderungen warten als Karten, **bis Sie auf Anwenden klicken**.

<p align="center">
  <img src=".github/readme/assistant.webp" width="100%" alt="Claude in einem Kanal des Arbeitsbereichs: Es nennt die Produkte, die ausgehen, und schlägt eine Aufgabe und zwei Produktänderungen vor, jede mit einer Schaltfläche zum Anwenden; daneben die Assistentenspalte mit Pinegrap AI">
</p>
<p align="center"><sub>Claude antwortet dem Bestellteam und schlägt die Änderungen vor; daneben ist die Assistentenspalte geöffnet.</sub></p>

<table>
  <tr>
    <td width="25%" align="center" valign="top"><h3>400+</h3>Werkzeuge für Claude und andere KI-Apps</td>
    <td width="25%" align="center" valign="top"><h3>120+</h3>Arten von Änderungen, die sie vorschlagen</td>
    <td width="25%" align="center" valign="top"><h3>700+</h3>Endpunkte in der API der Website</td>
    <td width="25%" align="center" valign="top"><h3>10</h3>fertige Skills für Claude</td>
  </tr>
</table>

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>Pinegrap AI</h3>
      <p>Der eigene Assistent des Control Panels, auf jeder Ansicht. Teil von Pinegrap Premium.</p>
      <ul>
        <li><b>Liest die Website für Sie:</b> Verkäufe, Bestand, Bestellungen, Besucher, E-Mails und Berichte</li>
        <li><b>Bereitet die Änderung vor:</b> Preise, Produkte, Angebote, Menüs, Formulare und Seiten, viele Datensätze auf einmal</li>
        <li><b>Gestaltet:</b> Seiten im Page Design Studio, Live-Seiten, Plakate, Folien, Bilder und Videos</li>
        <li><b>Schreibt:</b> Blogbeiträge, Dokumente, Produkttexte und Antworten</li>
        <li><b>Erledigt die Routine:</b> Aufgaben, Erinnerungen und Abläufe aus einem einzigen Satz</li>
      </ul>
      <p><a href="https://youtu.be/xpqrF2ETD6k"><strong>Pinegrap AI bei der Arbeit ansehen</strong></a></p>
    </td>
    <td width="50%" valign="top">
      <h3>Claude</h3>
      <p>Ihr eigenes Claude, verbunden über den eingebauten MCP-Server.</p>
      <ul>
        <li><b>Arbeitet auf der ganzen Website:</b> Shop, ERP, Inhalte, Formulare, Kalender und Arbeitsbereich</li>
        <li><b>Gehört zum Team:</b> ein Mitglied Ihrer Kanäle, das antwortet, Aufgaben übernimmt und Änderungen vorschlägt</li>
        <li><b>Baut:</b> Live-Seiten und Leinwände, die mit Ihren Tabellen verbunden sind</li>
        <li><b>Kennt die Arbeit:</b> Skills für Bestellungen, Produkte, Seiten, Blogbeiträge, Formulare, E-Mail und Ihren Tag</li>
        <li><b>Überall, wo Sie es nutzen:</b> Claude-App und Claude Code; auch ChatGPT und andere MCP-Apps verbinden sich</li>
      </ul>
      <p><a href="https://pinegrap.com/claude"><strong>Claude verbinden</strong></a> · <a href="https://github.com/kodpen/pinegrap-claude-plugin">Plugin für Claude</a></p>
    </td>
  </tr>
</table>

### Bringen Sie Ihren eigenen Assistenten mit

Sie nutzen schon ChatGPT, Gemini oder ein anderes Modell? Verbinden Sie es mit Ihrem eigenen Schlüssel, auf jeder Pinegrap-Website. Es besteht einmal einen kurzen Fähigkeits- und Sicherheitstest und arbeitet dann im Panel mit denselben Werkzeugen und derselben Schaltfläche zum Anwenden wie Pinegrap AI.

<p align="center">
  <b>ChatGPT</b> · <b>Gemini</b> · <b>Claude</b> · <b>Perplexity</b> · <b>Grok</b> · <b>Mistral</b> · <b>DeepSeek</b> · <b>Qwen</b><br>
  <sub>dazu OpenRouter, Azure OpenAI oder ein Modell auf Ihrem eigenen Server</sub>
</p>

<table>
  <tr>
    <td width="33%" valign="top"><b>Spricht mit Ihnen</b><br>In der Assistentenspalte, in Kanälen, bei Notizen und Aufgaben. Er liest die Website mit Ihren Rechten, nie mit mehr.</td>
    <td width="33%" valign="top"><b>Bereitet Änderungen vor</b><br>Produkte, Preise, Bestellungen, Rechnungen, Inhalte und Formulare, viele Datensätze auf einmal, als Karten, die Sie anwenden.</td>
    <td width="33%" valign="top"><b>Gestaltet</b><br>Seiten im Page Design Studio, Plakate und Folien auf dem Artifact Canvas, Schritt für Schritt und jeder Schritt umkehrbar.</td>
  </tr>
  <tr>
    <td width="33%" valign="top"><b>Sieht</b><br>Ihre angehängten Bilder und das Design, an dem er arbeitet, wenn sein Modell Bilder lesen kann.</td>
    <td width="33%" valign="top"><b>Arbeitet in Abläufen</b><br>Füllt ein Feld einer Automatisierung aus, gibt seine Meinung zu einer Freigabe, schreibt Ihren Tagesüberblick.</td>
    <td width="33%" valign="top"><b>Oder kommt von außen</b><br>Assistenten-Apps mit MCP melden sich an der Website an und arbeiten aus ihrem eigenen Fenster.</td>
  </tr>
</table>

<p align="center"><sub>Pinegrap AI, 3D-Zeichnungen und der Site keeper gehören zu Pinegrap Premium; der Site keeper kann auch mit Ihrem eigenen Assistenten laufen.</sub></p>

### Site keeper, der Wächter Ihrer Website

Geben Sie Ihrer Website einen Wächter. Sagen Sie in eigenen Worten, worum er sich kümmern soll, oder wählen Sie fertige Aufgaben; einmal erlaubt, wacht er von selbst auf, erledigt die Arbeit und schreibt Ihnen, Tag und Nacht.

<p align="center">
  <img src=".github/readme/site-keeper.webp" width="100%" alt="In der Mitte das Astronauten-Eichhörnchen von Pinegrap, darum acht Aufgaben des Wächters: Website beobachten, Sicherheit beobachten, Tagesüberblick, Blogbeitrag schreiben, Bestellungen verfolgen, Katalog pflegen, Kommentare beantworten, Website aufräumen">
</p>

#### Er stellt sich selbst den Wecker

Ein fester Zeitplan ist nur die halbe Arbeit. Wenn etwas noch einmal angesehen werden muss, wählt der Wächter die Zeit selbst, hinterlässt sich eine Notiz und wacht dann auf, ohne dass jemand angemeldet ist: die unbezahlte Bestellung morgen um zehn, die reparierte Seite in einer Stunde, die Aktion am Morgen ihres Starts. Von fünf Minuten bis drei Monate im Voraus; Sie sehen jeden wartenden Wecker und können ihn entfernen.

<p align="center">
  <img src=".github/readme/site-keeper-wakes.webp" width="100%" alt="Ein Vorgang in vier Karten: Am Montag weckt eine neue, noch unbezahlte Bestellung den Wächter; er stellt sich selbst den Wecker auf Dienstag 10:00; er wacht auf und sieht, dass sie noch unbezahlt ist; er schreibt dem Inhaber und sieht am Freitag wieder nach">
</p>

<table>
  <tr>
    <td width="33%" valign="top"><b>Passt auf</b><br>Warnungen, Fehlerseiten, verstummte Formulare, eine volle Festplatte, ein fehlgeschlagenes Backup, unbezahlte und verspätete Bestellungen, knapper Bestand: Sie erfahren es vor Ihren Kunden.</td>
    <td width="33%" valign="top"><b>Packt an</b><br>Jede Woche ein Blogbeitrag in allen Sprachen der Website, reparierte Links und ergänzte Texte, Kommentare in Ihrem Ton beantwortet.</td>
    <td width="33%" valign="top"><b>Gibt Rechenschaft</b><br>Jeder Lauf wird protokolliert und lässt sich rückgängig machen. Ruhezeiten, Ausgabengrenze und Probewoche bestimmen Sie; Preise, Bestand, Rollen und Schlüssel rührt er nicht an.</td>
  </tr>
</table>

### Was die Assistenten noch können

<table>
  <tr>
    <td width="33%" valign="top"><b>Merkt sich</b><br>Was Sie ihm sagen, bleibt beim Kanal, bei der Person oder bei der Website; Sie können es berichtigen oder vergessen lassen.</td>
    <td width="33%" valign="top"><b>Bringt es zu Ende</b><br>Rechnung, Lieferschein und Versandetikett einer Bestellung kommen als eine Karte; eine Freigabe erledigt sie der Reihe nach.</td>
    <td width="33%" valign="top"><b>Prüft die eigene Arbeit</b><br>Es sieht sich die Seite oder das Bild an und bessert nach, bevor Sie es sehen.</td>
  </tr>
  <tr>
    <td width="33%" valign="top"><b>Sucht im Web</b><br>Pinegrap AI antwortet mit Quellen, neben dem, was die Website selbst weiß.</td>
    <td width="33%" valign="top"><b>Macht dort weiter, wo Sie waren</b><br>Frühere Gespräche werden aufgelistet, durchsucht, angeheftet und fortgesetzt.</td>
    <td width="33%" valign="top"><b>Sieht Ihren Bildschirm</b><br>Wenn Sie es einschalten, sieht der Assistent, was Sie sehen, und hilft an Ort und Stelle.</td>
  </tr>
</table>

---

## Was steckt drin?

Ein kurzer Überblick; die vollständige Liste steht auf [pinegrap.com/features](https://pinegrap.com/features).

### Page Design Studio und Artifact Canvas

<p align="center">
  <img src=".github/readme/artifact-canvas.webp" width="100%" alt="Artifact Canvas mit einem geöffneten Plakat: eine Café-Website in einem Telefonrahmen, links die Werkzeuge, rechts die Einstellungen des Rahmens; daneben vier der fertigen Designs">
</p>
<p align="center"><sub>Artifact Canvas: ein fertiges Design, in dessen Telefon eine Seite der Website steht.</sub></p>

* **Page Design Studio:** Seiten per Drag-and-drop mit Bootstrap 5 oder eigenem CSS, Looks und Farbpaletten, gemeinsame Komponenten, Entwürfe und Versionsverlauf, ein Code-Editor neben der Arbeitsfläche, responsive Bilder als AVIF oder WebP, Interaktionen und klickbare Prototypen, die per Link geteilt werden.
* **Designvorlagen:** mehr als 50 fertige Designs (Online Store, Restaurant, Hotel, Klinik, Kanzlei, Nachrichtenportal, Online-Kurse und viele mehr) zur Auswahl bei der Einrichtung, jedes mit Live-Vorschau, dazu HTML-/ZIP-Import und Importer für Exporte aus WordPress, WooCommerce, Shopify, Squarespace (Seiten, Beiträge und Produkte), Webflow und Wix (Sammlungen und Produkte).
* **Artifact Canvas:** der eigene Bildeditor von Pinegrap, überall dort, wo ein Bild bearbeitet wird: Ebenen und Gruppen, mehr als vierzig fertige Designs, Canva-Designs als Ebenen (.pptx), Textstile und Fotorahmen, Animationen, Videos und Präsentationen sowie Bilder, die zusammen mit der Website übersetzt werden.
* **Dateien:** ein Dateimanager mit Word- und Excel-Vorschau, eine Auswahl für Dateien, Bilder und Seiten auf jeder Ansicht und Dateien direkt aus Google Drive, OneDrive und Dropbox.

### E-Commerce und ERP

* **Shop:** ein Katalog mit Varianten und Bundles, Kampagnen, Gutscheine, Geschenkkarten und Guthaben, Abonnements, Wunschlisten, Bewertungen verifizierter Käufer und Retouren; Märkte in der Währung des Käufers und EU-Mehrwertsteuer mit One-Stop-Shop-Bericht (OSS).
* **Zahlung und Versand:** Stripe (Karte, Apple Pay, Google Pay, iDEAL, Klarna und weitere), PayPal, iyzico und PayTR; Versandetiketten und Live-Versandkosten, Lagerbestand pro Standort und eine Kassenansicht.
* **Vertriebskanäle:** Produkt-Feeds für Google Merchant Center und KI-Einkaufsassistenten sowie Verkauf auf Amazon, eBay, Etsy, TikTok Shop, Trendyol und n11.
* **ERP:** Kunden- und Lieferantenkonten, Rechnungen, Angebote, Lieferscheine, Bestellungen beim Lieferanten, Lager, Kasse und Bank, Berichte, automatische Rechnungen für Webbestellungen, Xero-Synchronisierung sowie E-Rechnung / E-Archiv über Logo İşbaşı oder Paraşüt.

### Arbeitsbereich

* **Teamarbeit:** Kanäle, Aufgaben, eine Planungstafel, ein Kalender, Notizen, Gasträume, Freigaben, Zeiterfassung und geplante Aktionen.
* **Gespräche und E-Mail:** Sprach- und Videoanrufe mit Bildschirmfreigabe und eingehende E-Mails, die in einem Kanal ankommen.
* **Automatisierung:** Workflow-Tabellen, Abläufe, die als Kästen und Pfeile auf einer Fläche gezeichnet werden, und Live-Seiten und Canvases in Kanälen.
* **Agenten:** Pinegrap AI, Claude oder eigene Agenten helfen in Kanälen und Aufgaben, jeder innerhalb der Änderungen, die er machen darf.

### Verbindungen und KI-Integrationen

* **MCP-Server und OAuth 2.1:** KI-Apps wie Claude und ChatGPT verbinden sich mit den eigenen Rechten einer Person mit der Website und arbeiten mit Hunderten von Werkzeugen.
* **Externe API:** Schlüssel mit Berechtigungen, eine OpenAPI-Beschreibung, Webhooks und Verbindungen für Automatisierungsplattformen.
* **Verbundene Dienste:** Google- und Microsoft-Konten für E-Mail und Backups, Google Analytics und Search Console, Slack, Microsoft Teams und Telegram für Warnungen, S3-kompatibler Speicher, MailChimp und Cloudflare; entfernte MCP-Server wie Notion, Linear und GitHub werden mit einem Klick zum Arbeitsbereich hinzugefügt.
* **KI im Produkt:** Mit KI schreiben für Produkt- und Seitentexte, eine ganze Website als Entwurf aus einer Beschreibung, llms.txt und Regeln für KI-Crawler sowie eine KI-Sichtbarkeitsansicht unter Besucher.

### Außerdem

* **Inhalte:** Seiten, Blog, Fotogalerien, Menüs, Kommentare, Formulare mit bedingten Feldern, Schritten und einem Zahlungsschritt, Kalender mit Reservierungen, Terminbuchung, Websitesuche und ein Papierkorb.
* **Mehrsprachige Websites:** Seiten, Shop, Formulare und E-Mails in weiteren Sprachen unter einem Präfix wie `/en/`, eine Übersetzungsansicht mit mehreren Übersetzungsdiensten und automatische Sprachweiterleitung.
* **Anmeldung und Sicherheit:** Anmeldung mit Google, Microsoft oder Apple, Zwei-Schritt-Anmeldung und Passkeys, Rollen, signierte Software-Updates, Export und Löschung personenbezogener Daten für DSGVO-Anfragen und eine eingebaute Web Application Firewall mit Bot-Kontrolle, Ratenbegrenzung, Länderbeschränkung und Sicherheits-Headern.
* **Betrieb:** eine Besucherübersicht mit Seitengeschwindigkeit echter Nutzer, ein SEO-Score und ein nächtlicher Barrierefreiheitsbericht (WCAG 2.2); ein eingebauter Seiten-Cache; Systemstatus mit Reparaturen per Klick; geplante Backups mit entfernten Kopien und ein Backup vor jedem Update; ein Wartungsmodus; Updates aus dem Control Panel.
* **Control Panel:** Englisch, Türkisch, Deutsch, Spanisch und Französisch, als App installierbar, mit einem Dashboard, das jede Person selbst anordnet, und einer „?“-Schaltfläche auf jeder Ansicht, die deren Dokumentation auf pinegrap.com öffnet.

### Stolz monolithisch

* **Kein Composer, keine Build-Pipeline, kein `node_modules`.** Dateien hochladen, Installer ausführen, fertig.
* **Eine Codebasis, ein Deployment.** Alles wird zusammen ausgeliefert und über versionierte Upgrade-Schritte zusammen aktualisiert.
* **Läuft, wo PHP läuft.** Eine Codebasis mit Produktionsgeschichte bis 2001, die sich wenn nötig noch per einfachem FTP ausrollen lässt.

---

## Screenshots

<table>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/dashboard.webp" alt="Das Dashboard: Bestellungen und Besuche des Tages, Ziele und Systemstatus">
      <p align="center"><sub>Dashboard: die Zahlen des Tages, Ziele und Systemstatus</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace.webp" alt="Der Arbeitsbereich: ein Teamkanal mit seinen Nachrichten und Tabs für Board, Entscheidungen und Dateien">
      <p align="center"><sub>Arbeitsbereich: Teamkanäle mit Aufgaben, Entscheidungen und Dateien</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/orders.webp" alt="Die Bestellübersicht: Umsatzsummen, ein Diagramm der meistverkauften Produkte, Zahlungsarten und die Bestellliste">
      <p align="center"><sub>Bestellungen mit Umsatzdiagrammen und Filtern</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-dashboard.webp" alt="Die ERP-Übersicht: Forderungen, Verbindlichkeiten, Umsatz und Gewinn des Monats, Kasse und Bank">
      <p align="center"><sub>ERP: Kasse, Bank und Forderungen</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace-board.webp" alt="Die Planungstafel: die Woche jedes Teammitglieds und ihre Auslastung">
      <p align="center"><sub>Planungstafel: die Woche aller und ihre Auslastung</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/page-designer.webp" alt="Page Design Studio: links die Bausteine, auf der Fläche die Seite, rechts die Einstellungen der gewählten Überschrift">
      <p align="center"><sub>Page Design Studio</sub></p>
    </td>
  </tr>
</table>

<p align="center">
  <img src=".github/readme/phones.webp" width="100%" alt="Vier Smartphones: ein Shop, das Dashboard, eine Reise-Website und ein Kanal des Arbeitsbereichs">
</p>
<p align="center"><sub>Auf dem Smartphone: ein Shop, das Dashboard, eine Reise-Website und der Arbeitsbereich</sub></p>

<details>
<summary><strong>Weitere Ansichten</strong></summary>
<br>

<table>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/automation-flow.webp" alt="Ein Ablauf: ein Zeitauslöser, eine Bedingung für niedrigen Bestand und eine Benachrichtigung">
      <p align="center"><sub>Automatisierte Abläufe</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/connections.webp" alt="Die Ansicht Verbindungen: externe Dienste der Website und ihr Zustand">
      <p align="center"><sub>Verbindungen</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-invoices.webp" alt="Die Rechnungsliste: Nummer, Daten, Konto, Status und offener Betrag">
      <p align="center"><sub>ERP-Rechnungen</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/dashboard-visitor-map.webp" alt="Das Dashboard: die Zahlen des Tages, eine Besucherkarte, Ziele und die neuesten Bestellungen">
      <p align="center"><sub>Dashboard mit Besucherkarte</sub></p>
    </td>
  </tr>
</table>

</details>

---

## Häufige Fragen

**Ist der Onlineshop eingebaut, oder brauche ich ein Plugin?**<br>
Er ist eingebaut. Varianten, Gutscheine, Geschenkkarten, Abonnements und eine Kassenansicht kommen mit derselben Installation wie die Seiten und der Blog.

**Kann ich es anstelle von Shopify oder WooCommerce auf Shared Hosting nutzen?**<br>
Ja. Ein gewöhnliches cPanel-Konto mit PHP 7.1 oder neuer und MySQL reicht aus. Es gibt keine monatliche Gebühr und keine Provision auf Ihre Verkäufe. Ihr Zahlungsanbieter berechnet weiterhin seine eigene Gebühr.

**Brauche ich SSH, Composer oder Node.js?**<br>
Nein. Laden Sie die Dateien per FTP hoch und öffnen Sie den Installer im Browser.

**Kann ich Claude oder ChatGPT mit meiner Website verbinden?**<br>
Ja. Der MCP-Server ist Teil des CMS. Sie melden sich aus der KI-App an Ihrer eigenen Website an, und die App arbeitet mit den Rechten Ihres Kontos, nie mit mehr.

**Kann es Rechnungen und Lagerbestand verwalten?**<br>
Ja. Kunden- und Lieferantenkonten, Rechnungen, Angebote, Bestellungen beim Lieferanten, Lager, Kasse und Bank sind im selben Control Panel. Eine bezahlte Webbestellung kann automatisch in Rechnung gestellt werden.

**Läuft es auf Windows Server mit IIS?**<br>
Ja, mit dem Modul URL Rewrite. Der Installer schreibt die `web.config` für Sie.

**Kann ich Buchungen annehmen und Formulare erstellen?**<br>
Ja. Terminbuchung, Kalender mit Reservierungen sowie Formulare mit Schritten, Bedingungen und einem Zahlungsschritt sind enthalten.

**Kann ich meine WordPress- oder WooCommerce-Website umziehen?**<br>
Beiträge, Seiten, Kommentare, Produkte und Kategorien kommen aus den Exportdateien, Bilder und Dateien werden von der alten Website geholt, solange sie noch online ist. Die alten Adressen von Beiträgen, Seiten und Produkten werden weitergeleitet. Exporte aus Shopify, Squarespace, Webflow und Wix werden ebenfalls gelesen.

**Kann ich eigenes PHP hinzufügen?**<br>
Ja. Ein Administrator schreibt es in eine dynamische Region, und ein Administrator oder ein Designer setzt diese auf eine beliebige Seite. Es wird mit den Daten der Website gespeichert, ein Update überschreibt es also nicht.

**Was ist kostenlos, was kostenpflichtig?**<br>
Jede in diesen Antworten genannte Funktion ist kostenlos. Pinegrap Premium ist eine separate, kostenpflichtige Lizenz, die Pinegrap AI, 3D-Zeichnungen und den Site keeper hinzufügt.

---

## Systemanforderungen

| | |
|---|---|
| **PHP** | 7.1 bis 8.6. Jede Änderung wird auf PHP 7.1 und 8.6 getestet. Für eine Live-Website eine PHP-Version verwenden, die noch Sicherheitsupdates erhält. |
| **Datenbank** | MySQL 5.7 oder neuer oder MariaDB 10.2 oder neuer (der Installer lehnt MySQL 5.6 und MariaDB 10.1 ab) |
| **Webserver** | Apache oder LiteSpeed mit `mod_rewrite`, Microsoft IIS mit URL Rewrite oder nginx |
| **PHP-Erweiterungen** | `mysqli`, `mbstring`, `openssl`, `curl` sowie `json`, `session` und `ctype`, die auf den meisten Servern schon aktiv sind (die Installation nennt eine fehlende); GD oder Imagick für Bilder; `zip` für Updates, Backups und Importe |
| **Schreibzugriff** | `pinegrap/data/` für Konfiguration, Backups und temporäre Dateien; der ganze Ordner `pinegrap/` für Updates aus dem Control Panel |

---

## Installation

### 1. Dateien holen

**Download Assistant (am schnellsten):** [`download_assistant.php`](download_assistant.php) in das Web-Root hochladen, `https://your-domain.com/download_assistant.php` öffnen und auf **Install** klicken. Er lädt das neueste stabile Paket herunter, entpackt es nach `pinegrap/` und öffnet den Installationsassistenten.

**Von GitHub:** die neueste Version unter [GitHub Releases](https://github.com/kodpen/PinegrapCMS/releases) herunterladen oder das Repository klonen und die Dateien in das Document Root (oder einen Unterordner) hochladen. Der Branch `main` enthält veröffentlichte Versionen; laufende Arbeit landet auf `development`.

```bash
git clone https://github.com/kodpen/PinegrapCMS.git
```

### 2. Installationsassistent ausführen

1. Eine leere MySQL-/MariaDB-Datenbank und einen Benutzer mit allen Rechten darauf anlegen.
2. `https://your-domain.com/pinegrap/install/` öffnen und den fünf Schritten folgen: **Sprache** (die Sprache des Control Panels sowie eine neue Website oder ein Backup vom Server oder aus einer ZIP-Datei), **Datenbank**, **Administrator** (das erste Konto), **Design** (die Startwebsite oder eine Designvorlage; bei einem Backup entfällt der Schritt) und **Zusammenfassung**, die die Installation startet.
3. Der Installer legt die Tabellen an, schreibt `pinegrap/data/config.php` mit einem erzeugten Verschlüsselungsschlüssel und schreibt die Webserver-Regeln: `.htaccess` für Apache, `web.config` für IIS oder `nginx.conf.sample` zum Kopieren in den nginx-Serverblock.

### 3. Den allgemeinen Job planen (empfohlen)

```cron
* * * * * php /path/to/pinegrap/job.php
```

Eine geplante Aufgabe genügt. Unter **Settings › General › Cron Jobs** die Option **Run Cron Jobs Automatically** einschalten und die Jobs wählen, die der allgemeine Job nacheinander ausführen soll: E-Mail-Kampagnen, Webhook-Zustellung, Suchindex, SEO-Prüfungen, Backups und weitere. Dieselbe Karte zeigt den genauen Befehl für jeden Job, falls getrennte Zeitpläne gewünscht sind (unter Windows mit der Aufgabenplanung).

---

## Mit Docker ausprobieren

Der Ordner [`docker/`](docker/) enthält einen Docker-Compose-Stack: nginx, PHP-FPM, den allgemeinen Job und MariaDB 10.11, jeweils in einem eigenen Container. Das ist der schnellste Weg, Pinegrap auf dem eigenen Rechner auszuprobieren, und kann eine Website auf einem selbst verwalteten Server betreiben; die Installation oben bleibt der Hauptweg.

```bash
git clone https://github.com/kodpen/PinegrapCMS.git
cd PinegrapCMS
docker compose -f docker/docker-compose.yml up -d
```

`http://localhost:8080/pinegrap/install/` öffnen und den Installationsassistenten ausführen. Im Datenbankschritt `db` als **Datenbankserver** eingeben; Datenbankname, Benutzername und Passwort sind jeweils `pinegrap` (oder die Werte aus `PG_DB_NAME`, `PG_DB_USER` und `PG_DB_PASSWORD`).

**Ohne Assistent:** den ersten Administrator vor dem ersten Start angeben, dann wird die Startwebsite automatisch installiert:

```bash
PG_INSTALL_ADMIN_EMAIL=you@example.com PG_INSTALL_ADMIN_PASSWORD='<Ihr Passwort>' \
  docker compose -f docker/docker-compose.yml up -d
docker compose -f docker/docker-compose.yml logs install
```

Das Passwort braucht mindestens 10 Zeichen, darunter einen Großbuchstaben, zwei Ziffern und ein Sonderzeichen; mit einem schwächeren wird nichts installiert, und das Protokoll sagt es.

Die Website ist dann unter `http://localhost:8080/` erreichbar, ihr Control Panel unter `http://localhost:8080/pinegrap/`.

* **Images:** ohne `--build` verwendet Compose die zu jeder Version veröffentlichten Images `ghcr.io/kodpen/pinegrap-app` und `ghcr.io/kodpen/pinegrap-web`. Fehlen sie auf dem Rechner, werden sie geladen; nur wenn das nicht geht, werden sie aus den Dateien der eigenen Kopie gebaut. `docker compose -f docker/docker-compose.yml pull` lädt sie vorab und ersetzt ältere. `PG_IMAGE_TAG` wählt das Tag: `latest` (Standard) folgt der neuesten Version, ein Versions-Tag wie `v2026.11.0` bleibt bei dieser Version. `up -d --build` baut beide Images stattdessen aus den Dateien der eigenen Kopie, für eine selbst geänderte Kopie. So gebaute Images werden genutzt, bis das nächste `pull` sie ersetzt.
* **Einstellungen** kommen aus der Shell oder aus einer Datei `docker/.env`: `PG_HTTP_PORT` (8080), `PG_DB_PASSWORD` (`pinegrap`; außer für einen Test vor dem ersten Start ein eigenes setzen), `PG_INSTALL_STARTER` (`english_default` oder `turkish_default`) und die weiteren oben in [`docker/docker-compose.yml`](docker/docker-compose.yml) aufgeführten.
* **Die Daten** bleiben in zwei Volumes, `pinegrap_data` (Konfiguration, Uploads, Backups) und `pinegrap_db`. `docker compose -f docker/docker-compose.yml down` hält die Website an und behält sie; `down -v` löscht die Website.
* **Updates:** die Software kommt aus dem Image. Die eigene Kopie aktualisieren (`git pull` oder die neuen Versionsdateien), damit die Compose-Datei die der neuen Version ist, dann `docker compose -f docker/docker-compose.yml pull` und `up -d` ausführen: Die Container werden mit den neuen Images neu erstellt. Ist `PG_IMAGE_TAG` auf ein Versions-Tag gesetzt, zuerst das neue Tag setzen; bei selbst gebauten Images stattdessen `up -d --build`. Die Datenbankschritte laufen über die Upgrade-Ansicht, die das Control Panel bei der nächsten Anmeldung öffnet, oder sofort mit `docker compose -f docker/docker-compose.yml exec -u www-data app php pinegrap/install/index.php automated_upgrade`. Ein im Control Panel installiertes Update hält nur, bis die Container neu erstellt werden.

---

## Aktualisieren

Updates werden im Control Panel installiert (**Software Update**), im Kanal Stable oder Beta. Datenbankänderungen kommen als versionierte Upgrade-Schritte, die von selbst laufen; manuelles SQL ist nicht nötig. Fehlen nach einem Update Dateien, stellt **Repair Software** die Versionsdateien wieder her und kann die Datenbankschritte erneut ausführen.

Was sich in jeder Version geändert hat: [pinegrap.com/changelog](https://pinegrap.com/changelog).

---

## Geschichte

Pinegrap begann als **LiveSite**, seit 2001 von Camelback Web Architects entwickelt. Seit 2017 wird es von **Erdal Güral (Kodpen)** unter dem Namen Pinegrap gepflegt und weiterentwickelt; das letzte LiveSite-Update (2019) ist vollständig integriert. LiveSite bleibt als Legacy-Version separat verfügbar.

---

## Mitwirken und Sicherheit

Fehlerberichte, Übersetzungen, Designvorlagen und kleine Korrekturen sind willkommen. Der Kern (Firewall, Anmeldung, Zahlungen, Buchhaltung und der visuelle Seiteneditor) wird von den Maintainern geändert, und alles, was größer als eine kleine Korrektur ist, beginnt als Issue, damit wir uns auf den Ansatz einigen, bevor Code geschrieben wird. [CONTRIBUTING.md](CONTRIBUTING.md) beschreibt, was wir annehmen, die Einrichtung, die Definition of Done und die Issue-Konventionen. Pull Requests gehen an den Branch `development`. Sicherheitsprobleme werden vertraulich gemeldet, wie in [SECURITY.md](SECURITY.md) beschrieben; bitte dafür keine öffentlichen Issues eröffnen.

---

## Lizenz

Veröffentlicht unter der [MIT-Lizenz](license.txt).

Copyright © 2001–2019 Camelback Consulting, Inc. · © 2017–2026 Kodpen
