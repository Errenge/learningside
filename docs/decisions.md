# Entscheidungsprotokoll

Append-only: Einträge werden bei späteren Korrekturen ergänzt/markiert, nicht stillschweigend überschrieben.

## 2026-12-28 – Übungsblöcke/Zufallsreihenfolge gegen Wiederholung bis 100 %

- **Entscheidung (vorgemerkt):** Für Lehrer/Ausbilder soll es später Übungsblöcke
  bzw. Zuweisungen geben, bei denen eine Reihe von Aufgaben als Block bearbeitet
  wird; Reihenfolge/Aufgabenauswahl sollen zufällig sein bzw. verhindern, dass
  Azubis eine Aufgabe einfach beliebig oft wiederholen, bis sie 100 % erreicht
  haben. Noch nicht in Phase 1 umsetzen, sondern vor Phase 2/3 konzeptionell
  ausarbeiten.
- **Kontext/Grund:** Aktuell kann eine Aufgabe beliebig oft direkt hintereinander
  bearbeitet werden, bis der Bestscore 100 % ist. Bei Lehreraufträgen lädt das
  zum „Sich-selbst-Betrügen“ ein, auch wenn es nur den eigenen Lernfortschritt
  betrifft.
- **Alternativen:** Versuchslimit pro Aufgabe, Cooldown/Sperrzeit, Aufgabenpool
  mit zufälliger Auswahl, feste Blöcke mit zufälliger Reihenfolge.
- **Konsequenzen:** Die Phase-1-Regel „passed = mindestens ein Versuch mit 100 %“
  bleibt unverändert. Spätere Übungsblöcke/Zuweisungen brauchen neue Entities
  und Workflow (z. B. Assignment/ExerciseBlock) sowie eine Entscheidung zu
  Versuchslimits/Wiederholungen.

## 2026-12-28 – Admin-Aufgaben-Editor: Feedback zu Anlegen, History und Demo-Szenarien

- **Entscheidung:**
  - Nach dem Anlegen einer Übung wird zurück zur **Übungsübersicht**
    (`/admin/exercises`) geleitet, wo die neue Übung sichtbar ist; Fehler wie
    doppelter Slug oder Lektion passt nicht zum Thema erscheinen direkt am
    Formularfeld.
  - Die **Versionshistorie** ist in der Übersicht verlinkt und im Editor über
    einen `+`-Button aufklappbar (`?history=1` öffnet sie direkt).
  - `app:demo:seed` (nur dev/test) legt **für jedes Übungs-Szenario ein Beispiel**
    unter LF5 an (Slugs `demo-*`, inkl. Entwurf, eingereicht, veröffentlicht,
    ausstehende/abgelehnte Änderung, Historie/Revert, Promote, Slug-Änderung)
    und setzt nur diese Demo-Übungen bei jedem Lauf zurück.
- **Kontext/Grund:** Beim Testen war ein doppelter Slug nicht sichtbar genug
  (nur Flash-Meldung), der Anlegen-Button wirkte ohne sichtbare Folge, History
  war nicht auf Anhieb auffindbar und es fehlten reproduzierbare Beispiele für
  alle Workflow-/Revisionszustände.
- **Alternativen:** Flash-Meldungen beibehalten, separate Demo-Daten manuell
  pflegen, History dauerhaft ausgeklappt anzeigen.
- **Konsequenzen:** Formular-Validierung nutzt Inline-Fehler (HTTP 422),
  `DemoExerciseSeeder` ist Bestandteil von `app:demo:seed` (Environment-Guard
  auch im Seeder selbst); Demo-Beispiele bleiben reine dev/test-Daten und
  werden nie in Produktion angelegt.

## 2026-12-28 – Admin-Aufgaben-Editor: Übersicht/Formular lesbarer gestalten

- **Entscheidung (löst die History-Toggle-Idee aus dem vorherigen Eintrag ab):**
  - **Eigene History-Seite** `/admin/exercises/{id}/history` statt History im
    Bearbeiten-Fenster; in der Übersicht sind **Bearbeiten** und **History**
    getrennte Buttons. Die History-Seite zeigt nur Kurzinfo, Versionsliste
    (inkl. Fragenvorschau), Review-Notizen und Revert – kein Bearbeitungsformular.
  - **Formularbereiche farblich getrennt** (Zuordnung/Einstellungen, Inhalt,
    Antwortoptionen) in Neu- und Bearbeiten-Ansicht.
  - **Übersicht:** Spalte „Lektion / Thema“ mit Lektion als Hauptinfo und Thema
    darunter (statt nur des überall gleichen Themas); Quelle abgekürzt als
    `M`/`KI` mit vollem Text als Tooltip/ARIA-Label; dezente Zebra-Zeilen.
- **Kontext/Grund:** Gerdes Feedback: History im Editor war zu informationsdicht
  und erschlagend, Links wirkten nicht wie Buttons, die lange Themenbezeichnung
  war überall identisch und die Quelle nahm zu viel Platz ein.
- **Alternativen:** History als Modal/Drawer, weiterhin Toggle im Editor,
  ausgeschriebene Quelle.
- **Konsequenzen:** Eigene Route/Template `app_admin_exercise_history`;
  Revert leitet zurück zur History-Seite; `?history=1` entfällt. Die
  Duplikatsprüfung beim Anlegen bleibt bestehen (Slug-Eindeutigkeit je Thema,
  wie DB-Constraint); die Upsert-Logik „gleicher Slug aktualisiert bestehende
  Übung“ gilt nur für den YAML-Import (`app:content:import`), nicht fürs
  manuelle Anlegen.


## 2026-12-28 - Laufzeitumgebung auf gerd-server umgezogen

- **Entscheidung:** Die Docker-Laufzeit (`php`, `nginx`, `db`, `mailpit`) läuft ab sofort auf dem neuen Server `gerd-server` (Ubuntu Server 24.04.5 LTS, Docker, Tailscale, LAN `192.168.178.188`) statt auf dem Windows-Haupt-PC. Der lokale Ordner `C:\Users\Gerde\Desktop\Projekte\LearningSide` bleibt Arbeits-/Quellkopie; die Server-Kopie unter `/home/gerd-server/projects/LearningSide` wird per `C:\Users\Gerde\Desktop\Server-Setup\sync-project.ps1 -Project LearningSide` synchronisiert. DB-Daten liegen nur noch auf dem Server (Dump vom lokalen Docker übernommen); Docker Desktop auf dem Haupt-PC wurde entfernt.
- **Kontext/Grund:** Der Mini-PC wurde als Server für Docker + Tailscale eingerichtet; die Projekte sollen dort laufen und Platz auf dem vollen C:-Laufwerk des Haupt-PCs sparen.
- **Alternativen:** Weiter lokal auf dem Haupt-PC entwickeln und betreiben (verworfen: C: voll, Server soll genutzt werden); Projekte direkt auf dem Server bearbeiten (verworfen: Agents arbeiten auf dem Haupt-PC an lokalen Ordnern).
- **Konsequenzen:** Web im Heimnetz unter <http://192.168.178.188:8080> (Override-Bindings, DB/Mailpit nur lokal); Codeänderungen vor Server-Tests syncen; globale Server-Doku `C:\Users\Gerde\.config\opencode\SERVER.de.md`. Commits/Pushes weiter nur nach Freigabe.


## 2026-12-28 - Nachtrag: Lokale Ordner auf D:, Tailscale auf dem Haupt-PC

- **Nachtrag (spätere Ergänzung):** Die lokalen Arbeitskopien liegen jetzt unter `D:\Projekte\<Projekt>` (verschoben von `C:\Users\Gerde\Desktop\Projekte`; der alte Pfad ist eine Verzeichnis-Junction auf `D:\Projekte`). Der Haupt-PC hat Tailscale installiert (`D:\Tailscale`, Gerät `gerds-pc`, `100.83.180.114`); die Web-App ist zusätzlich unter <http://100.73.196.108:8080> erreichbar. `sync-project.ps1` nutzt `D:\Projekte`.

## 2026-12-29 – Admin-UI: Bestätigungen, Farben/Status, Slug-Umlaute, History-Details

- **Entscheidung:**
  - **Bestätigungsabfrage** vor dem Veröffentlichen (ausstehende Übungsänderung, Übung, Lektion, Fakt) per Browser-`confirm` (Stimulus-Controller `confirm`, übersetzte Meldung).
  - **Status-Badges farbig durchs ganze Projekt** (`_status_badge.html.twig`): Entwurf grau, Eingereicht blau, In Prüfung indigo, Veröffentlicht grün, Abgelehnt rot, Gemeldet amber, Archiviert violett.
  - **Formularbereiche farblich vereinheitlicht** (`form-section--meta` blau, `--content` violett, `--options` amber; Auth-Formulare blau) für alle Admin- und Auth-Formulare.
  - **Übungs-Slug erlaubt deutsche Umlaute** (`ä`, `ö`, `ü`, `ß`, Kleinbuchstaben) beim Anlegen, Bearbeiten und Promote; Route akzeptiert Unicode-Slugs.
  - **History-Seite:** bei nicht möglicher Aktion steht `-`; die Lektionsauswahl im Editor zeigt bei gesperrtem Thema nur den Lektionstitel (ohne doppeltes Thema); Zurück-Links sind Buttons; die Übungsübersicht hat mehr Abstand/Karten-Layout und Buttons nebeneinander.
- **Kontext/Grund:** Gerdes Feedback zur Lesbarkeit/Übersichtlichkeit und zur versehentlichen Veröffentlichung; Status und Feldarten sollen auf einen Blick erkennbar sein; deutsche Slugs werden bei manueller Pflege verwendet.
- **Alternativen:** Keine Bestätigung (schneller, aber fehleranfällig), nur Statusfarben in der Übungsliste, Slug-Umlaute automatisch transliterieren (`ae/oe/ue/ss`).
- **Konsequenzen:** Gemeinsame CSS-Klassen/Macro zentralisieren Farben und Status. Slug-Validierung akzeptiert `[a-z0-9äöüß]` + Bindestriche (max. 120 Zeichen); Import/YAML-Slugs bleiben unverändert streng ASCII. Upload-Import (Phase 2) hat weiterhin keinen Slug – er entsteht erst beim manuellen Anlegen einer Übung aus einem Upload.

## 2026-12-29 – History-Karten, Herkunft bei Promote, Markdown-Hilfe

- **Entscheidung:**
  - **History-Seite** als gestapelte Versionskarten statt enger Tabelle (kein horizontaler Scroll): pro Version Version/Status/Slug, Frage, Aktion (Revert oder `-`), Review getrennt in „Geprüft von …“ und „Grund/Notiz“ (Ablehnungsgrund rot, Archiv-Hinweis neutral).
  - **Ursprung bei Promote:** Neue Übung speichert die Quell-Übung (`Exercise.sourceExercise`, FK `source_exercise_id`, Migration `Version20261229120000`, `ON DELETE SET NULL`) und zeigt sie als Link in Übersicht, Editor und History.
  - **Markdown-Hilfe:** Labels ohne „(Markdown)“ (Frage, Erklärung, Inhalt); darunter ein kurzer Hilfetext, was Markdown bedeutet (fett/kursiv/Listen/Code).
- **Kontext/Grund:** Gerdes Feedback: History-Tabelle war zu eng und musste horizontal gescrollt werden; Review-Person und -Grund standen gequetscht in einer Spalte; bei Promote fehlte die Rückverfolgung; „Markdown“ war unklar.
- **Alternativen:** Modal für Review-Details, Herkunft nur als Text in `reviewNote`, Markdown-Begriff ganz entfernen.
- **Konsequenzen:** History-Seite ist auch mobil lesbar; bestehende promotete Übungen vor dieser Änderung haben keinen Ursprung (Demo-Daten werden per `app:demo:seed` neu erzeugt); Markdown bleibt als einfaches Textformat erhalten und wird erklärt.

## 2026-12-29 – Ursprung-Vermerk auf beiden History-Seiten

- **Entscheidung:** Der Ursprung einer per Promote erstellten Übung wird auf **beiden** History-Seiten als hervorgehobener Vermerk mit Link angezeigt: in der neuen Übung „Ursprung: entstanden aus [Quell-Übung]“, in der Quell-Übung „Daraus erstellte neue Übung: [neue Übung]“. Die Quell-Übung ermittelt ihre erzeugten Übungen über `ExerciseRepository::findDerivedFrom()`.
- **Kontext/Grund:** Gerdes Wunsch, die Herkunft nicht nur im Editor/der Übersicht, sondern direkt in der History nachvollziehbar zu machen – auf beiden Seiten der Abspaltung.
- **Alternativen:** Nur im `reviewNote` der archivierten Revision (schlecht lesbar/englisch), nur einseitig in der neuen Übung.
- **Konsequenzen:** History-Seiten verlinken sich gegenseitig; kein Schemawechsel nötig.

## 2026-12-29 – Block 16: Rechtliches & Live-Bereitschaft (Vorbereitung)

- **Entscheidung:**
  - Rechtsseiten `/imprint`, `/privacy`, `/terms` (DE/EN) mit Footer-Links; Betreiber-/Kontaktdaten kommen aus Env-Variablen `LEGAL_OPERATOR_NAME`, `LEGAL_OPERATOR_ADDRESS`, `LEGAL_CONTACT_EMAIL` mit klar markierten Platzhaltern in `.env` (echte Angaben + Hoster/AVV vor öffentlichem Livegang durch Gerde).
  - Security-Header zentral per `SecurityHeadersSubscriber`: CSP mit Per-Request-Nonce für alle Inline-Scripts/Importmap, `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, `Permissions-Policy`; HSTS nur in `prod`.
  - Eigene Fehlerseiten 404/500 ohne technische Details; Prod-Smoke-Test mit `APP_ENV=prod APP_DEBUG=0`.
  - Backup-/Restore-Konzept (`docs/09-backup.md`) plus Skripte `scripts/backup-db.sh`/`scripts/restore-db.sh` (verschlüsselte DB-Dumps, 14 Tage, EU-Speicher); Einrichtung von Cron/Passphrase und erster Restore-Test erst vor Livegang.
- **Kontext/Grund:** Phase 1f verlangt Rechtsseiten und Live-Bereitschaft; echte Betreiber-/Hostingdaten und EU-Hoster-/AVV-Entscheidung liegen noch nicht vor (D22: Rechtsseiten vor Öffentlichkeit; Platzhalter bis dahin).
- **Alternativen:** Rechtsseiten erst mit finalen Daten anlegen; CSP per Hash statt Nonce; NelmioSecurityBundle als neue Dependency.
- **Konsequenzen:** Seiten und Header sind technisch fertig und getestet; vor öffentlichem Deploy müssen `LEGAL_OPERATOR_*` gesetzt, Hoster/AVV eingetragen, Backup-Cron/Passphrase eingerichtet und ein Restore-Test durchgeführt werden. Kein Deployer/keine Hoster-Entscheidung in diesem Block.

## 2026-12-29 – Block 16: Ergänzungen nach Review (Rechtstexte, CSP, Backup, Registrierung)

- **Entscheidung:**
  - Rechtstexte präzisiert (zweiter Kontaktweg/Telefon + optionale Unternehmensangaben, Hoster-/Mail-Platzhalter, vollständige Datenkategorien inkl. Rate-Limits/Antwortauswahlen, Art.-21-/Art.-13-Hinweise, konkrete Aufbewahrung/Backups, Haftung/Änderungsklausel/Minderjährige/Beendigung, Verweis auf Datenschutz, Stand-Datum). § 18 Abs. 2 MStV als nicht einschlägige Pflichtangabe entfernt.
  - Registrierung: Pflicht-Checkbox „Nutzungsbedingungen akzeptiert / Datenschutz zur Kenntnis genommen“ mit Links (`RegistrationInput::acceptLegal`).
  - CSP: `style-src` erhält ebenfalls die Per-Request-Nonce (Turbo-Progress-Bar); Importmap-Polyfill (`es-module-shims` von jspm.io) deaktiviert, damit keine Drittanbieter-Skripte geladen werden.
  - Backup/Restore: Dump/Entschlüsselung direkt per Pipe (kein Klartext-Tempfile); Restore erstellt automatisch ein verschlüsseltes Sicherheitsbackup, stoppt nginx/php, führt danach Migrationen aus; Restore-Risiken (neuere Tabellen) dokumentiert.
  - Testwerte der Rechtsdaten fest in `.env.test` (unabhängig von `.env`-Platzhaltern).
- **Kontext/Grund:** Befunde aus Code-Review und zwei unabhängigen Inhalts-Reviews (DE/EN).
- **Konsequenzen:** Vor öffentlichem Livegang müssen `LEGAL_OPERATOR_NAME`, `LEGAL_OPERATOR_ADDRESS`, `LEGAL_CONTACT_EMAIL`, `LEGAL_OPERATOR_PHONE`, `LEGAL_OPERATOR_DETAILS`, `LEGAL_HOSTING_PROVIDER`, `LEGAL_MAIL_PROVIDER` mit echten Daten gefüllt, TLS/HTTPS aktiviert und die Backup-Einrichtung/Restore-Test durchgeführt werden.

## 2026-12-29 – Block 16: Korrekturen aus manuellem Test (Passwortfelder, Dev-APP_SECRET)

- **Entscheidung:**
  - Registrierung und Passwort-Reset rendern die beiden Passwortfelder (`plainPassword.first`/`.second`) einzeln mit `inputClass`, damit die Eingabefelder genauso gestaltet werden wie die übrigen Felder; `form_errors(form.plainPassword)` bleibt für die Passwort-Mismatch-Meldung erhalten.
  - `.env.dev` enthält kein `APP_SECRET=` mehr: `.env.dev` wird in `dev` nach `.env.local` geladen und überschrieb den lokalen Wert sonst mit einem leeren Wert (Fehler `EmptyParameterValueException: kernel.secret` bei der Registrierung).
- **Kontext/Grund:** Manueller Test der Registrierung im Dev-Betrieb; `form_row(..., {attr: ...})` auf `RepeatedType` gab die CSS-Klasse nicht an die Kindfelder weiter, und der leere `APP_SECRET`-Eintrag in `.env.dev` überlagerte `.env.local`.
- **Konsequenzen:** Dev-Registrierung funktioniert wieder; `.env.local` muss in `dev` weiterhin `APP_SECRET` enthalten (dokumentiert in `.env.dev`); Tests prüfen Passwortfeld-Styling und Mismatch-Meldung.

## 2026-12-29 – Block 16: Dev-Rate-Limit & eigene 429-Fehlerseite

- **Entscheidung:** Registrierungs-Rate-Limit in `dev` auf 50 Versuche/Stunde erhöht (`when@dev` in `config/packages/framework.yaml`); in `prod` bleibt es bei 5 Versuchen/Stunde. Eigene Fehlerseite `error429.html.twig` (DE/EN) ergänzt, damit in `prod` bei 429 eine verständliche Meldung statt der generischen Fehlerseite erscheint.
- **Kontext/Grund:** Gerde hat beim Testen im Dev-Betrieb das Limit erreicht; außerdem zeigte `prod` für HTTP 429 bisher die generische Fehlerseite. Debug-Stacktraces erscheinen nur in `dev` (`APP_DEBUG=1`), in `prod` greifen die eigenen Fehlerseiten ohne technische Details.
- **Konsequenzen:** `dev` erlaubt mehr Test-Registrierungen; `prod` behält den Schutz (5/Stunde) und zeigt eine eigene 429-Seite. Tests prüfen die 429-Seite ohne technische Details.

## 2026-12-29 – Block 16: Freigabe durch Gerde + Merkposten vor Livegang

- **Entscheidung:** Block 16 (Phase 1f – Rechtliches & Live-Bereitschaft) ist durch Gerde freigegeben; Merge nach Branch/PR/CI.
- **Merkposten vor öffentlichem Livegang (ausdrücklich von Gerde):** Impressum, Datenschutzerklärung und Nutzungsbedingungen vor Livegang noch einmal genau prüfen (Inhalt, Placeholder, Formulierungen, Rechtsgrundlagen). Zusätzlich: echte LEGAL_*-Werte, EU-Hoster/AVV, Mailversand EU/EWR, TLS/HTTPS + HSTS, Backup-Cron/Passphrase/EU-Speicher + Restore-Test, Log-Löschung 14 Tage, Checkbox-Akzeptanz-Nachweis.
- **Kontext/Grund:** Freigabe durch Gerde am 2026-12-29; die Rechtstexte sind geprüfte Entwürfe, aber keine abschließende Rechtsberatung.
- **Konsequenzen:** Vor dem ersten öffentlichen Deploy ist dieser Merkposten abzuarbeiten und erneut zu prüfen.

## 2026-12-29 – Block 17: Gruppen & verwaltete Accounts (Scope/Design)

- **Entscheidung:** Gerde hat als nächsten Block Phase 2a (Gruppen & verwaltete Accounts, Modus A) gewählt. Umgesetzt werden: `LearningGroup` + `User`-Erweiterungen (`username`, `managedBy`, `learningGroup`, `mustChangePassword`, `initialPasswordShownAt`, `active`, E-Mail nullable), Login per E-Mail oder Benutzername über `UserRepository::loadUserByIdentifier`, Rolle `ROLE_GROUP_MANAGER` (erbt `ROLE_CREATOR`; `ROLE_ADMIN` erbt sie), `LearningGroupVoter`/`ManagedAccountVoter`, UI `/groups` (Gruppen anlegen/bearbeiten/archivieren; verwaltete Konten mit/ohne Gruppe anlegen, Einmal-Passwort zurücksetzen, deaktivieren/reaktivieren), `/account/password` mit erzwungenem Passwortwechsel (`AccountEnforcementSubscriber`), Einmal-Passwörter nur gehasht gespeichert und nur einmal angezeigt, Rolle per `app:user:promote` vergebbar; Demo-Lehrer-Konto + Demo-Gruppe im Seeder. Datenschutzerklärung um Konto-/Gruppendaten verwalteter Konten ergänzt.
- **Kontext/Grund:** Fortsetzung nach Phase 1 (Blöcke 1–16 gemergt). Regeln 36/37: Datensparsamkeit (keine E-Mail bei verwalteten Konten, keine Geburtsdaten), Einmal-Passwort nur einmal, Passwortwechsel serverseitig erzwungen; echte Nutzung mit Minderjährigen erst nach Klärung der Rechtsgrundlage.
- **Alternativen:** Einladungen per Arbeits-E-Mail (Modus B) sofort mitbauen (als eigener Block verschoben); Fortschrittsübersicht direkt jetzt (ebenfalls eigener Block); eigene Login-Seite nur für verwaltete Konten (statt Login per E-Mail ODER Benutzername).
- **Konsequenzen:** Phase 2 ist begonnen; als Nächstes folgen Einladungen (Modus B), Fortschrittsübersicht der Gruppen und Upload-Eingang. Vor echter Nutzung der Gruppenfunktion Rechtsgrundlage klären; `app:user:promote` ist derzeit der Weg, `ROLE_GROUP_MANAGER` zu vergeben.

## 2026-12-29 – Block 17: Nachbesserungen aus manuellem Test (Gerde)

- **Entscheidung:**
  - **Navigation:** Header-/Footer-/Flash-Breite ist jetzt routenunabhängig einheitlich (`siteWidth = max-w-6xl`, responsiv mit `flex-wrap`); nur der Hauptinhalt bleibt für Admin-/Gruppenseiten breiter (`max-w-6xl`) bzw. für Lernseiten schmaler (`max-w-3xl`).
  - **Zugangsdaten per E-Mail:** Auf der einmaligen Zugangsdaten-Seite (Anlegen/Reset) kann ein Manager die Daten an eine eingegebene E-Mail-Adresse senden; die Adresse wird nur für den Versand verwendet und nicht gespeichert; eigener Rate-Limiter `credentials_email` (20/Stunde pro Manager). Datenschutzerklärung entsprechend ergänzt.
  - **Konten bearbeiten/zuwaisen:** Verwaltete Konten (mit/ohne Gruppe) können bearbeitet werden: Anzeigename ändern sowie Gruppe wechseln, entfernen oder ohne Gruppe zuweisen (`/groups/accounts/{id}/edit`, `ManagedAccountEditType`, `User::setDisplayName`/`setLearningGroup`).
  - **Zwang-Passwortwechsel:** Kein erneutes Eingeben des aktuellen/alten Passworts mehr nötig (Session ist authentifiziert); das neue Passwort darf nicht mit dem bisherigen übereinstimmen (Hash-Vergleich serverseitig).
  - **Statusdarstellung:** Deaktivierte Konten erhalten ein rotes Status-Badge; Gruppentitel zeigen „Aktiv“ (grün) bzw. „Archiviert“; archivierte Gruppenkarten werden abgeschwächt (`opacity-60`).
- **Kontext/Grund:** Gerdes Rückmeldungen aus manuellem Test (Navigation springt je nach Seite, fehlender E-Mail-Versand, fehlende Kontobearbeitung/Gruppenwechsel, unnötiges altes Passwort, fehlende rote Deaktiviert-Anzeige, Archiv-/Aktiv-Status).
- **Konsequenzen:** Weitere Tests für Kontobearbeitung/Gruppenwechsel, E-Mail-Versand (inkl. ungültiger Adresse, Adresse wird nicht gespeichert) und Passwortwechsel ohne altes Passwort; Datenschutzerklärung `privacy.data_email` ergänzt; vor Livegang weiterhin von Gerde zu prüfen.

## 2026-12-29 – Block 17: Korrekturen nach zweitem Code-Review

- **Entscheidung:**
  - E-Mail-Versand von Zugangsdaten ist jetzt an das Konto gebunden (`accountId`), prüft `ManagedAccountVoter::MANAGE`, verwendet Anzeigename/Benutzername aus der Datenbank und validiert das eingegebene Einmal-Passwort gegen den aktuellen Hash (sonst Fehlermeldung „Zugangsdaten nicht mehr gültig“ und kein Versand); `mode` nur `created|reset`.
  - Zwang-Passwortwechsel (`mustChangePassword`) fragt weiterhin kein altes Passwort ab; beim freiwilligen Passwortwechsel (`/account/password` durch normale eingeloggte Nutzer) bleibt das aktuelle Passwort Pflicht.
  - Bearbeiten-Auswahl enthält immer die aktuelle Gruppe des Kontos (auch wenn Admin ein Konto in einer fremden Gruppe bearbeitet).
  - Tests ergänzt: ungültiges CSRF-Token und veraltetes Passwort beim Zugangsdaten-Versand, Reset-Intro, Rate-Limit (429), Bearbeiten durch Admin in fremder Gruppe, freiwilliger Passwortwechsel mit aktuellem Passwort.
- **Kontext/Grund:** Befunde aus dem zweiten Code-Review zu Block 17.
- **Konsequenzen:** Zugangsdaten-Mails können nicht mehr mit manipulierten oder veralteten Daten versendet werden; Tests/Checks grün (359 Tests / 4232 Assertions); Doku-Zahlen aktualisiert.

## 2026-12-29 – Block 17: Freigabe durch Gerde

- **Entscheidung:** Block 17 (Gruppen & verwaltete Accounts, Phase 2a) ist durch Gerde freigegeben (nach Umsetzung der sechs Nachbesserungspunkte und Review-Fixes); Branch/Commit/Push/PR/CI/Merge folgen.
- **Kontext/Grund:** Freigabe durch Gerde am 2026-12-29 im Anschluss an manuellen Test und zweite Code-/Inhalts-Reviews.
- **Konsequenzen:** Phase 2 ist begonnen; als Nächstes folgen Einladungen per Arbeits-E-Mail (Modus B), Gruppen-Fortschrittsübersicht und Upload-Eingang. Hinweis Regel 37 (Rechtsgrundlage für Gruppen mit Minderjährigen) und Merkposten Livegang-Rechtstexte bleiben bestehen.

## 2026-12-29 – Block 18: Einladungen per Arbeits-E-Mail (Scope/Design)

- **Entscheidung:** Nach Block 17 startet Gerde mit „go next“ den nächsten Block; umgesetzt wird Modus B (Einladungen per Arbeits-E-Mail). `Invite` speichert E-Mail, optional Anzeigename, Gruppe, einladende Person, SHA-256-Hash des 7-Tage-Tokens, Status (`pending`/`accepted`/`expired`/`revoked`), Ablauf und Annahmezeitpunkt; der Rohtoken liegt nur in der E-Mail. `InviteService` versendet die Einladung und legt bei Annahme einen verifizierten `User` (optional mit Gruppe, ohne verwaltete Konto-Aktionen) an. UI: `/groups/invites/new`, offene Einladungen mit Widerruf (CSRF, `InviteVoter`), öffentliche Annahme `/invite/{token}` mit Passwortregel und Pflicht-Checkbox Nutzungsbedingungen/Datenschutz; Fehlercodes 404/410/409; Rate-Limit `invites` 20/Std. pro Manager. Datenschutzerklärung um Einladungsdaten ergänzt.
- **Kontext/Grund:** Fortsetzung von Phase 2 nach Block 17; Regeln 43 (signierte/einmalige/ablaufende/widerrufbare Links, Token nur gehasht, Rate-Limit, Rechtsgrundlage) und globale Arbeitsweise.
- **Alternativen:** Fortschrittsübersicht oder Uploads zuerst; Einladung ohne Status-Enum; Token im Klartext speichern.
- **Konsequenzen:** Azubis mit Arbeits-E-Mail erhalten verifizierte Accounts; Einladungen sind sicht-/widerrufbar; Fortschrittsübersicht und Uploads folgen in eigenen Blöcken. Rechtstexte vor Livegang weiterhin von Gerde zu prüfen.

## 2026-12-29 – Block 18: Korrekturen nach Code-/Inhalts-Reviews

- **Entscheidung:**
  - `Invite` anonymisiert E-Mail-Adresse, Anzeigename und Gruppe bei Annahme, Widerruf und Ablauf (Token-Hash, Status, Zeitstempel bleiben). Neuer Befehl `app:invites:expire` (täglich per Cron, in `docs/09-backup.md` dokumentiert) läuft nie aufgerufene offene Einladungen ab und anonymisiert sie.
  - Einladungsversand löscht die Einladung bei Mailfehler wieder (kein verwaister Pending-Datensatz); Controller zeigt generische Fehlermeldung `groups.invite.unavailable` für „Konto existiert/pending existiert“ (keine E-Mail-Enumeration), `groups.invite.send_failed` bei Versandfehler. Fehlende Status-Übersetzungen (`accepted`/`expired`/`revoked`) ergänzt.
  - Bei Annahme wird eine inzwischen archivierte Gruppe nicht zugewiesen.
  - Datenschutztexte präzisiert: `data_email` trennt System-Mails von Manager-ausgelösten Mails und stellt klar, dass nur die im Zugangsdaten-Formular eingegebene Adresse nicht gespeichert wird; `data_invite` nennt Zweck, Herkunft, Sichtbarkeit offener Einladungen, Anonymisierung und Rechtsgrundlage Art. 6(1)(b)+(f); `data_account` nennt Gruppenzuordnung auch für eingeladene Konten und die Sichtbarkeit der E-Mail eingeladener Mitglieder; `retention_text` ergänzt Einladungs-Anonymisierung. Einladungs-Mail enthält Datenschutz-Link und Hinweis für unerwartete Einladungen; „Kontodaten“-Legende und „nur einmal einlösbar“ präzisiert.
  - Doku: `docs/03` beschreibt den 256-Bit-Zufallstoken (nur SHA-256-Hash gespeichert) statt „signiertem Link“; Abweichung zu Regel-43-Formulierung im Entscheidungslog festgehalten.
  - Tests ergänzt: Anonymisierung, Expire-Command, Mailfehler-Cleanup, starke Passwortregel getrennt, archivierte Gruppe, fremde Einladungsliste nicht sichtbar, ungültiges CSRF beim Widerruf.
- **Kontext/Grund:** Befunde aus Code-Review und zwei unabhängigen Inhalts-Reviews zu Block 18.
- **Konsequenzen:** `composer check` grün (374 Tests / 4569 Assertions); vor Livegang Cron für `app:invites:expire` einrichten und Rechtstexte wie dokumentiert von Gerde prüfen.

## 2026-12-30 – Block 18: Freigabe durch Gerde + Start Block 19

- **Entscheidung:** Block 18 (Einladungen per Arbeits-E-Mail) ist durch Gerde freigegeben; Merge nach Branch/PR/CI. Gerde hat direkt den nächsten Block beauftragt: Block 19 – Gruppen-Fortschrittsübersicht.
- **Kontext/Grund:** Freigabe durch Gerde am 2026-12-30 nach manuellen Tests und abgeschlossenen Code-/Inhalts-Reviews.
- **Konsequenzen:** Block 19 folgt als eigener Branch/PR; Cron für `app:invites:expire` bleibt Vor-Livegang-Aufgabe.

## 2026-12-30 – Block 19: Gruppen-Fortschrittsübersicht (Scope/Design)

- **Entscheidung:** Auf der Gruppendetailseite `/groups/{id}` (nur Manager/Admin per Voter) zeigt `GroupProgressService` je Mitglied (verwaltet oder eingeladen) Versuche, bearbeitete, bestandene und offene Übungen sowie die letzte Aktivität (spätester Versuch im veröffentlichten Pool oder letzter Login). Pool = veröffentlichte Übungen in veröffentlichten Lektionen aktiver Berufe (gleiche Regeln wie `/progress`). Hinweis in der UI: nur Lernfortschritt, keine weiteren Profildaten (Regel 37). Datenschutzerklärung `data_learning` um die Sichtbarkeit für Gruppen-Manager/Admins ergänzt.
- **Kontext/Grund:** Gerde hat nach Block-18-Freigabe direkt Block 19 beauftragt; docs/04 sieht eine Fortschritts-Übersicht pro Gruppe/Mitglied vor.
- **Alternativen:** Eigene Fortschrittsseite pro Gruppe (statt Abschnitt auf der Gruppendetailseite); Attempts auf allen (auch unveröffentlichten) Übungen zählen; zusätzliche Profildaten (bewusst nicht, Datensparsamkeit).
- **Konsequenzen:** Manager sehen aggregierten Lernfortschritt ihrer Gruppenmitglieder; keine Noten/Detailprofile; Uploads folgen als eigener Block. Rechtstexte vor Livegang weiterhin von Gerde zu prüfen.

## 2026-12-30 – Block 19: Korrekturen nach Code-/Inhalts-Reviews

- **Entscheidung:** `privacy.data_learning` präzisiert (Lernfortschrittsdaten der Mitglieder eigener Gruppen; Admins aller Gruppen; Klartext: Anzahl Versuche, bearbeitete, bestandene und noch nicht bestandene Übungen, letzte Aktivität = späterer Wert aus Übungsversuch oder Login); `last_updated` auf 30.12.2026 gesetzt; UI-Hinweis `groups.progress.note` auf die Übersicht bezogen; Label `groups.progress.attempts` = „Versuche (gesamt)“ / "Attempts (total)"; Tippfehler in docs/08 korrigiert; Service-Test um Mitglied ohne Versuch/Login ergänzt; Controller-Test an Hinweistext angepasst.
- **Kontext/Grund:** Befunde aus Code-Review und zwei unabhängigen Inhalts-Reviews zu Block 19.
- **Konsequenzen:** `composer check` grün (377 Tests / 4619 Assertions); Rechtstexte vor Livegang weiterhin von Gerde zu prüfen; Performance-Optimierung (N+1) für spätere Skalierung offen.

## 2026-12-30 – Block 19: Freigabe durch Gerde + Start Block 20

- **Entscheidung:** Block 19 (Gruppen-Fortschrittsübersicht) ist durch Gerde freigegeben; Merge nach Branch/PR/CI. Gerde hat direkt den nächsten Block beauftragt: Block 20 – Upload-Eingang (privater Datei-Upload).
- **Kontext/Grund:** Freigabe durch Gerde am 2026-12-30 nach manuellen Tests und abgeschlossenen Code-/Inhalts-Reviews.
- **Konsequenzen:** Block 20 folgt als eigener Branch/PR; Aufgaben-Erstellung aus Uploads (manuell) bleibt eigener Block.

## 2026-12-30 – Block 20: Upload-Eingang (Scope/Design)

- **Entscheidung:** Privater Upload-Eingang für eingeloggte Nutzer (alle Rollen inkl. verwalteter Konten): `Upload`-Entity mit Status-Enum, Speicherung außerhalb des Webroots unter UUID-Namen (`var/uploads/`, `app.upload_dir`), Validierung MIME + Endung (nur JPG/PNG/WebP/PDF), max. 10 MB (`app.upload_max_bytes`), Kontingent 20 aktive Uploads (`app.upload_user_quota`), Rate-Limit `uploads` 20/Std. pro Nutzer, Pflicht-Rechtebestätigung inkl. Hinweis „Namen schwärzen“ und „keine Original-IHK-Aufgaben“. Metadaten werden ohne GD/Imagick per reinem PHP entfernt (`UploadSanitizer`: JPEG APP1–APP15/Kommentare, PNG tEXt/eXIf/iTXt/zTXt/tIME, WebP EXIF/XMP inkl. VP8X-Flags/Riff-Größe; PDF unverändert). Zugriff über `UploadVoter` nur Uploader + Moderatoren/Gruppen-Manager/Admins; Download nur als Attachment über `/uploads/{id}/file`; `UploadStorage::path` verhindert Pfad-Traversal. Datenschutzerklärung `data_uploads` ergänzt.
- **Kontext/Grund:** Gerde hat nach Block-19-Freigabe direkt Block 20 beauftragt; Regeln 38–40 (Uploads niemals öffentlich, Validierung, Rechteklärung, EXIF-Entfernung) und docs/04 Upload-Feldmodell.
- **Alternativen:** GD/Imagick-Erweiterung im Container nachrüsten (Re-Encoding, höherer Aufwand/Qualitätsverlust) – verworfen zugunsten Metadaten-Stripping ohne Re-Encoding; Virenscan/ClamAV erfolgt vor Livegang; Moderations-Queue/Sortierung und Aufgaben-Erstellung als eigener Block.
- **Konsequenzen:** Uploads sind privat und nur berechtigt abrufbar; keine KI-Verarbeitung in diesem Block. Vor Livegang Virenscan/Datenschutz (Regel 37/41) und Löschkonzept prüfen.

## 2026-12-30 – Block 20: Korrekturen nach Code-/Inhalts-Reviews

- **Entscheidung:**
  - Upload-Verzeichnis ist jetzt umgebungsgetrennt (`var/uploads/<env>`, analog Sessions), damit Test-Resets keine Dev-Uploads löschen.
  - Docker-Stack an 10-MB-Limit angepasst: nginx `client_max_body_size 12m`, PHP `upload_max_filesize/post_max_size = 12M` (`docker/php/uploads.ini`, im Dockerfile kopiert); Container auf dem Server neu gebaut/recreated und Werte geprüft.
  - `UploadStorage::path` akzeptiert nur gültige UUID-Namen (Traversal-/`.`/`..`-Schutz) mit Test; `UploadSanitizer` verlangt bei JPEG Bilddaten (SOS/EOI) und bei PDF `%%EOF`; Tests ergänzt.
  - Texte präzisiert: `privacy.data_uploads` (zugeordnete bearbeitende Person, Rechtsgrundlage lit. b für Upload-Bereitstellung + lit. f für Prüfung/Qualitätssicherung, Freiwilligkeit, Speicherdauer-Kriterium, alle Gruppen-Manager); `terms.scope_text` nennt Upload-Eingang als vorhandene Funktion; UI-Texte (Rollen benannt, neutrale Formulierung, „Hochgeladene Dateien“, Status „In Aufgabe übernommen“, Rechte-Checkbox, Quota-/Größenmeldungen), Datum/Dateigröße localeabhängig.
  - Hinweis für späteres Löschkonzept: `ON DELETE CASCADE` auf `upload.uploaded_by_id` löscht nur DB-Zeilen, nicht die Dateien auf Disk (Cleanup nötig).
- **Kontext/Grund:** Befunde aus Code-Review und zwei unabhängigen Inhalts-Reviews zu Block 20.
- **Konsequenzen:** `composer check` grün (393 Tests / 4861 Assertions); auf dem Server PHP/Nginx-Limits 12M verifiziert; vor Livegang Virenscan/Löschkonzept und Rechtstexte durch Gerde prüfen.

## 2026-12-30 – Block 20: Upload-Verzeichnis-Berechtigung (www-data) & Test-Isolation

- **Entscheidung:** Test-Uploads schreiben nach `var/uploads_test/<env>` (`when@test` in `config/services.yaml`), damit Testläufe (als root im Container) kein root-eigenes `var/uploads` mit Modus 0770 hinterlassen, das den PHP-FPM-Benutzer `www-data` (UID 82) beim Anlegen von `var/uploads/dev` blockiert. Auf dem Server wurde das fehlerhafte root-eigene `var/uploads` entfernt und `var/uploads/dev` mit Besitzer `www-data:www-data` (0770) angelegt; Schreibtest als `www-data` OK. Für Livegang muss `var/uploads/prod` entsprechend für `www-data` beschreibbar sein (in AGENTS.md dokumentiert).
- **Kontext/Grund:** Gerde meldete beim Upload im Dev-Betrieb `ErrorException: Warning: mkdir(): Permission denied` in `UploadStorage::ensureDirectory()`.
- **Konsequenzen:** Upload im Dev funktioniert wieder; `composer check` grün (393 Tests / 4861 Assertions); Deployment-Hinweis für `var/uploads/<env>` ergänzt.

## 2026-12-30 – Block 20: Freigabe durch Gerde + Start Block 21

- **Entscheidung:** Block 20 (Upload-Eingang) ist durch Gerde freigegeben; Merge nach Branch/PR/CI. Gerde hat direkt Block 21 beauftragt: Admin-Upload-Übersicht/Review, Sortierung und Aufgaben-Erstellung aus Uploads.
- **Kontext/Grund:** Gerde wies darauf hin, dass die Admin-Sicht/Review-Queue und die Aufgaben-Erstellung aus Uploads noch fehlen; diese sind als Block 21 vorgesehen und nun beauftragt.
- **Konsequenzen:** Block 21 folgt als eigener Branch/PR; Upload-Feldmodell wird um Profession/Topic und `Exercise.createdFromUpload` erweitert; vor Livegang Virenscan/Löschkonzept/Rechtstexte weiterhin offen.

## 2026-12-30 – Block 21: Admin-Upload-Übersicht, Review & Aufgaben aus Uploads

- **Entscheidung:** `/admin/uploads` ist für Moderatoren, Gruppen-Manager und Admins zugänglich (eigene `access_control`-Regel `^/admin/uploads` mit `[ROLE_MODERATOR, ROLE_GROUP_MANAGER]` plus `#[IsGranted(Expression)]`; übrige `/admin`-Routen bleiben Moderatoren/Admins vorbehalten). Detailseite `/admin/uploads/{id}` bietet Download, manuelle Kategorisierung (Beruf/Thema), Zuweisung an aktive Mitarbeitende (`User::isStaff()`, `UserRepository::findActiveStaff()`) und Workflow-Aktionen (`new → in_review`, `rejected` mit Begründung Pflicht, `archived`; alle POST-Aktionen mit CSRF). Abgelehnter Upload zeigt Begründung beim Uploader unter `/uploads`. „Aufgabe aus Upload erstellen“ öffnet `/admin/exercises/new?upload={id}` (Gruppen-Manager sehen den Button nicht und haben keinen Zugriff auf `/admin/exercises`), befüllt das Thema vor und setzt `Exercise.createdFromUpload`; beim Erstellen wird der Upload von `new` auf `in_review` gesetzt. Beim Veröffentlichen der Aufgabe (Admin-UI und `app:exercises:publish`) wird der Upload auf `converted` gesetzt. Herkunft ist in Übungsliste, Bearbeiten und History verlinkt. Migration `Version20261230110000` ergänzt `Upload.profession/topic` und `Exercise.createdFromUpload`; `Upload.updatedAt` wird bei Änderungen fortgeschrieben.
- **Kontext/Grund:** Gerde beauftragte nach Block-20-Freigabe direkt Block 21 (Admin-Übersicht/Review-Queue, Sortierung/Kategorisierung, Aufgaben-Erstellung aus Uploads); Feldmodell und Workflow sind in `docs/04-datenmodell.md` beschrieben.
- **Konsequenzen:** `composer check` grün (405 Tests / 5223 Assertions, PHPStan max, CS-Fixer 0 Fixes, Schema-Validate); Upload-Review und Aufgaben-Erstellung funktionieren serverseitig abgesichert, Gruppen-Manager können prüfen/kategorisieren, aber keine Aufgaben anlegen. Offen vor Livegang: Virenscan/Löschkonzept für Upload-Dateien, Rechtstexte, Dashboard-Zähler und KI-Verarbeitung (ADR).

## 2026-12-30 – Block 21: Korrekturen nach Code- und Inhalts-Reviews

- **Entscheidung:** Code-Review-Befunde behoben: Gruppen-Manager sehen auf der Upload-Detailseite keine verknüpften Aufgaben-Daten/Links mehr (Abschnitt und Controller-Abfrage nur für `ROLE_MODERATOR`); `UploadWorkflow::markConverted()` erlaubt nur `new`/`in_review`/`converted` und lässt `reviewNote` unangetastet (bei abgelehntem/archiviertem Quell-Upload bricht die Aufgaben-Veröffentlichung in UI und CLI mit Fehlermeldung ab); CLI-Tests für `converted` sowie Fehlerfall ergänzt; N+1 in Übungsliste (`createdFromUpload`) und eigener Upload-Liste (`profession`/`topic`) beseitigt; `findActiveStaff()` filtert Rollen/aktiv in der Query; aktuell zugewiesene (auch inaktive) Person bleibt in der Zuordnungsauswahl erhalten und wird beim Speichern unverändert beibehalten, neue Zuweisungen nur an aktive Mitarbeitende; Fehler-Fallback mit falscher Übersetzungs-Domain entfernt; UI-Hinweis für neue Uploads an tatsächliches Verhalten angepasst. Datenschutzerklärung `data_uploads` (DE/EN) um Kategorie, Mehrfach-Verknüpfung zu erstellten Aufgaben, Uploader-Sicht, präzisierte Zwecke/Rechtsgrundlagen, Rechteerklärung (Zeitstempel), Datei-Pflicht/optionale Notiz und Speicherdauer ohne Routine-Löschung ergänzt; `docs/04-datenmodell.md` beschreibt `converted` als „Aufgabe veröffentlicht“.
- **Kontext/Grund:** Frischer Code-Review (FIXES-REQUIRED mit P2/P3-Befunden) sowie zwei unabhängige Inhalts-Reviews zum geänderten Datenschutzabschnitt.
- **Konsequenzen:** `composer check` grün (409 Tests / 5334 Assertions); beide Inhalts-Reviews nach Überarbeitung **OK**; Gruppen-Manager bleiben auf Review/Kategorisierung beschränkt, Aufgaben-Editor und verknüpfte Aufgaben-Daten bleiben Moderatoren/Admins vorbehalten. Offen vor Livegang: Löschkonzept/Virenscan für Uploads, Rechtstexte abschließend durch Gerde prüfen.

## 2026-12-30 – Block 21: Inline-Vorschau für Uploads (Wunsch von Gerde)

- **Entscheidung:** Zusätzlich zum Attachment-Download (`/uploads/{id}/file`) gibt es die Route `/uploads/{id}/preview` mit gleichem `UploadVoter`-Schutz (Uploader, Moderatoren, Gruppen-Manager, Admins) und `Content-Disposition: inline` nur für JPG/PNG/WebP/PDF (`Cache-Control: private, no-store`; andere MIME-Typen liefern 404). Auf der Admin-Detailseite werden Bilder inline angezeigt; PDFs werden wegen der globalen Sicherheitsheader (`X-Frame-Options: DENY`, `frame-ancestors 'none'`) nicht eingebettet, sondern über „In neuem Tab öffnen“ im Browser-Viewer angezeigt. „Ansehen“-Links ergänzt in `/uploads` und `/admin/uploads`.
- **Kontext/Grund:** Gerde fragte an, ob man Uploads auch ansehen kann, ohne sie immer herunterzuladen.
- **Konsequenzen:** `composer check` grün (411 Tests / 5384 Assertions); Download bleibt unverändert als Attachment, Vorschau ist ebenfalls nur für Berechtigte zugänglich; PDFs mit möglichem eingebettetem JavaScript werden nur im Browser-Viewer in neuem Tab geöffnet, nicht im Seitenkontext eingebettet. Keine Änderung an gespeicherten Daten oder Rechtstexten (Zugriffsgruppe unverändert).

## 2026-12-30 – Block 21: Bildvorschau als Modal statt dauerhaft sichtbar (Feedback Gerde)

- **Entscheidung:** Die zuvor eingebettete Bildvorschau auf `/admin/uploads/{id}` wurde entfernt. Bilder haben dort jetzt einen Button „Vorschau“ (EN „Preview“), der das Bild in einem nativen `<dialog>`-Modal öffnet (Stimulus-Controller `preview_modal_controller.js`; Bild-`src` wird erst beim Öffnen gesetzt, Schließen per Button/Backdrop/Escape). PDFs behalten den Button „In neuem Tab öffnen“; die Listen-Links „Ansehen“ bleiben als Vorschau in neuem Tab erhalten. Unbenutzte Übersetzungen (`preview_title`, `preview_pdf_hint`) entfernt, `preview_button`/`preview_close` ergänzt.
- **Kontext/Grund:** Gerde fand das Öffnen in neuem Tab gut, wollte aber die dauerhaft angezeigte Bildvorschau nicht, sondern einen Vorschau-Button mit Modal.
- **Konsequenzen:** `composer check` grün (411 Tests / 5388 Assertions); Bild bleibt bis zum Klick ungeladen, Vorschau-Route und Zugriffsschutz unverändert; Doku (`AGENTS.md`, `README.md`, `docs/08-rebuild-plan.md`) angepasst.

## 2026-12-31 – Block 21: Vorschau-Button funktionierte nicht (Dev-Assets/CSP-Fix)

- **Entscheidung:** Ursache für den wirkungslosen „Vorschau“-Button behoben: (1) Auf dem Server lagen noch kompilierte Prod-Assets unter `public/assets` (inkl. `importmap.json`); `ImportMapGenerator` bevorzugt diese Datei, daher fehlte der neue Controller `preview_modal_controller.js` in der ausgelieferten Importmap. `public/assets` auf dem Dev-Server entfernt und Container-Cache geleert. (2) `assets/app.js` importierte `./styles/app.css`; AssetMapper mappt CSS-Imports auf `data:application/javascript,`, was die CSP (`script-src 'self' 'nonce-…'`) blockierte und damit das gesamte App-Modul inkl. Stimulus-Start verhinderte. CSS-Import aus `assets/app.js` entfernt (CSS wird bereits per `<link rel="stylesheet" href="{{ asset('styles/app.css') }}">` in `base.html.twig` geladen). Im Browser verifiziert: Importmap enthält `preview_modal_controller.js`, keine Konsolenfehler, Klick auf „Vorschau“ öffnet das `<dialog>` und lädt `/uploads/{id}/preview`.
- **Kontext/Grund:** Gerde meldete, dass der Vorschau-Button nicht funktioniert.
- **Konsequenzen:** Button/Modal funktioniert im Dev-Betrieb; zugleich funktionieren die übrigen Stimulus-Controller (Theme, Confirm, Exercise-Options) wieder zuverlässig, da `app.js` nicht mehr an der CSP scheitert. Hinweis in `AGENTS.md` ergänzt: nach `asset-map:compile`/Prod-Smoke `public/assets` im Dev entfernen und kein CSS per JS importieren. `composer check` bleibt grün (411 Tests / 5388 Assertions).

## 2026-12-31 – Block 21: „In neuem Tab öffnen“ zusätzlich zum Vorschau-Button bei Bildern

- **Entscheidung:** Auf `/admin/uploads/{id}` haben Bild-Uploads nun wieder beide Aktionen: den „Vorschau“-Button (öffnet das Modal) und zusätzlich „In neuem Tab öffnen“ (Vorschau-Route als Top-Level-Tab). PDFs behalten „In neuem Tab öffnen“.
- **Kontext/Grund:** Gerde fragte, ob der „In neuem Tab öffnen“-Button weggefallen sei; er hatte das Öffnen in neuem Tab positiv bewertet und wollte es zusätzlich zum Modal behalten.
- **Konsequenzen:** Test für Bild-Detailseite prüft beide Links; `AGENTS.md` angepasst; `composer check` grün (411 Tests / 5391 Assertions).

## 2026-12-31 – Block 21: Gestaltete Bildansicht im neuen Tab (`/uploads/{id}/view`)

- **Entscheidung:** Für Bilder zeigt „In neuem Tab öffnen“ (Admin-Detailseite und „Ansehen“-Links in `/uploads`/`/admin/uploads`) nicht mehr die rohe Bilddatei, sondern die HTML-Ansicht `/uploads/{id}/view`: Titel/Dateiname, Dateityp/Größe, Buttons „Original öffnen“ (rohe `/preview`-Route) und „Herunterladen“, Bild zentriert in einem Rahmen auf hellem/dunklem Hintergrund (max. 80vh, responsive, `Cache-Control: private, no-store`). Die Modal-Vorschau nutzt weiterhin die rohe Route `/uploads/{id}/preview`; PDFs leiten von `/view` auf `/preview` um und werden im Browser-PDF-Viewer geöffnet. Zugriffsschutz bleibt `UploadVoter::VIEW`.
- **Kontext/Grund:** Gerde fragte, ob die Ansicht im neuen Tab schöner geht; die rohe Bilddatei wirkte im Browser ohne Kontext/Rahmen.
- **Konsequenzen:** `templates/uploads/view.html.twig` ergänzt, `containerWidth` für `app_upload_view` auf `max-w-5xl`, EN/DE-Übersetzung `uploads.view.open_original`; Tests für Ansicht, 403/404, PDF-Redirect und Links ergänzt; `composer check` grün (411 Tests / 5403 Assertions).

## 2026-12-31 – Block 21: „Prüfung starten“ weist startende Person automatisch zu

- **Entscheidung:** `UploadWorkflow::startReview(Upload $upload, ?User $reviewer = null)` weist den Upload der übergebenen Person zu, wenn `assignedTo` noch leer ist; eine bestehende Zuweisung bleibt unverändert. Die Reviewer-Person muss aktiv und Staff sein (`InvalidUploadAssignmentException` sonst). `AdminUploadController::startReview` übergibt den angemeldeten Nutzer; `AdminExerciseController::new` übergibt beim automatischen Start der Prüfung (Upload-Status `new`) ebenfalls den anlegenden Nutzer.
- **Kontext/Grund:** Gerde startete die Prüfung und erwartete, dass der Upload ihm zugewiesen wird; zuvor blieb „Zugeordnet an“ auf „Nicht zugeordnet“.
- **Konsequenzen:** Neue Prüfungen/Aufgaben-Erstellungen aus `new` sind automatisch der startenden Person zugeordnet; bestehende Uploads in `in_review` ohne Zuweisung können einmalig über das Zuordnungsformular zugewiesen werden. Tests für Auto-Zuweisung, Erhalt bestehender Zuweisung und Nicht-Staff-Ablehnung ergänzt; `composer check` grün (412 Tests / 5423 Assertions).

## 2027-01-01 – Block 21: Freigabe durch Gerde + Label „In neuem Tab öffnen“ + Start Block 22

- **Entscheidung:** Gerde hat Block 21 freigegeben und beauftragt, danach mit dem nächsten Block (Block 22) weiterzumachen. Label `uploads.preview` von „Ansehen“/„View“ auf „In neuem Tab öffnen“/„Open in new tab“ geändert (gilt für `/uploads` und `/admin/uploads`; Admin-Detailseite hatte bereits `preview_open`). Merge von Block 21 nach Branch/PR/CI.
- **Kontext/Grund:** Gerde wünschte das Label „Ansehen“ als „In neuem Tab öffnen“; danach Übergang zu Block 22.
- **Konsequenzen:** `composer check` grün (412 Tests / 5425 Assertions); Block 21 freigegeben/gemergt; Block 22 wird als eigener Branch/PR umgesetzt (Scope wird nach Plan/Abstimmung festgelegt).

## 2027-01-01 – Block 22: Freitext-Aufgaben (Musterlösung, Selbstbewertung)

- **Entscheidung:** Neuer `ExerciseType::Freetext`; `Exercise.sampleSolutionMarkdown` und `ExerciseRevision.sampleSolutionMarkdown` (nullable TEXT, Migration `Version20270101100000`) werden in allen Revisionen/Snapshots (inkl. Pending Change, Revert, Promote) mitgeführt. Admin-Editor: Musterlösung als Pflichtfeld bei Freitext, Antwortoptionen werden nur für MC validiert/gespeichert (manuelle Optionsprüfung im DTO statt `Assert\Valid`). YAML-Import: `type: freetext` verlangt `sampleSolution`, ignoriert Optionen; bestehende veröffentlichte Aufgaben werden als Pending Revision vorgemerkt. Quiz-UI: Textarea-Antwort (Pflicht, max. 5.000 Zeichen); nach Abgabe wird `Attempt` mit Score 0 und `selfAssessed=false` gespeichert und Musterlösung + Erklärung angezeigt; Selbstbewertung „richtig“/„falsch“ (100/0) über `POST /learn/.../exercises/{slug}/attempts/{id}/assess` mit CSRF, nur eigener Versuch; bereits bewertete Versuche werden nicht erneut geändert. Fortschritt nutzt bestehende `Attempt.score`/`passed`-Auswertung. Historie zeigt die Musterlösung.
- **Kontext/Grund:** Gerde hat als Block 22 „Freitext-Aufgaben“ gewählt; `docs/04-datenmodell.md` sieht `sampleSolutionMarkdown` als Selbstvergleich ohne Auto-Bewertung vor; `docs/01-projektplan.md` nennt Freitext mit Musterlösung als nächsten Phase-2-Aufgabentyp.
- **Alternativen:** Automatische Bewertung per KI (Datenschutz-ADR offen, nicht MVP) oder reine Selbsteinschätzung ohne Fortschrittswertung (verworfen zugunsten einheitlichem `Attempt`-Modell).
- **Konsequenzen:** `composer check` grün (420 Tests / 5647 Assertions); Freitext ist vollständig in Editor, Import, Quiz, Fortschritt und Historie integriert; Karteikarten folgen als eigener Block.

## 2027-01-01 – Block 22: Korrekturen nach Code- und Inhalts-Reviews

- **Entscheidung:** Freitext-Versuche werden im `Attempt.answer`-JSON mit `kind: "freetext"` gekennzeichnet; `Attempt::isFreetext()`/`matchesExerciseType()` und ein Guard in `selfAssess()` verhindern, dass alte MC-Versuche nach einem Typwechsel Musterlösung/Assess-Formular öffnen oder bewertet werden; `ExerciseController::show` blendet nicht passende Versuche aus, `assess` lehnt sie mit 404 ab. `Exercise::updateContent()` verlangt `type` und `sampleSolutionMarkdown` nun explizit (kein stilles Löschen mehr). `McScoringService` prüft Freitext vor der Optionsprüfung. Datenschutzerklärung `privacy.data_learning` (DE/EN) nennt Freitext-Antworten samt Selbstbewertung und stellt klar, dass Gruppen-Manager und Admins nur aggregierte Lernfortschrittsdaten ohne einzelne Antworten sehen; `terms.scope_text` nennt Multiple-Choice- und Freitext-Übungen; `docs/04-datenmodell.md` um Snapshot-Feld und Attempt-JSON-Schema ergänzt. Tests für Revisionen/Publish/Revert/Promote mit Musterlösung, Typwechsel MC↔Freitext, Doppelbewertung, fremde/ungültige Assess-Aufrufe, Import-Typwechsel und Scoring-Reihenfolge ergänzt.
- **Kontext/Grund:** Frischer Code-Review (FIXES-REQUIRED mit P2/P3-Befunden) sowie zwei unabhängige Inhalts-Reviews zu den geänderten Rechtstexten.
- **Konsequenzen:** `composer check` grün (425 Tests / 5783 Assertions); beide Inhalts-Reviews nach Überarbeitung **OK**; Freitext-Aufgaben sind sicher gegen Typwechsel-Altversuche und rechtlich dokumentiert; Karteikarten folgen als eigener Block.

## 2027-01-01 – Block 22: KI-Bewertung für Freitext-Aufgaben vorerst zurückgestellt

- **Entscheidung:** Die Freitext-Bewertung bleibt in Block 22 bei der Selbstbewertung (Vergleich mit Musterlösung, richtig/falsch = 100/0). Eine KI-Bewertung (lokales Ollama/kleines Modell oder Cloud-API) wird vorerst nicht eingebaut; Gerde möchte das erst vor einem echten Livegang prüfen/entscheiden. Keine Änderung an Block-22-Code oder Rechtstexten.
- **Kontext/Grund:** Gerde fragte nach KI-Bewertung und Kosten/Risiken; nach Abwägung von Modelllizenz (Qwen 3B Research License vs. 7B Apache 2.0), CPU-Laufzeit, Qualitätsrisiko und Datenschutztransparenz entschied er, das Thema später anzugehen.
- **Alternativen:** Lokales Ollama mit Qwen2.5 7B (Apache 2.0) oder Cloud-API (AVV/Rechtsgrundlage nötig) – zurückgestellt.
- **Konsequenzen:** Aktueller Stand bleibt unverändert (425 Tests / 5783 Assertions); bei einem späteren Livegang kann eine KI-Bewertung als eigener Block mit Datenschutz-ADR und Transparenzentscheidung ergänzt werden.

## 2027-01-01 – Block 22: Freigabe durch Gerde + Start Block 23 (Karteikarten-Aufgaben)

- **Entscheidung:** Gerde hat Block 22 (Freitext-Aufgaben mit Selbstbewertung, ohne KI-Bewertung) freigegeben und beauftragt, mit dem nächsten Block weiterzumachen. Block 23 sind Karteikarten-Aufgaben (nächster Phase-2-Aufgabentyp laut `docs/01-projektplan.md`). Merge Block 22 nach Branch/PR/CI.
- **Kontext/Grund:** Freigabe nach Code-Review, zwei Inhalts-Reviews der Rechtstexte und Entscheidung, die KI-Bewertung vorerst zurückzustellen.
- **Konsequenzen:** Block 22 wird gemergt; Block 23 folgt als eigener Branch/PR; Tests/CI bleiben grün.

## 2027-01-01 – Block 23: Karteikarten-Aufgaben

- **Entscheidung:** Neuer `ExerciseType::Flashcard`; zur Vereinfachung werden keine eigenen Spalten angelegt, sondern `questionMarkdown` als Vorderseite und `explanationMarkdown` als Rückseite genutzt (Admin-Formular zeigt einen Hinweis; `sampleSolutionMarkdown`/Optionen werden bei Karteikarten ignoriert/geleert). YAML-Import akzeptiert `type: flashcard` mit `question`/`explanation` und ignoriert Optionen/Musterlösung. Quiz-UI: Vorderseite wird gezeigt; „Rückseite anzeigen“ lädt `?reveal=1` und zeigt die Rückseite mit Selbstbewertung „Gewusst/Nicht gewusst“; `POST /learn/.../exercises/{slug}/flashcard/assess` legt mit CSRF einen `Attempt` (`answer.kind = flashcard`, `answer.known`, Score 100/0) an. `Attempt::isFlashcard()`/`matchesExerciseType()` verhindern, dass alte/fremde Versuche nach Typwechsel als Ergebnis erscheinen; `ExerciseController::findResultAttempt()` filtert generisch. Fortschritt/Übungsliste nutzen bestehende Score/Passed-Aggregation; noch ohne Spaced Repetition.
- **Kontext/Grund:** Nächster Phase-2-Aufgabentyp laut `docs/01-projektplan.md` nach Freitext (Block 22); Gerde beauftragte im Anschluss an die Block-22-Freigabe den nächsten Block.
- **Alternativen:** Eigene Spalten `frontMarkdown`/`backMarkdown` (zusätzliche Migration/Doppelfelder; verworfen zugunsten Wiederverwendung von Frage/Erklärung); sofortige Spaced-Repetition-Planung (Phase 3, nicht MVP).
- **Konsequenzen:** `composer check` grün (432 Tests / 5926 Assertions); Karteikarten sind vollständig in Editor, Import, Quiz und Fortschritt integriert; Datenschutz-/Nutzungsbedingungen-Texte um Karteikarten-Selbstbewertung ergänzt (Inhalts-Reviews vor Freigabe).

## 2027-01-01 – Block 23: Korrekturen nach Code-/Inhalts-Reviews + Fortschrittsfilter

- **Entscheidung:** `ProgressService` und `GroupProgressService` ignorieren Versuche, deren `Attempt::matchesExerciseType()` nicht zum aktuellen Aufgabentyp passt (alte MC-/Freitext-/Karteikarten-Versuche nach einem Typwechsel zählen nicht mehr in Fortschritt/Übersicht); Tests in beiden Service-Tests ergänzt. Rechtstexte `privacy.data_learning` und `terms.scope_text` präzisiert: Karteikarten-Selbstbewertung ausdrücklich genannt, Manager/Admins sehen nur aggregierte Daten und weder einzelne Antworten noch Selbstbewertungen; beide unabhängigen Inhalts-Reviews nach Überarbeitung OK.
- **Kontext/Grund:** Code-Review (FREIGABE-OK mit P3-Hinweis auf Fortschritt) und zwei Inhalts-Reviews zu den Rechtstexten.
- **Konsequenzen:** `composer check` grün (434 Tests / 5947 Assertions); Fortschritt und Ergebnisanzeige sind nach Typwechsel konsistent; Karteikarten-Aufgaben bereit zur Freigabe.

## 2027-01-01 – Navbar: „Uploads prüfen“ entfernt (Admin-Bereich bleibt Zugang)

- **Entscheidung:** Der separate Navbar-Link „Uploads prüfen“/„Review uploads“ in `templates/base.html.twig` und die Übersetzung `nav.upload_review` wurden entfernt. Moderatoren/Admins erreichen die Upload-Übersicht weiter über „Admin“ → Admin-Navigation „Uploads“; Gruppen-Manager ohne Moderator-Rechte sehen „Admin“ und landen direkt auf `/admin/uploads` (einziger Admin-Bereich für sie).
- **Kontext/Grund:** Gerde wies darauf hin, dass die Upload-Prüfung ohnehin im Admin-Bereich liegt und der zusätzliche Navbar-Reiter überflüssig ist.
- **Konsequenzen:** Navbar für alle Rollen aufgeräumt; Zugriff für Gruppen-Manager bleibt erhalten; `composer check` grün (434 Tests / 5952 Assertions).

## 2027-01-01 – Admin-Übungsformular: Bereiche passen sich dem Aufgabentyp an

- **Entscheidung:** Neuer Stimulus-Controller `exercise_type_controller.js` steuert im Admin-Übungsformular die Sichtbarkeit der typabhängigen Bereiche: Antwortoptionen nur bei `mc_single`/`mc_multiple`, Musterlösung nur bei `freetext`, Flashcard-Hinweis nur bei `flashcard`. Die Initialwerte werden serverseitig in Twig gesetzt (hidden je nach aktuellem Typ), damit auch ohne JavaScript der korrekte Bereich sichtbar ist; serverseitige Validierung/Leeren unpassender Felder bleibt unverändert.
- **Kontext/Grund:** Gerde wünschte, dass beim Anlegen/Bearbeiten nur die Felder ausgefüllt werden können/müssen, die für die gewählte Aufgabenart benötigt werden.
- **Konsequenzen:** Weniger Verwirrung im Editor; Tests prüfen Data-Controller/Targets und Initial-Hidden-Zustände für MC, Freitext und Karteikarte; `composer check` grün (435 Tests / 5979 Assertions).

## 2027-01-01 – Admin-Übungsformular: Korrektur nach Recheck (versteckte Pflichtfelder)

- **Entscheidung:** `ExerciseOptionType` setzt das Textfeld nicht mehr auf HTML-`required` (Pflichtprüfung erfolgt weiterhin serverseitig im DTO bzw. per Callback). `exercise_type_controller.js` deaktiviert beim Ausblenden eines Bereichs alle enthaltenen Formular-Controls (`input`, `select`, `textarea`, `button`) und aktiviert sie beim Einblenden wieder, damit ausgeblendete Felder weder Browser-Validierung blockieren noch mitgesendet werden. Test prüft fehlendes `required` am Optionsfeld.
- **Kontext/Grund:** Code-Recheck-Befund: Ausgeblendete Optionsfelder mit `required` blockierten das Absenden von Freitext-/Karteikarten-Formularen im Browser.
- **Konsequenzen:** Formular lässt sich für alle Aufgabentypen im Browser absenden; serverseitige Validierung unverändert; `composer check` grün (435 Tests / 5980 Assertions).

## 2027-01-01 – Veröffentlichte Übung: Lektion nachträglich änderbar

- **Entscheidung:** Die Lektion einer veröffentlichten Übung ist im Admin-Editor nicht mehr gesperrt; eine Lektionsänderung wird sofort übernommen (ohne Pending Revision), da sie organisatorisch ist und die bestehende Fortschrittszuordnung über die Exercise-UUID erhalten bleibt. Das Thema bleibt weiterhin gesperrt. Neuer Flash `admin.flash.exercise_lesson_updated` („Lektion aktualisiert.“); Hinweistext `admin.exercises.locked_hint` angepasst; Lektionsfeld erhält Hilfetext, dass eine Lektion fürs Üben unter „Lernen“ nötig ist. Werden Lektion und Inhalt gleichzeitig geändert, wird die Lektion sofort gesetzt und der Inhalt als Pending Revision vorgemerkt.
- **Kontext/Grund:** Gerde konnte bei der veröffentlichten Karteikarte `dadada` die Lektion nicht setzen (Select war gesperrt, Übung ohne Lektion daher nicht unter „Lernen“ sichtbar).
- **Konsequenzen:** Bestehende und neue Übungen können einer Lektion zugeordnet bzw. zwischen Lektionen desselben Themas verschoben werden (auch von „Keine Lektion“ aus); Tests für reine Lektionsänderung, veröffentlichte Übung ohne Lektion und Kombination mit Pending Revision aktualisiert/ergänzt; `composer check` grün (436 Tests / 6027 Assertions).

## 2027-01-01 – Block 23 freigegeben und gemergt (PR #11)

- **Entscheidung:** Gerde hat Block 23 (Karteikarten-Aufgaben inkl. Navbar-Entfernung „Uploads prüfen“, typabhängigem Admin-Formular und nachträglich änderbarer Lektion) freigegeben. Merge über Branch `feature/block-23-flashcard-exercises`, PR #11, CI grün (`composer check`: 436 Tests / 6027 Assertions).
- **Kontext/Grund:** Praxistest durch Gerde („funktioniert alles“); Karteikarten-Üben und Lektionszuweisung funktionieren.
- **Konsequenzen:** Blöcke 1–23 sind gemergt; `main` ist lauffähig. Nächster Block ist noch offen (Vorschläge: Spaced Repetition für Karteikarten, Aufgaben-Editor für Ersteller/Lehrer, Dashboard-Zähler); Deploy-Entscheidung (EU-Hoster/AVV) steht weiterhin aus.
