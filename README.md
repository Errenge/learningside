# LearningSide

Lernplattform für Auszubildende – zunächst **Fachinformatiker für Anwendungsentwicklung**, später weitere Berufe.

Zwei inhaltliche Säulen:

- 🏫 **Schule** – Berufsschulthemen (Lernfelder nach Rahmenlehrplan)
- 🏢 **Betrieb** – Themen, die im Ausbildungsbetrieb vermittelt werden sollten

Dazu: Übungen, Tests, Fortschrittsverfolgung und Prüfungsvorbereitung (AP1/AP2).
Lerninhalte entstehen als KI-Entwürfe mit menschlichem Review **und** durch die Community
(Nutzer/Lehrer erstellen eigene Aufgaben). Ein Bewertungs- und Moderationssystem sichert die Qualität.

## Status

**Rebuild - Blöcke 1-23 abgeschlossen; Block 23 (Karteikarten-Aufgaben) freigegeben und gemergt (2027-01-01, PR #11).** Der Anwendungscode wurde
blockweise neu aufgebaut (alter Stand: Branch `archive/phase-1`): Auth
(Registrierung, E-Mail-Verifizierung inkl. erneut senden, Login/Logout,
Passwort-Reset, Rollen), i18n (Standard Englisch, Deutsch umschaltbar),
Inhaltsmodell mit Markdown-Lernseiten unter `/learn`, YAML-Import +
Review-Veröffentlichung, Daily Fact (`/facts`), Admin-/Workflow-UI (`/admin`),
Dark Mode, Demo-Konten + Quick-Login (nur dev/test). Block 11 ergänzt das
Übungsmodell (`Exercise`/`ExerciseOption`/`Attempt`) mit MC-Scoring-Service;
Block 12 den YAML-Import für Übungsaufgaben, Versionierung/Historie
(`ExerciseRevision`) und die Review-Veröffentlichung per CLI; Block 13 die
Quiz-UI: Übungsliste auf der Lernseite, Antwortformular (Single/Multiple
Choice), serverseitige Auswertung, gespeicherte Versuche und Ergebnis mit
Erklärung; Block 14 die Fortschrittsseite (`/progress`), Statusanzeige und
Übungspool (bestandene Übungen sind auf Lernseite und Fortschrittsseite
standardmäßig ausgeblendet, per Link wieder anzeigbar); Block 15 der
Admin-Aufgaben-Editor unter `/admin/exercises` (Übungen mit Antwortoptionen
anlegen/bearbeiten, Workflow einreichen/veröffentlichen/ablehnen, ausstehende
Revisionsänderungen freigeben/ablehnen, aus Historie wiederherstellen oder als
neue Übung anlegen). Block 16 ergänzt die Rechtsseiten (`/imprint`, `/privacy`,
`/terms`; Betreiber-/Hoster-/Mailangaben als Platzhalter über
`LEGAL_OPERATOR_NAME`, `LEGAL_OPERATOR_ADDRESS`, `LEGAL_CONTACT_EMAIL`,
`LEGAL_OPERATOR_PHONE`, `LEGAL_OPERATOR_DETAILS`, `LEGAL_HOSTING_PROVIDER`,
`LEGAL_MAIL_PROVIDER`), Pflicht-Checkbox für Nutzungsbedingungen/Datenschutz
bei der Registrierung, Security-Header mit CSP-Nonce pro Request (HSTS in
Prod, kein Drittanbieter-Importmap-Polyfill), eigene 404/429/500-Seiten ohne
technische Details, Prod-Smoke-Test und ein Backup-/Restore-Konzept inkl.
Skripten (`docs/09-backup.md`). Block 17 startet Phase 2: Lerngruppen
(`LearningGroup`), Rolle `ROLE_GROUP_MANAGER`, Login per E-Mail oder
Benutzername sowie verwaltete (pseudonyme) Azubi-Konten mit generiertem
Benutzernamen, Einmal-Passwort (nur einmal sichtbar), erzwungenem
Passwortwechsel beim ersten Login, Passwort-Reset und Deaktivieren durch den
Manager; Einladungen per E-Mail, Fortschrittsübersicht und Uploads folgen.
Konten lassen sich bearbeiten (Anzeigename, Gruppenwechsel bzw. Zuordnung/Entfernen
der Gruppe); die Zugangsdaten können einmalig an eine eingegebene E-Mail-Adresse
versendet werden (Adresse wird nicht gespeichert). Beim erzwungenen
Passwortwechsel ist keine Eingabe des alten Passworts nötig. Block 18 ergänzt
Einladungen per Arbeits-E-Mail (Modus B): Manager senden einen 7 Tage
gültigen, einmaligen Einladungslink (Token nur gehasht gespeichert,
Rate-Limit); eingeladene Personen setzen auf `/invite/{token}` ihr Passwort
(mit Pflicht-Checkbox Nutzungsbedingungen/Datenschutz) und erhalten einen
verifizierten Account, optional mit Gruppe; offene Einladungen sind unter
`/groups` sichtbar und widerrufbar. Block 19 ergänzt die
Gruppen-Fortschrittsübersicht (Versuche, bearbeitet, bestanden, offen, letzte
Aktivität je Mitglied; nur Lernfortschrittsdaten). Block 20 ergänzt den
privaten Upload-Eingang (`/uploads`, `/uploads/new`): JPG/PNG/WebP/PDF bis
10 MB mit Pflicht-Rechtebestätigung, MIME-/Endungsprüfung, Metadaten-Entfernung
(EXIF/GPS/XMP), Speicherung außerhalb des Webroots unter UUID-Namen,
Rate-Limit/Kontingent und Download nur für Uploader bzw. berechtigte Rollen.
Block 21 ergänzt die Admin-Upload-Übersicht `/admin/uploads` mit
Statusfilter, Detailseite/Review (`new → in_review → rejected/archived`),
manueller Kategorisierung nach Beruf/Thema, Zuweisung an aktive Mitarbeitende
und „Aufgabe aus Upload erstellen“ mit vorbefülltem Thema und verlinkter
Herkunft (`Exercise.createdFromUpload`); beim Veröffentlichen wird der Upload
auf `converted` gesetzt. Zusätzlich gibt es eine Vorschau für berechtigte
Personen (`/uploads/{id}/preview`), damit Dateien nicht erst heruntergeladen
werden müssen (Bilder per Button im Modal oder gestalteter Ansicht im neuen
Tab, PDFs in neuem Tab). Block 22 ergänzt Freitext-Aufgaben mit Musterlösung
und Selbstbewertung (Editor, YAML-Import, Quiz-UI, Fortschritt, Historie).
Block 23 ergänzt Karteikarten-Aufgaben (Vorderseite/Rückseite,
Selbstbewertung gewusst/nicht gewusst, Editor, Import, Fortschritt).
`composer check` grün (436 Tests / 6027 Assertions).
Technische Basis: Docker (Symfony 7.4 LTS, PHP 8.4, MariaDB 11.8, nginx, Mailpit).
Betriebsmodell: **local-first, live-ready** – alles läuft vorerst lokal, ist aber
jederzeit ohne Code-Umbau live schaltbar (z. B. für eine Demo im Bewerbungsgespräch).
Die verbindliche Planung liegt in [`docs/`](docs/), Arbeitsregeln in [`AGENTS.md`](AGENTS.md),
der Rebuild-Stand in [`docs/08-rebuild-plan.md`](docs/08-rebuild-plan.md).
**Nächste Schritte:** Nächster Block offen (zur Wahl z. B. Spaced Repetition für Karteikarten, Aufgaben-Editor für Ersteller/Lehrer, Dashboard-Zähler); danach Deploy-Entscheidung (EU-Hoster/AVV) und rechtliche Angaben vor öffentlichem Livegang.

## Stack

| Bereich | Technologie |
|---|---|
| Backend | PHP 8.3+ (Container: 8.4), Symfony 7.4 LTS |
| Templates | Twig |
| Frontend-Interaktivität | Symfony UX (Turbo/Stimulus), Tailwind CSS v4 |
| App | PWA (installierbar, Offline-Ausbau in Phase 3) – kein Stack-Wechsel |
| Datenbank | MariaDB 11.8 |
| Lokale Umgebung | Docker Compose (php, nginx, db, mailpit) – nichts davon auf dem Host |
| Qualität | PHPUnit, PHPStan (max), PHP-CS-Fixer |
| CI/CD | GitHub Actions, später Deployer |
| Hosting | EU-Server (Entscheidung offen, vor erstem öffentlichen Deploy) |

## Lokale Entwicklung (Docker)

Voraussetzungen auf dem Host: **Docker Desktop** (inkl. WSL2) und **Git**.
PHP, Composer, Node und MariaDB werden **nicht** auf dem Host installiert –
alle Befehle laufen im Container.

```powershell
# 1. Einmalig: DB-Zugangsdaten anlegen (Vorlage kopieren, Zufallswerte eintragen)
Copy-Item .env.docker.example .env.docker

# 2. Container bauen und starten
docker compose up -d --build

# 3. Abhängigkeiten installieren (im Container)
docker compose exec -T php composer install

# 4. Einmalig: Test-Datenbank anlegen – interaktiv im db-Container
docker compose exec db sh
#   dort dann:
#   mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS learningside_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON learningside_test.* TO 'learningside'@'%';"
#   exit

# 5. Tailwind bauen (Binary wird beim ersten Mal geladen)
docker compose exec -T php php bin/console tailwind:build

# 6. Qualitäts-Check (Style + PHPStan + Tests)
docker compose exec -T php composer check
```

- App: <http://127.0.0.1:8080>
- Mailpit (Test-Mails): <http://127.0.0.1:8025>
- MariaDB vom Host aus: `127.0.0.1:3307`
- `.env.local` (`APP_SECRET`, `DATABASE_URL`, `MAILER_DSN`) und `.env.docker`
  sind gitignored und müssen lokal angelegt werden – niemals committen.
- `.env.test.local` (gitignored) enthält die echte Test-DB-URL, weil Symfony
  `.env.local` im `test`-Environment absichtlich ignoriert.
- Mails werden **synchron** versendet (`framework.mailer.message_bus: false`),
  damit Bestätigungs-/Reset-Mails ohne Messenger-Worker in Mailpit landen.
- Lokale Performance: OPcache prüft Dateiänderungen nur alle 60 s
  (`docker/php/opcache.ini`) – nach PHP-Änderungen ggf. `docker compose restart php`.
  Der Dev-Profiler/ die Debug-Toolbar sind für schnellere Seiten deaktiviert
  (`config/packages/web_profiler.yaml`). Die größte Bremse bleibt der
  Windows-Bind-Mount von Docker Desktop; ein Projektordner im WSL2-Dateisystem
  wäre deutlich schneller. Für Produktion: `opcache.validate_timestamps=0` setzen
  und php-fpm beim Deploy neu laden.

### Inhalte importieren und prüfen

```powershell
# Lektionen und Übungen aus content/ importieren (neue Inhalte: Status "eingereicht")
docker compose exec php php bin/console app:content:import content/

# Nach fachlicher Prüfung veröffentlichen (Reviewer wird dokumentiert; ROLE_ADMIN/MODERATOR)
docker compose exec php php bin/console app:content:publish lf-05 einstieg-oop --reviewer=deine@adresse.de
docker compose exec php php bin/console app:exercises:publish lf-05 oop-basics --reviewer=deine@adresse.de

# Übungs-Änderung ablehnen, Historie ansehen, alte Version wieder vorlegen, in neue Aufgabe überführen
docker compose exec php php bin/console app:exercises:reject lf-05 oop-basics --reviewer=deine@adresse.de --reason="Grund"
docker compose exec php php bin/console app:exercises:history lf-05 oop-basics
docker compose exec php php bin/console app:exercises:revert lf-05 oop-basics 1
docker compose exec php php bin/console app:exercises:promote lf-05 oop-basics neuer-slug --reviewer=deine@adresse.de

# Daily Facts importieren / veröffentlichen
docker compose exec php php bin/console app:facts:import content/facts.yaml
docker compose exec php php bin/console app:facts:publish php-1995 --reviewer=deine@adresse.de
```

Inhalte liegen als YAML unter `content/` (Lektionen und Übungen:
`content/<beruf>/<bereich>/`, Fakten: `content/facts.yaml`). Übungen stehen
optional als `exercises`-Liste je Lektion (mit `slug`, `type`, `difficulty`,
`question`, `explanation`, `options`); der `slug` ist je Thema eindeutig.
KI-Entwürfe werden **nie** ungeprüft veröffentlicht (Regel E28). Bei
veröffentlichten **Übungen** bleibt die aktuelle Version live, bis eine
Änderung bestätigt wird (`ExerciseRevision`); Ablehnen behält die alte Version,
`--slug=<neu>` bei `app:exercises:publish` ändert den Slug vor der Freigabe,
`app:exercises:promote` macht aus einer ausstehenden Änderung eine neue Aufgabe.
Bei Lektionen/Fakten führt eine Inhaltsänderung wie bisher zurück in den Review.

### Seiten & Sprachen

- `/learn` – Lerninhalte, `/facts` – Faktenliste, Startseite mit „Fakt des Tages"
- `/admin` – Admin-/Workflow-UI für `ROLE_MODERATOR`/`ROLE_ADMIN` (inkl. `/admin/exercises` für Übungen)
- `/groups` – Gruppenverwaltung für `ROLE_GROUP_MANAGER` (Lehrer/Ausbilder) inkl. verwalteter Azubi-Konten und Einladungen (nur eigene Gruppen; Admin sieht alle)
- `/invite/{token}` – öffentliche Einladungs-Annahme (Passwort setzen, Konto aktivieren)
- `/account/password` – Passwort ändern (Pflicht bei verwalteten Konten beim ersten Login)
- `/uploads`, `/uploads/new` – private Datei-Uploads für eingeloggte Nutzer (Download nur Uploader/berechtigte Rollen)
- `/progress` – „Mein Fortschritt“ für eingeloggte Nutzer (Themen-Übersicht + Übungsstatus)
- `/imprint`, `/privacy`, `/terms` – Impressum, Datenschutz, Nutzungsbedingungen (Platzhalter für Betreiber-/Hoster-Angaben bis vor Livegang; Env `LEGAL_OPERATOR_*`)
- `/register`, `/login`, `/forgot-password`, `/reset-password/{token}`
- Oberfläche auf **Englisch** (Standard) und **Deutsch** umschaltbar; die
  Browser-Sprache wird beim ersten Besuch erkannt (`Accept-Language`).

### Demo-Konten mit Testdaten (nur dev/test)

```powershell
docker compose exec php php bin/console app:demo:seed
```

| E-Mail | Passwort | Rolle |
|---|---|---|
| `admin@learningside.local` | `Admin!Test2026` | `ROLE_ADMIN` |
| `azubi@learningside.local` | `Azubi!Test2026` | `ROLE_USER` |
| `lehrer@learningside.local` | `Lehrer!Test2026` | `ROLE_GROUP_MANAGER` |

Idempotent (bestehende Konten bleiben unverändert). Der Befehl legt zusätzlich
die Demo-Gruppe „Demo-Gruppe FIAE“ (Schule, 2026) für das Demo-Lehrer-Konto an
und verweigert sich außerhalb von `dev`/`test` – Demo-Zugangsdaten dürfen nie
produktiv sein.
Der Demo-Admin dient zugleich als Reviewer für `app:content:publish` und
`app:facts:publish`.

Zusätzlich legt `app:demo:seed` **für jedes Übungs-Szenario ein Beispiel** unter
LF5 (`sql-grundlagen`) an; bei jedem Lauf werden nur diese `demo-*`-Übungen
zurückgesetzt, andere Übungen bleiben unverändert:

- `demo-draft`, `demo-draft-no-lesson` – Entwurf (mit/ohne Lektion)
- `demo-submitted` – eingereicht (Mehrfachauswahl)
- `demo-rejected` – abgelehnt (mit Begründung)
- `demo-published` – veröffentlicht (nur aktuelle Version)
- `demo-pending-change` – veröffentlicht mit ausstehender Änderung
- `demo-rejected-change` – veröffentlicht mit abgelehnter Änderung in der History
- `demo-versions` – zwei veröffentlichte Versionen (Revert möglich)
- `demo-revert-pending` – veröffentlicht mit ausstehendem Revert
- `demo-promoted` + `demo-promoted-copy` – Änderung in neue Übung übernommen
- `demo-slug-change` – veröffentlicht mit ausstehender Slug-Änderung

### Schnell-Anmeldung (nur dev/test)

Auf der Login-Seite gibt es in `dev`/`test` zusätzlich drei Buttons
(„Admin (Demo)“, „Azubi (Demo)“, „Lehrer (Demo)“), die dich ohne Passwort
direkt anmelden (`POST /dev/quick-login`, CSRF + Allowlist). Außerhalb von
`dev`/`test` nicht erreichbar.

### Gruppen & verwaltete Konten (Block 17)

Unter `/groups` (nur `ROLE_GROUP_MANAGER`/`ROLE_ADMIN`, serverseitig über
`access_control`, `#[IsGranted]` und Voter) verwalten Lehrer/Ausbilder eigene
Lerngruppen (Name, Art Schule/Betrieb, optionales Schuljahr, archivieren).
Gruppen sind optional. Für Azubis lassen sich pseudonyme, verwaltete Konten
ohne E-Mail anlegen: Das System erzeugt einen eindeutigen Benutzernamen
(Namens-Slug mit Kollisions-Suffix) und ein zufälliges Einmal-Passwort, das
**nur einmal** angezeigt wird und nur gehasht gespeichert wird. Beim ersten
Login ist ein Passwortwechsel serverseitig erzwungen (`AccountEnforcementSubscriber`);
der Manager kann jederzeit ein neues Einmal-Passwort erzeugen oder das Konto
deaktivieren/reaktivieren. Anmeldung ist mit **E-Mail oder Benutzername**
möglich. `ROLE_GROUP_MANAGER` wird per `app:user:promote <E-Mail|Benutzername>
ROLE_GROUP_MANAGER` vergeben. Hinweis: Vor echter Nutzung mit Minderjährigen
muss die Rechtsgrundlage geklärt werden (Regel 37); bis dahin nur Demo-Daten.

### Einladungen per Arbeits-E-Mail (Block 18)

Gruppen-Manager können unter `/groups/invites/new` (bzw. „Azubi einladen“ in
Gruppe/Übersicht) Azubis per E-Mail-Adresse einladen – optional mit
Anzeigename und Gruppe. Der Versand läuft über den konfigurierten Mailer
(7 Tage gültiger, einmaliger Link; Token nur gehasht gespeichert; Rate-Limit
20/Stunde pro Manager). Die eingeladene Person setzt auf `/invite/{token}` ihr
Passwort (starke Passwortregel, Pflicht-Checkbox Nutzungsbedingungen/
Datenschutz) und erhält einen verifizierten Account (optional in der Gruppe).
Offene Einladungen werden unter `/groups` bzw. in der Gruppe angezeigt und
können widerrufen werden; abgelaufene, widerrufene oder bereits angenommene
Links liefern eine verständliche Fehlermeldung. Angenommene Einladungen
erscheinen als Gruppenmitglieder (ohne verwaltete Konto-Aktionen). Der Befehl
`app:invites:expire` (täglich per Cron) läuft ab und anonymisiert nie
aufgerufene Einladungen nach Ablauf.

### Gruppen-Fortschrittsübersicht (Block 19)

Auf der Gruppendetailseite `/groups/{id}` (nur Manager/Admin) sehen
Gruppen-Manager je Mitglied (verwaltet oder eingeladen) Versuche, bearbeitet,
bestanden, offen (Pool = veröffentlichte Übungen in veröffentlichten Lektionen
aktiver Berufe) und die letzte Aktivität (letzter Versuch oder Login). Es
werden nur Lernfortschrittsdaten angezeigt, keine weiteren Profildaten.

### Dark Mode

Über den Button rechts in der Navigation lässt sich zwischen **hell und dunkel**
wechseln. Die Auswahl wird im Browser gespeichert (`localStorage`), ohne
gespeicherte Auswahl gilt die Systemeinstellung (`prefers-color-scheme`).
Der Initialzustand wird per Inline-Script im `<head>` vor dem ersten Paint gesetzt.

### Admin-/Workflow-UI (Blöcke 10 & 15)

Unter `/admin` (nur `ROLE_MODERATOR`/`ROLE_ADMIN`, serverseitig über
`access_control` und `#[IsGranted]` geschützt) lassen sich Berufe, Themen,
Lektionen und Daily Facts anlegen und bearbeiten. Neue Inhalte starten als
Entwurf und werden über den Workflow eingereicht, veröffentlicht oder mit
Pflicht-Begründung abgelehnt (`reviewNote`); Änderungen an veröffentlichten
Inhalten führen automatisch zurück in den Review. Die CLI-Befehle
(`app:content:publish`, `app:facts:publish`) nutzen denselben
`ContentWorkflow`-Service. Abgelehnte Inhalte sind im MVP ein Endstatus
(Überarbeitung + erneute Einreichung ist ein möglicher Ausbau).

Unter `/admin/exercises` (Block 15) lassen sich MC-Übungen samt
Antwortoptionen anlegen und bearbeiten (Optionen per Stimulus hinzufügen/
entfernen). Formulare im gesamten Projekt nutzen einheitliche Farbbereiche
(Zuordnung/Einstellungen blau, Inhalt violett, Optionen amber; Status-Badges
farbig je Status). Nach dem Anlegen geht es zurück zur Übersicht,
Validierungsfehler erscheinen direkt am Feld. Die Übersicht zeigt **Lektion +
Thema**, kürzt die Quelle ab (`M`/`KI`, voller Text als Tooltip/Screenreader-
Label) und hat getrennte **Bearbeiten**- und **History**-Buttons; die History
ist eine eigene Seite mit übersichtlichen Versionskarten (Frage, Review
getrennt nach Person und Grund, Revert). Beim Umwandeln in eine neue Übung
wird der **Ursprung** in beiden History-Seiten als Vermerk mit Link vermerkt
(neue Übung → Quell-Übung, Quell-Übung → neue Übung). Textfelder
erklären Markdown kurz als Hilfe unter dem Feld. Veröffentlichen fragt vorher
nach; Slug-Umlaute (`ä`, `ö`, `ü`, `ß`) sind erlaubt. Veröffentlichte Übungen
bleiben bei Änderungen live und werden als ausstehende Revision vorgemerkt,
bis sie freigegeben oder abgelehnt werden; frühere Versionen können
wiederhergestellt oder als neue Übung angelegt werden. Thema und Lektion
veröffentlichter Übungen sind gesperrt.

Details und Begründungen: [docs/03-architektur.md](docs/03-architektur.md).

## Dokumente

| Datei | Inhalt |
|---|---|
| [docs/01-projektplan.md](docs/01-projektplan.md) | Vision, Zielgruppe, Phasen/Roadmap, MVP-Scope |
| [docs/02-regeln.md](docs/02-regeln.md) | Verbindliche Arbeits-, Sicherheits-, Qualitäts- und Rechtsregeln |
| [docs/03-architektur.md](docs/03-architektur.md) | Stack, Docker-Umgebung, Projektstruktur, Sicherheitsarchitektur |
| [docs/04-datenmodell.md](docs/04-datenmodell.md) | Entities, Content-Workflow, Voting-/Moderationsregeln, Klassen & Uploads |
| [docs/05-inhalte.md](docs/05-inhalte.md) | Inhaltliches Konzept: Lernfelder, Betriebs-Blöcke, AP-Vorbereitung, Priorisierung |
| [docs/06-phase1-umsetzung.md](docs/06-phase1-umsetzung.md) | Phase-1-Umsetzungskonzept: Increments 1a–1f, Tests, Abnahme (historisch) |
| [docs/07-daily-facts.md](docs/07-daily-facts.md) | Daily Fact: Konzept & Umsetzung |
| [docs/08-rebuild-plan.md](docs/08-rebuild-plan.md) | Rebuild-Plan: Blöcke, Arbeitsweise, Status |
| [docs/09-backup.md](docs/09-backup.md) | Backup- & Restore-Konzept (verschlüsselte DB-Dumps, EU-Speicher, Restore-Test) |
| [docs/decisions.md](docs/decisions.md) | Entscheidungsprotokoll (append-only) |
| [AGENTS.md](AGENTS.md) | Verbindliche Regeln für KI-Sessions in diesem Repo |
