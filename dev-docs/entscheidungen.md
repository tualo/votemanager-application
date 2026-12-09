# Entscheidungen

Entscheidungslog für das Paket `tualo/votemanager-application`.
Alle Punkte wurden am 2026-11-27 mit dem Auftraggeber abgestimmt (siehe goals.md: „frage bei entscheidungen nach, erfinde kein verhalten").

## 1. Installationsmechanismus für Pug-Templates

**Entscheidung:** Der Command `install-pug-votemanager-application` liest die `.pug`-Dateien
zur Laufzeit direkt aus `src/Templates` und schreibt sie in die Tabelle `ds_pug_templates`
der Mandanten-Datenbank. Es gibt **keinen Build-Schritt** (anders als in
`votemanager-reports`, das generierte base64-`.pug.sql`-Dateien verwendet).

- `name`, `id` und `note` entsprechen dem Dateinamen ohne Erweiterung.
- Standard: `insert ignore` (vorhandene, ggf. vom Admin angepasste Templates bleiben erhalten).
- `--force`: `insert ... on duplicate key update` (überschreibt vorhandene Templates in-place).
  Bewusst **kein** `replace`: das wäre DELETE+INSERT und scheitert am Fremdschlüssel
  `tualocms_page.pug_file -> ds_pug_templates.id`, sobald eine CMS-Seite das Template referenziert.

## 2. Installationsmechanismus für SCSS

**Entscheidung:** Der Command `install-scss-votemanager-application` nutzt den
Import-Mechanismus des Pakets `tualo/sass` (`Tualo\Office\Sass\Import::import`) und
schreibt die Dateien aus `src/scss` in die Tabelle `scss`. Gleiches
Überschreib-Verhalten wie bei den Pug-Templates (`insert ignore`, `--force` = `replace`).

Der Einstiegspunkt heißt `vm.application.scss`; das Stylesheet wird im Browser über
`/scss/vm.application.min.css` angefordert und vom sass-Paket on-the-fly kompiliert.

## 3. Überschreib-Verhalten bei erneutem Setup

**Entscheidung:** Standardmäßig werden nur fehlende Einträge ergänzt (`insert ignore`).
Vom Admin angepasste Templates/SCSS in der Datenbank werden also nicht zerstört.
Zum bewussten Aktualisieren auf den Paketstand gibt es die Option `--force`.

## 4. Screendesign

**Entscheidung:** Das vollständige Screendesign aus `dev-preview/` (Login + Kandidaturformular
mit allen Feldern) wird umgesetzt:

- Felder: Wahlgruppe, Unterwahlgruppe, Titel, Vorname, Name, Geburtsdatum,
  Vertretungsberechtigung/Funktion, Unternehmensname, Straße, PLZ, Ort, Mitgliedernummer,
  Wählbarkeits-Erklärung, Unternehmenstätigkeit, Beschäftigte, Fototermin, Bezirk,
  Website, LinkedIn, Instagram, TikTok, Facebook, Wahlslogan (max. 50), Statement (max. 500),
  Telefon, Datenschutz-Kenntnisnahme, Einwilligung zur Veröffentlichung.
- Buttons: „Speichern" (Entwurf) und „Übermitteln an IHK" (Einreichen), „Abmelden" als Link.
- Die projektspezifischen Fließtexte (Fristen, IHK-Berlin-Bezüge) stehen in den Templates
  und werden vom Admin direkt im Template angepasst.

## 5. Branding

**Entscheidung:** Branding wird über ein eigenes Konfigurations-Template
`vm-application-config.pug` gepflegt (Logo, Titel, Kampagnen-Schriftzug, Footer,
Formular-Ziel, Button-Beschriftungen, Mail-Absender/-Betreff). Der Admin passt dieses
Template in der Datenbank (`ds_pug_templates`) an. Farben liegen separat als
scss-Variablen in `vm-application/_variables.scss` (Tabelle `scss`).

Als Default-Werte wurden die bereits im Bestand vorhandenen WVD-Werte übernommen;
die PNGs in `dev-preview/` zeigen die IHK-Berlin-Ausprägung desselben Layouts.

## 6. Auswahllisten

**Entscheidung:** Die Optionen der Auswahlfelder kommen aus eigenen DB-Tabellen, die der
Admin pflegt (das Paket liefert **keine** Inhalte mit, da diese projektspezifisch sind):

- `vm_application_wahlgruppen`
- `vm_application_unterwahlgruppen` (mit Fremdschlüssel auf Wahlgruppe; das Attribut
  `data-wahlgruppe` wird am `<option>`-Element ausgegeben, eine clientseitige Filterung
  ist bewusst nicht implementiert)
- `vm_application_funktionen`
- `vm_application_beschaeftigte`
- `vm_application_bezirke`

Sortierung über die Spalte `sortierung` (dann Name).

## 7. Entwurfs-/Einreichstatus

**Entscheidung:** Die Tabelle `vm_application_states` wird um den Status `-1 = Entwurf`
ergänzt. Bedeutung (Stand 2026-11-28):

| id | Bedeutung |
|----|-----------|
| -1 | Entwurf (vom Kandidaten gespeichert, nicht eingereicht) |
| 0  | Anfrage |
| 1  | Eingereicht (vom Kandidaten übermittelt, **Bearbeitung gesperrt**) |
| 2  | Angenommen (durch die Kammer; Bearbeitung wieder möglich) |
| 3  | Abgelehnt (durch die Kammer) |

**Bearbeitungssperre (2026-11-28):** Steht der Datensatz auf Status `1` (Eingereicht),
wird statt des Formulars nur eine Mitteilung angezeigt („Das Bearbeiten ist erst wieder
nach der Annahme durch die Kammer möglich.") und Speicherversuche werden auch
serverseitig ignoriert (`vm-application-logic.pug`, Variable `formLocked`;
Sperr-Ansicht: `vm-application-locked-form.pug`). Nach dem Einreichen greift die
Sperre sofort in derselben Antwort.

Die Formulardaten werden als JSON im Feld `vm_application.form` gespeichert
(Schlüssel siehe `vm-application-logic.pug`).

## 8. Mail-Versand

**Entscheidung (vertagt):** Es bleibt vorerst bei `cms.spoolerHtml` (Paket `tualo/mail`).
Der Aufruf erfolgt bewusst an **genau einer Stelle** in `vm-application-logic.pug`, damit
später nur diese eine Zeile gegen ein anderes System (z.B. `cms.graphmail` aus
`tualo/msgraph-mail`) getauscht werden muss. Für die spätere einheitliche Funktion wurde
der Name `mailSend` festgelegt; die Umsetzung der Umschaltung wurde auf später verschoben.

Absender und Betreff der Bestätigungscode-Mail sind nicht mehr hart codiert, sondern
kommen aus `vm-application-config.pug` (`vmMailFrom`, `vmMailOtpSubject`).

## 9. Reparaturen am Bestand (keine Abstimmung nötig, da defekt)

- `src/functions.php` verlangte die nicht existente Datei
  `Commands/InstallMainSQLCommandline.php` → auf die tatsächlichen Dateien korrigiert.
- `InstallMain` und `InstallMenu` hatten denselben `shortName` (Kommando-Kollision) und
  referenzierten die nicht existente Datei `sql/menu/base.sql`. `InstallMain` installiert
  jetzt `sql/install/ddl.sql`; `InstallMenu` wurde ersatzlos entfernt (dieses Paket liefert
  keine Backoffice-Menüeinträge).
- `InstallPagePug` referenzierte die nicht existente Datei `sql/page/pug.sql` → durch den
  Laufzeit-Import `InstallPug` ersetzt (siehe Punkt 1).
- In `vm-application-logic.pug` war die Rate-Limit-Prüfung
  `date_sub(current_timestamp(), interval 5 minute)` SQL-Syntax und führte zu einem
  Parse-Fehler des gesamten Templates → ersetzt durch
  `strtotime(record.last_mail_send) > strtotime('-5 minutes')`.
- Die Inserts in `ddl.sql` waren nicht idempotent (`insert into`) → `insert ignore`.
- Der Abmelden-Button sendete `aktion=Abmelden`, die Logik prüfte aber auf
  `aktion=logout` → vereinheitlicht auf `logout` (jetzt als Link).

## 10. js-phpize-Fallstrick (wichtig für Template-Änderungen)

Die Pug-Templates werden mit pug-php/js-phpize gerendert. Zusammengesetzte Bedingungen
werden dort **falsch ausgewertet**, wenn Vergleiche nicht einzeln geklammert sind:

```pug
//- FALSCH – wertet bei 'Einreichen' nicht wie erwartet aus:
if (cms.request('aktion')=='Entwurf' || cms.request('aktion')=='Einreichen')

//- RICHTIG:
if ((cms.request('aktion')=='Entwurf') || (cms.request('aktion')=='Einreichen'))
```

Gleiches gilt für `&&`-Kombinationen mit Vergleichen (`(!empty(x)) && (x.y > 3)`).
Alle Bedingungen in den Templates dieses Pakets sind entsprechend geklammert —
bei Änderungen bitte beibehalten.

## 11. Validierung

Die Templates wurden mit pug-php (gleiche Engine wie `tualo/pug`) gegen Stub-Funktionen
gerendert (Login, OTP, Formular, Entwurf speichern, Einreichen, Mail-Anforderung, Logout,
OTP-Mail) und das Ergebnis im Browser gegen die PNGs in `dev-preview/` geprüft.
Das SCSS kompiliert fehlerfrei mit dart-sass.

## 12. OTP-Eingabe als Sechs-Boxen-Feld (2026-11-28)

**Entscheidung:** Die Bestätigungscode-Eingabe wurde vom einzelnen Textfeld auf sechs
einzelne Ziffernboxen umgestellt, nach dem Muster „Six Box OTP Input With Auto Advance
and Paste" von https://we.inc/components/collections/otp-input:

- Auto-Weiterschaltung beim Tippen, Backspace in leerer Box löscht die vorherige,
  Pfeiltasten navigieren, Einfügen eines kompletten Codes verteilt die Ziffern.
- Der Button ist deaktiviert, bis alle sechs Ziffern eingegeben sind, und zeigt
  „Noch X Ziffern" an; eine `aria-live`-Region meldet die Vollständigkeit.
- Erste Box mit `autocomplete="one-time-code"` (SMS/Mail-Vorschlag auf Mobilgeräten).
- Der zusammengesetzte Code wird in einem versteckten Feld `pin` übertragen —
  die Server-Logik in `vm-application-logic.pug` blieb unverändert.
- Das Verhalten wurde mit Playwright getestet (Tippen, Backspace, Paste, Button-Status).

Styles: `.otp-*`-Klassen in `vm-application/_form.scss`. Das Skript liegt CSP-konform als
**externe Datei** in `src/js/lib/otp-input.js` (keine Inline-Skripte) und wird über die Route
`/tualocms/page/vm-application/otp-input.js` (`Routes/Js.php`) mit Content-Type
`application/javascript` ausgeliefert; Einbindung im Template mit `defer`.

## 13. Redis-Sessions: Statuswechsel sofort persistieren (2026-11-30)

Mit Redis als PHP-Session-Handler (phpredis) gibt es per Default **kein
Session-Locking**. Parallele Requests (z.B. Asset-Nachladungen direkt nach einem
Formular-POST) lesen den alten Session-Stand und überschreiben beim Beenden den
gerade erfolgten Statuswechsel (Lost Update) — sichtbar als „nach PIN-Verify steht
in Redis weiter wait_for_pin_input".

Maßnahmen:

1. **Write-Through im Setter** (finale Lösung, ersetzt den zunächst in den
   Logik-Templates platzierten `session_write_close()`-Aufruf): die Methoden
   `set()`, `delete()` und `clear()` in
   `tualo/cms` → `CMSMiddleware/Session.php` schließen die Session nach jeder
   Änderung sofort (`@session_write_close()`), der nächste Aufruf öffnet sie
   per `@session_start()` automatisch wieder. Damit ist jeder Statuswechsel
   plattformweit sofort in Redis persistiert.
   Hinweis: direkte `$_SESSION[...]`-Schreibzugriffe nach einem `set()` gehen
   verloren, solange nicht erneut `session_start()` aufgerufen wird.
2. Empfohlene Server-Konfiguration (php.ini), um Lost Updates grundsätzlich zu
   verhindern:

   ```ini
   redis.session.locking_enabled = 1
   redis.session.lock_retries = -1
   redis.session.lock_wait_time = 10000
   ```

## 14. Impressum-Seite (2026-12-01)

Der Entwurf aus `dev-preview/impress.png` wurde als gemeinsame CMS-Seite
`/impressum` für beide Portale (Bewerbung und Kandidatenprofil) umgesetzt:

- `vm-application-impressum.pug`: Seiten-Template (Wrapper + Überschrift + Abmelden-Link,
  der auf die Portal-Seite mit `?action=logout` verweist).
- `vm-application-impressum-content.pug`: der eigentliche Inhalt mit den
  [Platzhaltern] des Entwurfs — hier ersetzt der Administrator die verbindlichen
  Angaben der IHK (§ 5 DDG, Vertretungsberechtigte, USt-ID, Haftungshinweis,
  Bildnachweise), ohne das Seitengerüst anzufassen.
- Styles: `.imprint`-Regeln in `vm-application/_form.scss` (von beiden
  Stylesheets geladen).
- Registrierung der Seite in `install/page.sql` (Command
  `install-sql-votemanager-application-initial`).
- Der Standard-Footer-Link „Impressum" in `vm-application-config.pug` zeigt jetzt
  auf `./impressum` und gilt damit für beide Portale.

## 15. Eingeschränkte Bewerbungspflege im Backoffice

- Die Lazy-Route bearbeitet Bewerberdaten, nicht die Felddefinitionen. Sichtbarkeit,
  Bearbeitbarkeit, Pflichtfelder und Typen werden aus den Felddefinitionen ermittelt.
- `vm_application_states.use_in_form = 1` gibt den Zustand für die Liste,
  das Öffnen und das Speichern frei. Die Prüfung gilt serverseitig im aktuellen
  Mandanten; es gibt keine automatische Freigabe und keinen Statuswechsel.
- Lesen und Schreiben sind getrennte Scopes. Das Speichern erfordert beide.
  Änderungen werden in das bestehende JSON eingemischt. Ein geänderter
  sichtbarer Datenstand erfordert erneutes Öffnen; beim Schreiben prüft das
  SQL-Update den Zustand und den gelesenen JSON-Stand nochmals.
- Die bestehende CMS-Sperre für eingereichte Bewerbungen bleibt unverändert.
