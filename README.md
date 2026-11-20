# LearningSide

Lernplattform für Auszubildende – zunächst **Fachinformatiker für Anwendungsentwicklung**, später weitere Berufe.

Zwei inhaltliche Säulen:

- 🏫 **Schule** – Berufsschulthemen (Lernfelder nach Rahmenlehrplan)
- 🏢 **Betrieb** – Themen, die im Ausbildungsbetrieb vermittelt werden sollten

Dazu: Übungen, Tests, Fortschrittsverfolgung und Prüfungsvorbereitung (AP1/AP2).
Lerninhalte entstehen als KI-Entwürfe mit menschlichem Review **und** durch die Community
(Nutzer/Lehrer erstellen eigene Aufgaben). Ein Bewertungs- und Moderationssystem sichert die Qualität.

## Status

**Phase 1 – 1b (Inhalte lesen) abgeschlossen (2026-11-20).** Registrierung,
Login, E-Mail-Verifizierung, Passwort-Reset und Rollen laufen; unter `/lernen`
stehen die ersten LF5-Lektionen (Markdown, Raw-HTML escaped) bereit.
99 Tests grün.
Technische Basis: Docker (Symfony 7.4 LTS, PHP 8.4, MariaDB 11.8, nginx, Mailpit).
Betriebsmodell: **local-first, live-ready** – alles läuft vorerst lokal, ist aber
jederzeit ohne Code-Umbau live schaltbar (z. B. für eine Demo im Bewerbungsgespräch).
Die verbindliche Planung liegt in [`docs/`](docs/), Arbeitsregeln in [`AGENTS.md`](AGENTS.md).
Nächster Schritt: **1c – MC-Übungen mit Auswertung und Erklärung**.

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

### Inhalte importieren und prüfen

```powershell
# YAML-Inhalte aus content/ importieren (neue Lektionen: Status "eingereicht")
docker compose exec php php bin/console app:content:import content/

# Nach fachlicher Prüfung veröffentlichen (Reviewer wird dokumentiert)
docker compose exec php php bin/console app:content:publish lf-05 einstieg-oop --reviewer=admin@learningside.local
```

Inhalte liegen als YAML unter `content/<beruf>/<bereich>/` (Schema siehe
`docs/04-datenmodell.md`). KI-Entwürfe werden **nie** ungeprüft veröffentlicht
(Regel E28); jede Änderung an einer veröffentlichten Lektion führt zurück in
den Review.

### Erster Admin-Account

```powershell
docker compose exec php php bin/console app:user:create deine@adresse.de --admin
```

Passwort wird verdeckt abgefragt und gegen die Policy geprüft
(mind. 10 Zeichen, Groß-/Kleinbuchstaben, Sonderzeichen). Weitere Rollen:
`app:user:promote <email> ROLE_MODERATOR` (bzw. `--remove`).

### Demo-Konten mit Testdaten (nur dev/test)

```powershell
docker compose exec php php bin/console app:demo:seed
```

| E-Mail | Passwort | Rolle |
|---|---|---|
| `admin@learningside.local` | `Admin!Test2026` | `ROLE_ADMIN` |
| `azubi@learningside.local` | `Azubi!Test2026` | `ROLE_USER` |

Idempotent (bestehende Konten bleiben unverändert). Der Befehl verweigert
sich außerhalb von `dev`/`test` – Demo-Zugangsdaten dürfen nie produktiv sein.

**Schnell-Anmeldung:** Auf der Login-Seite gibt es in `dev`/`test` zusätzlich
zwei Buttons („Admin (Demo)", „Azubi (Demo)"), die dich ohne Passwort direkt
anmelden. Auch diese Funktion ist außerhalb von `dev`/`test` nicht erreichbar.

### Dark Mode

Über den Button rechts in der Navigation lässt sich zwischen **hell und dunkel**
wechseln. Die Auswahl wird im Browser gespeichert (`localStorage`), ohne
gespeicherte Auswahl gilt die Systemeinstellung (`prefers-color-scheme`).

Details und Begründungen: [docs/03-architektur.md](docs/03-architektur.md).

## Dokumente

| Datei | Inhalt |
|---|---|
| [docs/01-projektplan.md](docs/01-projektplan.md) | Vision, Zielgruppe, Phasen/Roadmap, MVP-Scope |
| [docs/02-regeln.md](docs/02-regeln.md) | Verbindliche Arbeits-, Sicherheits-, Qualitäts- und Rechtsregeln |
| [docs/03-architektur.md](docs/03-architektur.md) | Stack, Docker-Umgebung, Projektstruktur, Sicherheitsarchitektur |
| [docs/04-datenmodell.md](docs/04-datenmodell.md) | Entities, Content-Workflow, Voting-/Moderationsregeln, Klassen & Uploads |
| [docs/05-inhalte.md](docs/05-inhalte.md) | Inhaltliches Konzept: Lernfelder, Betriebs-Blöcke, AP-Vorbereitung, Priorisierung |
| [docs/06-phase1-umsetzung.md](docs/06-phase1-umsetzung.md) | Phase-1-Umsetzungskonzept: Increments 1a–1f, Tests, Abnahme |
| [AGENTS.md](AGENTS.md) | Verbindliche Regeln für KI-Sessions in diesem Repo |
