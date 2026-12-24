# votemanager-application

Meta-Paket für das tualo-CMS: stellt die Pug-Templates und SCSS-Dateien für eine
**Kandidaten-Bewerbungsplattform** (Kandidatenportal) bereit. Kandidatinnen und
Kandidaten melden sich mit ihrer E-Mail-Adresse an, erhalten einen Bestätigungscode
(OTP) per Mail. Nach der ersten erfolgreichen Bestätigung wird ein Entwurf
angelegt, sofern noch keine Bewerbung existiert. Kandidaten können ihre Kandidatur als Entwurf speichern oder
einreichen.

Entwicklungs-/Entscheidungsdokumentation: siehe [dev-docs/](dev-docs/),
Screendesign: siehe [dev-preview/](dev-preview/).

---

# Admin-Anleitung

## 1. Installation

Paket per Composer in die Installation aufnehmen:

```bash
composer require tualo/votemanager-application
```

Danach das komplette Setup für einen Mandanten ausführen:

```bash
./tm votemanager-application --client=<MANDANT>
```

Das Setup führt u.a. die folgenden paket-eigenen Commands aus, die auch einzeln
aufgerufen werden können:

| Command | Zweck |
|---|---|
| `install-sql-votemanager-application --client=<MANDANT>` | legt die Tabellen an (`vm_application`, `vm_application_states`, Auswahllisten, `mail_otp_rate_limit`) |
| `install-pug-votemanager-application --client=<MANDANT> [--force]` | installiert die Pug-Templates und ergänzt fehlende Standardtexte in `pug_texts` |
| `install-scss-votemanager-application --client=<MANDANT> [--force]` | installiert die SCSS-Dateien in die Tabelle `scss` |

**Wichtig:** Ohne `--force` werden nur fehlende Einträge ergänzt — eigene Anpassungen
an Templates/SCSS in der Datenbank bleiben erhalten. Mit `--force` wird auf den
Paketstand zurückgesetzt.

Voraussetzungen (werden vom Setup geprüft bzw. mitinstalliert):

- `scss` (dart-sass) und `sencha` müssen auf dem Server installiert sein.
- Paket `tualo/mail` (stellt `cms.spoolerHtml` für den Mail-Versand bereit); der
  Mail-Spooler muss eingerichtet sein, damit Bestätigungscodes versendet werden.

## 2. CMS-Seite einrichten

Das Portal wird als normale CMS-Seite betrieben, deren `pug_file` auf das Template
`vm-application` zeigt. Beispiel (Mandanten-Datenbank, Pfad `/kandidaten`):

```sql
insert into tualocms_page (tualocms_page, path, pug_file, title)
values ('kandidaten', '/kandidaten', 'vm-application', 'Kandidatenportal');
```

Der Seite müssen die benötigten CMS-Middlewares zugeordnet sein (insbesondere
Session, Request und Mail aus `tualo/mail`), z.B.:

```sql
insert into tualocms_page_middleware (tualocms_page, tualocms_middleware, position)
values
('kandidaten', '\\Tualo\\Office\\CMS\\CMSMiddleware\\Session', 1),
('kandidaten', '\\Tualo\\Office\\CMS\\CMSMiddleware\\Request', 2),
('kandidaten', '\\Tualo\\Office\\Mail\\CMSMiddleware\\Mail', 3);
```

Wenn die Seite unter einem anderen Pfad als `./kandidaten` läuft, muss die Variable
`vmFormAction` im Template `vm-application-config` angepasst werden (siehe Punkt 3).

## 3. Branding anpassen

Das Template **`vm-application-config`** (Tabelle `ds_pug_templates`) steuert
das Branding. Die Standardwerte für sichtbare Texte kommen aus `pug-texts`;
URLs, Farben und andere technische Werte werden weiterhin im Template gepflegt.

| Variable | Bedeutung |
|---|---|
| `vmPortalTitle` | Seitentitel (Browser-Tab) |
| `vmEyebrow` | kleine Überzeile über der Hauptüberschrift |
| `vmWahlName` | Name der Wahl (Login-Text, Mail-Überschrift) |
| `vmThemeColor` | `theme-color` für mobile Browser |
| `vmLogoUrl`, `vmLogoAlt`, `vmLogoLink`, `vmLogoWidth`, `vmLogoHeight` | Logo im Kopf-/Fußbereich und in der Mail |
| `vmBadgeLine1`, `vmBadgeLine2` | Kampagnen-Schriftzug rechts im Kopfbereich (leer = ausgeblendet) |
| `vmFooterCompany`, `vmFooterLinks` | Fußzeile (Firma + Linkliste) |
| `vmFormAction` | Pfad der CMS-Seite (Formular-Ziel) |
| `redirectToProfile` | Leitet angemeldete Personen mit angenommener Kandidatur (Status 2) zum Kandidatenprofil weiter |
| `redirectToProfileUrl` | Ersatzpfad, wenn `vm/application/login/redirect/candidates` fehlt oder leer ist |
| `vmDraftLabel`, `vmSubmitLabel` | Beschriftung der beiden Formular-Buttons |
| `vmMailFrom`, `vmMailOtpSubject` | Absender und Betreff der Bestätigungscode-Mail |

**Farben** werden als SCSS-Variablen in der Datei `vm-application/_variables.scss`
(Tabelle `scss`) gepflegt: `$vm-primary` (Dunkelblau), `$vm-accent` (Orange),
`$vm-gradient-mid` (Mittelton des Kopf-Verlaufs) u.a.

### Portaltexte pflegen

Standardtexte für das öffentliche Portal, die Bestätigungscode-Mail und das
Impressum können unter `#pugtexts` bearbeitet werden. Die Schlüssel folgen
`vm/application/<step>/<textname>`, z. B. `vm/application/main-form/vorname`.
`vm/application/login/redirect/candidates` enthält als Ausnahme einen lokalen
Pfad (standardmäßig `/profil`).
Platzhalter wie `%wahl%`, `%name%` und `%zahl%` werden bei der Ausgabe ersetzt.
Auswahllisten und Formulareingaben kommen weiterhin aus den Fachtabellen.

Wenn die Tabelle `pug_texts` bereits vorhanden ist, kann die
[SQL-Datei](src/sql/install/pug_texts.sql) auch separat importiert werden:

```bash
mariadb --host=127.0.0.1 --default-character-set=utf8mb4 --database=MANDANT < src/sql/install/pug_texts.sql
```

Ein erneuter Import überschreibt keine bearbeiteten Texte, auch nicht bei
`--force`. In bestehenden Installationen müssen zusätzlich die Pug-Templates
aktualisiert werden. Texte aus individuell angepassten Templates vorher sichern
und bei Bedarf in die passenden Textschlüssel übernehmen.

Den ausklappbaren Hinweis beim Feld „Beschäftigte am Standort Berlin“ unter
`vm/application/main-form/legal/beschaeftigte` als Markdown pflegen. Das
Fragezeichen zeigt den Hinweis unter dem Feld an oder blendet ihn wieder aus.

## 4. Auswahllisten pflegen

Die Auswahlfelder des Formulars lesen ihre Optionen aus folgenden Tabellen; das Paket
liefert keine Inhalte mit — diese müssen je Projekt gepflegt werden:

| Tabelle | Formularfeld |
|---|---|
| `vm_application_wahlgruppen` | Wahlgruppe |
| `vm_application_unterwahlgruppen` | Unterwahlgruppe (Spalte `wahlgruppe` = Fremdschlüssel) |
| `vm_application_funktionen` | Vertretungsberechtigung/Funktion im Unternehmen |
| `vm_application_beschaeftigte` | Beschäftigte am Standort |
| `vm_application_bezirke` | Bezirk |

Alle Tabellen haben die Spalten `id`, `name`, `sortierung`. Beispiel:

```sql
insert into vm_application_wahlgruppen (id, name, sortierung) values
('1', 'Industrie', 1),
('2', 'Handel', 2);

insert into vm_application_unterwahlgruppen (id, wahlgruppe, name, sortierung) values
('1a', '1', 'Verarbeitendes Gewerbe', 1);
```

## 5. Bewerbungen einsehen und bearbeiten

Die eingegangenen Bewerbungen stehen in der Tabelle `vm_application`:

- `email` – Login/Schlüssel der Kandidatin bzw. des Kandidaten
- `state` – Status, siehe `vm_application_states`:
  `-1` Entwurf, `0` Anfrage, `1` Eingereicht, `2` Angenommen, `3` Abgelehnt
- `form` – alle Formularfelder als JSON
- `created_at` / `updated_at`

Annahme/Ablehnung erfolgt durch Setzen von `state` auf `2` bzw. `3` durch die
Sachbearbeitung.

### Eingeschränkte Sachbearbeitung im Backoffice

Die gemeinsame Editorlogik für Bewerbungen und Kandidaturen liegt in
[`ApplicationEditor`](src/ApplicationEditor.php). Die
[`Bewerbungsroute`](src/Routes/Applications.php) registriert die Endpunkte,
prüft die HTTP-Zugriffsrechte und übergibt die Anfragen an den Editor.

1. Nach der Aktualisierung `./tm install-sql-votemanager-application --client=<MANDANT>`
   und für das klassische ExtJS-Backoffice `./tm compile --client=<MANDANT>` ausführen.
2. In `vm_application_states` für die gewünschten Zustände „Im Backoffice-Formular
   freigeben“ aktivieren (`use_in_form = 1`). Standardmäßig ist kein Zustand
   freigegeben. Die Freigabe gilt für alle Bewerbungen dieses Zustands im Mandanten.
3. In `vm_application_fields` die gewünschten JSON-Schlüssel exakt als `field_name`
   eintragen (z. B. `vorname`). Typ, Label, Sektion, Reihenfolge, Pflichtfeld sowie
   Sicht- und Bearbeitbarkeit können je Feld festgelegt werden. Felder mit
   derselben Sektion erscheinen in einem gemeinsamen Feldsatz; Felder ohne
   Sektion bleiben ungruppiert. Die Installation legt die Feldtypen, aber
   keine Felddefinitionen an.
4. Der Sachbearbeitungsrolle `votemanager-application.read` zum Anzeigen und bei
   Bedarf zusätzlich `votemanager-application.write` zum Speichern zuweisen.
   Die Backoffice-Ansicht **Bewerbungen** ist unter `#votemanager-application`
   erreichbar. Für diese Ansicht sind keine allgemeinen DS-Rechte auf
   `vm_application` notwendig; solche Rechte sollten der eingeschränkten Rolle
   nicht separat erteilt werden.

Die Ansicht zeigt nur freigegebene Bewerbungen und sichtbare Felder. Schreibgeschützte
Felder, nicht konfigurierte JSON-Schlüssel, Login-Adresse und Status werden beim
normalen Speichern nicht verändert. Wenn sich der sichtbare Datenstand oder die Feldkonfiguration seit dem
Öffnen geändert hat, muss die Bewerbung vor dem Speichern neu geöffnet werden.
Bei DS-Comboboxen (z. B. `combobox_stimmzettel_id`) akzeptiert der Editor nur
IDs, die über den konfigurierten DS-Store lesbar sind. Optionale Felder dürfen
wie bisher leer bleiben.

#### Formularfelder als Listenspalten

In der **Bewerbung-Feldliste** (`vm_application_fields`) pro Feld **In der
Liste anzeigen** (`field_list_visible`) einschalten. **Im Grid filtern**
(`field_list_filter`) ergänzt im Spaltenmenü einen optionalen Textfilter. Beide
Optionen sind standardmäßig aus und greifen nur bei **Im Backoffice sichtbar**.
Die Zusatzspalten folgen `sort_order`. Nach einer Konfigurationsänderung die
Liste neu öffnen.

Beispiel für bereits konfigurierte Felder:

```sql
update vm_application_fields
set field_list_visible = 1, field_list_filter = 1
where field_backend_visible = 1 and field_name in ('vorname', 'name', 'firma');
```

Die Textfilter suchen ohne Beachtung der Groß-/Kleinschreibung in den
gespeicherten JSON-Werten über alle freigegebenen Seiten hinweg. Mehrere
Spaltenfilter und die E-Mail-Suche werden mit UND kombiniert. Für DS-Comboboxen
bietet das Spaltenmenü eine durchsuchbare Mehrfachauswahl mit den Namen der
Optionen. In der Tabellenspalte zeigt der generische DS-Renderer die Bezeichnung,
sofern er vorhanden ist; sonst erscheint die gespeicherte ID. Liste und
Excel-Export filtern nach den exakt gewählten IDs. Excel schreibt die
Bezeichnungen der Optionen, sofern sie lesbar sind; sonst bleibt die ID
erhalten. Damit Bezeichnungen und Optionen geladen werden können, benötigt die
Rolle Leserechte auf dem jeweiligen DS-Auswahldatensatz.

**Excel exportieren** lädt alle Treffer der aktuellen E-Mail-Suche und
Spaltenfilter als `.xlsx`, auch über die sichtbare Seite hinaus. Die Datei enthält
die Stammdaten aus `vm_application` ohne die JSON-Spalte `form`, gefolgt von allen
im Backoffice sichtbaren Formularfeldern mit ihrem Label als Überschrift. Ein Feld
muss dafür nicht als Listenspalte aktiviert sein.

Das Uhrsymbol in der Spalte **Verlauf** öffnet die gespeicherten Änderungen
chronologisch, beginnend mit dem ersten gespeicherten Stand. Der Dialog zeigt
Zeitpunkt, Bearbeiter sowie alte und neue Werte der Tabellenspalten (ohne `form`)
und der im Backoffice sichtbaren Formularfelder. Er ist nur für aktuell
freigegebene Datensätze verfügbar und benötigt die MariaDB-Systemversionierung
von `vm_application`.

**PDF aktuell** und **PDF Einreichung** laden ein A4-Dokument pro Datensatz
herunter. Der Einreichungsstand ist der letzte Wechsel auf **Eingereicht** (`1`)
in der Systemhistorie; spätere Bearbeitungen in diesem Status ändern ihn nicht.
Ohne gespeicherten Einreichungsstand ist nur das aktuelle PDF verfügbar.
Die Dokumente verwenden die derzeit im Backoffice sichtbaren Felddefinitionen
mit ihren Labels, Sektionen und ihrer Reihenfolge. Auswahlfelder zeigen die
gespeicherten IDs. Installieren Sie die Vorlage `vm-application-record-pdf` mit
`./tm install-pug-votemanager-application --client=<MANDANT>` in `ds_pug_templates`.
Die PDFs werden mit dem lokalen Chromium aus `tualo/remotebrowser` gerendert.
Dazu muss die lokale Browsershot-/Chromium-Umgebung eingerichtet sein; ein
konfigurierter externer PDF-Dienst wird für diese Dokumente nicht aufgerufen.
Lange Formularinhalte laufen über mehrere Seiten mit wiederholtem Kopfbereich.

Mit Leserecht auf `mail_inbox` erscheint in der Übersicht bei passenden
Absenderadressen die Schaltfläche **Nachrichten**. Sie öffnet die DS-Liste
des Posteingangs mit einem exakten Filter auf die E-Mail-Adresse. Voraussetzung
sind das installierte Mail-Inbox-Dataset und ein neu kompiliertes Backoffice.

Mit Lese- und Schreibrecht können freigegebene Bewerbungen im Status
**Eingereicht** (`1`) angenommen (`2`) oder abgelehnt (`3`) werden.
Erst nach der Bestätigung setzt `POST /votemanager-application/decision` den
Status und verschickt die E-Mail an die Login-Adresse. Ungespeicherte Änderungen
im Editor werden dabei nicht übernommen. Meldet der Mailversand einen Fehler,
wird der Statuswechsel zurückgerollt.

Für bestehende Mandanten `./tm install-pug-votemanager-application --client=<MANDANT>`
ausführen. Die Dialog- und Mailtexte liegen unter `vm/application/backoffice/decision/`
in `#pugtexts`, die Mailvorlage heißt `vm-application-decision-mail`. Der Versand
nutzt die bestehende Mailkonfiguration; als Absender dient `mail.force_mail_from`
oder der SMTP-Benutzer der Konfiguration `default`, sofern er eine E-Mail-Adresse ist.

### Öffentliches Kandidatenportal

**Bearbeitungssperre:** Solange eine Kandidatur auf Status `1` (Eingereicht) steht,
sieht die Kandidatin bzw. der Kandidat statt des Formulars nur die Mitteilung, dass
das Bearbeiten erst wieder nach der Annahme durch die Kammer möglich ist; Speichern
ist in diesem Zustand auch serverseitig blockiert. Nach der Annahme (Status `2`)
ist das Formular wieder bearbeitbar.

## 6. Mail-Versand und Rate-Limiting

Der Bestätigungscode wird über den Mail-Spooler versendet (`cms.spoolerHtml`,
Paket `tualo/mail`). Der Versand ist in `vm-application-logic.pug` bewusst an genau
einer Stelle implementiert; ein späterer Wechsel auf ein anderes Mailsystem
(z.B. `tualo/msgraph-mail`) erfordert nur den Austausch dieses einen Aufrufs
(siehe dev-docs/entscheidungen.md, Punkt 8).

Schutzmechanismen je E-Mail-Adresse (Tabelle `mail_otp_rate_limit`):

- Nach mehr als 3 falschen Code-Eingaben wird der Login gesperrt.
- Eine neue Code-Mail wird frühestens alle 5 Minuten versendet.

Entsperren einer Adresse:

```sql
update mail_otp_rate_limit
set error_count = 0, last_mail_send = '2000-01-01 00:00:00'
where login = 'name@beispiel.de';
```

## 7. Templates aktualisieren

Nach einem Paket-Update neue Template-/SCSS-Stände übernehmen:

```bash
./tm install-pug-votemanager-application --client=<MANDANT> --force
./tm install-scss-votemanager-application --client=<MANDANT> --force
```

**Achtung:** `--force` überschreibt auch angepasste Templates (inkl.
`vm-application-config`) — Anpassungen vorher sichern.

## 8. Impressum

Beide Portale teilen sich die CMS-Seite `/impressum` (Template
`vm-application-impressum`, angelegt durch
`install-sql-votemanager-application-initial`). Die verbindlichen Angaben
(§ 5 DDG, Vertretungsberechtigte, USt-ID, Haftungshinweis, Bildnachweise)
pflegt der Administrator unter `vm/application/impressum/` in `pug-texts`.
Die [Platzhalter] des Entwurfs dort 1:1 durch die
gelieferten Texte ersetzen. Der Footer-Link „Impressum" (Variable
`vmFooterLinks` in `vm-application-config`) zeigt standardmäßig auf
`./impressum`.
