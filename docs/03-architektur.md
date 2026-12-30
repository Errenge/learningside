# 03 – Architektur & Werkzeuge

## Stack (beschlossen)

| Bereich | Technologie | Begründung |
|---|---|---|
| Sprache | PHP 8.3+ (strict_types) | Vorhandene Erfahrung (Flow/Symfony) |
| Framework | Symfony 7.4 LTS | Sicherheits-Features out of the box, LTS-Support |
| ORM/DB | Doctrine ORM + MariaDB 11.x LTS | Vorhandene SQL-Erfahrung, Migrationen |
| Templates | Twig (Autoescaping) | Server-Rendering, sicher by default |
| Interaktivität | Symfony UX: Turbo + Stimulus | Reaktive UI ohne SPA-Framework |
| App | PWA (Manifest + Service Worker), Ausbau Phase 3 | Installierbar ohne Store, Offline-Lernen; Stack bleibt unverändert |
| CSS | Tailwind CSS | Schnelles, konsistentes Styling, mobile-first |
| Auth | Symfony Security (Form Login, Hasher, Voters) | Kein Eigenbau |
| Markdown | league/commonmark (Raw-HTML deaktiviert) + Symfony HTML-Sanitizer | Sicheres UGC-Rendering |
| Validierung | Symfony Validator (Constraints) | Eingaben serverseitig prüfen |
| Tests | PHPUnit | Pflicht für Kernlogik |
| Statische Analyse | PHPStan (Level max) | Fehler vor Laufzeit finden |
| Code-Stil | PHP-CS-Fixer (@Symfony) | Einheitlicher Stil |
| CI | GitHub Actions | Lint/Analyse/Tests/Audit bei jedem Push |
| Deploy | Deployer (später) | Reproduzierbare Deploys auf EU-Server |

## Lokale Entwicklung: Docker (beschlossen 2026-11-20)

**Ziel: vollständige Trennung vom Host-System.** Auf Windows sind nur
**Docker Desktop** (inkl. WSL2) und **Git** installiert – kein PHP, kein
Composer, kein Node, keine MariaDB auf dem Host.

| Dienst | Image/Build | Zweck | Port (nur 127.0.0.1) |
|---|---|---|---|
| php | `docker/php/Dockerfile` – php:8.4-fpm-alpine + intl, pdo_mysql, zip, mbstring, opcache, Composer | Symfony, Composer, PHPUnit, PHPStan | – (intern 9000) |
| nginx | nginx:stable-alpine | Webserver, DocumentRoot `public/` | 8080 |
| db | mariadb:11.8 | Datenbank, eigenes Volume `db-data` | 3307 |
| mailpit | axllent/mailpit | Test-Postfach (Verifizierung, Einladungen) | 8025 (UI); SMTP 1025 nur intern |

- Projektverzeichnis als Bind-Mount nach `/app`; `vendor/` und `var/` liegen im
  Projekt und sind gitignored.
- **Alle** PHP-/Composer-Befehle laufen im Container:
  `docker compose exec -T php …` (laufender Container) bzw.
  `docker compose run --rm php …` (einmalige Befehle).
- Datenbanken: `learningside` (dev) und `learningside_test` (test – PHPUnit
  nutzt `dbname_suffix: _test`). Test-DB einmalig im db-Container anlegen
  (`docker compose exec db sh`):

  ```sh
  mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" \
    -e "CREATE DATABASE IF NOT EXISTS learningside_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
        GRANT ALL PRIVILEGES ON learningside_test.* TO 'learningside'@'%';"
  ```

- Zugangsdaten: `.env.docker` (gitignored, Vorlage `.env.docker.example`) für
  den DB-Container; `.env.local` (gitignored) für `APP_SECRET`, `DATABASE_URL`,
  `MAILER_DSN`. `.env` enthält nur Platzhalter, niemals echte Geheimnisse.
- **Wichtig:** `APP_ENV` darf nicht als echte Umgebungsvariable im Compose-File
  gesetzt werden – sie überschreibt sonst PHPUnit's `APP_ENV=test` und
  funktionale Tests scheitern (`framework.test` nicht gesetzt).
- Tailwind v4 über `symfonycasts/tailwind-bundle`: CLI-Binary wird nach
  `var/tailwind/` geladen (kein npm nötig), Build via
  `php bin/console tailwind:build` (bzw. `--watch`). AssetMapper liefert das
  kompilierte CSS über `asset('styles/app.css')` aus; Turbo/Stimulus laufen
  über `importmap('app')` in `templates/base.html.twig`.
- Vorschau: <http://127.0.0.1:8080> · Mailpit: <http://127.0.0.1:8025>
- Qualitäts-Check: `docker compose exec -T php composer check`
  (PHP-CS-Fixer → PHPStan max → PHPUnit).
- Fixtures/Seed-Import (geplant): `php bin/console app:content:import content/`

## Projektstruktur (Symfony-Standard, geplant)

```
LearningSide/
├─ AGENTS.md, README.md
├─ docs/                  # Planung, Regeln, ADRs
├─ content/               # Seed-Inhalte (YAML, schema-validiert)
│  └─ fachinformatiker-ae/
│     ├─ schule/lf-05/…
│     └─ betrieb/…
├─ src/
│  ├─ Entity/             # User, Profession, Topic, Lesson, Exercise, …
│  ├─ Repository/
│  ├─ Controller/
│  ├─ Form/
│  ├─ Security/Voter/     # Rechte-Checks
│  ├─ Service/            # Scoring, Voting, ContentImport, Moderation
│  └─ Command/            # content:import, backup:…
├─ templates/             # Twig
├─ assets/                # Stimulus-Controllers, Tailwind
├─ migrations/
├─ tests/                 # Unit + Integration (KernelTestCase)
└─ .github/workflows/ci.yml
```

## Sicherheitsarchitektur (Kurzfassung)

- **AuthN:** Form-Login mit Login-Throttling; Login per **E-Mail ODER Benutzername**
  (verwaltete Azubi-Accounts haben keine E-Mail). Registrierung mit
  E-Mail-Verifizierung (Signed URL) für öffentliche Accounts; verwaltete Accounts
  werden vom Lehrer/Ausbilder angelegt (Modus A: Einmal-Passwort, erzwungener
  Wechsel beim ersten Login; Modus B: Einladung per Arbeits-E-Mail mit
  einmaligem, 7 Tage gültigem Zufallstoken (nur SHA-256-Hash gespeichert); Azubi setzt eigenes Passwort). Passwort-Reset:
  Selbstbedienung via E-Mail (Symfony ResetPasswordBundle) bzw. Manager-Reset
  für verwaltete Accounts.
- **AuthZ:** Rollen `ROLE_USER`, `ROLE_CREATOR`, `ROLE_GROUP_MANAGER`
  (Lehrer/Ausbilder), `ROLE_MODERATOR`, `ROLE_ADMIN` (hierarchisch).
  Objekt-Zugriff über Voters (z. B. `ExerciseVoter`: editieren nur
  Autor im Entwurf-Status oder Moderator; `LearningGroupVoter`: nur eigene Gruppen).
- **Eingaben:** Symfony Forms + Validator; Markdown ohne Raw-HTML; Twig-Autoescaping;
  Doctrine-Parameterbindung.
- **Missbrauch:** Rate-Limiter auf Login, Registrierung, Voting, Content-Create,
  Report. Honeypot/Captcha erst bei Bedarf (Datensparsamkeit!).
- **Header:** `SecurityHeadersSubscriber` setzt pro Antwort CSP mit
  Per-Request-Nonce (Importmap/Inline-Scripts), X-Content-Type-Options,
  Referrer-Policy, X-Frame-Options, Permissions-Policy; HSTS in Prod.
- **CSRF:** Symfony-7.4-Skeleton nutzt **stateless CSRF** (Origin-/Referer-Prüfung,
  Token-IDs `submit`, `authenticate`, `logout`). Bei Betrieb hinter Proxy/Load
  Balancer müssen `trusted_proxies` und `trusted_hosts` gesetzt sein, sonst
  schlägt die Prüfung fehl.
- **Dark Mode:** Umschalter (hell/dunkel) mit `localStorage`-Persistenz und
  System-Fallback; Initialzustand per Inline-Script im `<head>` (nutzt die
  CSP-Nonce aus dem Request-Attribut `_csp_nonce`).
- **Sessions:** `save_path: var/sessions/<env>` (persistent im Bind-Mount).
  Für Live-Betrieb mit mehreren App-Servern Redis oder DB-Handler einsetzen.
- **Secrets:** `.env.local` (gitignored) lokal; Prod via Server-Env.
  `APP_SECRET` und DB-Credentials niemals im Repo.

## Hosting: Local-first, live-ready (beschlossen)

- **Vorerst komplett lokal:** Docker-Compose-Stack (siehe „Lokale Entwicklung").
  Git lokal, Remote optional.
- **Produktivstandard ab Tag 1**, damit der Live-Switch (z. B. Demo im
  Bewerbungsgespräch) jederzeit ohne Code-Umbau möglich ist: Env-basierte
  Konfiguration, Migrationen, Security-Header, Error-Pages, HTTPS-ready.
- Bei Live-Switch: EU-Hosting (Kandidaten: Hetzner VPS ~4–5 €/Monat oder
  All-Inkl/netcup Managed), AVV, `.env`-Prod-Secrets, Deployer, rechtliche
  Seiten aktivieren. Keine Entscheidung jetzt nötig.
- **Rechtsseiten:** `/imprint`, `/privacy`, `/terms` (DE/EN) mit
  Betreiberdaten aus `LEGAL_OPERATOR_NAME`, `LEGAL_OPERATOR_ADDRESS`,
  `LEGAL_CONTACT_EMAIL`, `LEGAL_OPERATOR_PHONE`, `LEGAL_OPERATOR_DETAILS`,
  `LEGAL_HOSTING_PROVIDER`, `LEGAL_MAIL_PROVIDER` (Platzhalter in `.env`);
  echte Angaben, EU-Hoster und AVV vor öffentlichem Deploy ergänzen;
  Registrierung verlangt Zustimmung zu Nutzungsbedingungen/Datenschutz.
  Backup-Konzept: `docs/09-backup.md`.
- **Demo-Modus:** `app:demo:seed` (nur dev/test) legt drei Demo-Konten
  (`ROLE_ADMIN`, `ROLE_USER`, `ROLE_GROUP_MANAGER` mit Demo-Gruppe) für lokale
  Anmeldung/Quick-Login sowie Demo-Inhalte
  (LF5-Thema/Lektion und 12 `demo-*`-Übungen für alle Workflow-/Revisionsszenarien)
  an; bei jedem Lauf werden nur diese Demo-Übungen zurückgesetzt. Außerhalb von
  `dev`/`test` ist der Befehl gesperrt.

## Uploads & KI-Anbindung (Phase 2, Konzept)

- **Storage:** `var/uploads/` außerhalb des Webroots, zufällige Dateinamen
  (UUID), Originalname nur in DB. Auslieferung nur über kontrollierten
  Controller-Stream mit Rechte-Check (Voter), niemals statisch/public.
- **Pipeline:** Upload → Validierung (MIME+Extension, Größe, EXIF-Strip) →
  private Queue → Sichtung/Sortierung (Berechtigte) → manuelle oder
  KI-gestützte Aufgaben-Erstellung → normaler Content-Workflow.
- **Entscheidung (2026-11-17): Erst manuell, KI später.** Berechtigte erstellen
  Aufgaben zunächst manuell aus Uploads. Die Architektur hält beide KI-Wege offen:
  1. **Lokal (z. B. Ollama mit Vision-Modell)** – bevorzugt wegen local-first,
     Daten verlassen den Rechner nicht; Qualität hardwareabhängig.
  2. **Cloud-API (EU-Anbieter/AVV)** – bessere Qualität, aber DSGVO-Konzept
     + Anonymisierung der Uploads nötig.
  Aktivierung von KI erst nach Datenschutz-Entscheidung (ADR).
- KI-Vorschläge sind immer `source: ai` + `submitted` (menschliches Review).

## App-Strategie: PWA (beschlossen 2026-11-17)

- **Phase 1:** mobile-first responsive Website (Regel E31). Klausur-Uploads
  funktionieren bereits im mobilen Browser (Kamera-Input).
- **Phase 3 – PWA-Ausbau auf demselben Stack:**
  - Web-Manifest (Name, Icons, Theme, Start-URL) → „Zum Startbildschirm hinzufügen"
  - Service Worker (Workbox oder eigenständig – Dependency-Entscheidung per ADR)
  - Offline-Cache: nur **öffentliche Inhalte** (Lektionen/Aufgaben) + eigene
    Versuche; niemals private Uploads oder fremde Daten cachen
  - **Offline-Sync-Konzept (Pflicht vor Umsetzung):** Versuche offline in
    IndexedDB vormerken → bei Verbindung serverseitig validiert synchronisieren;
    Server bleibt Quelle der Wahrheit; Konflikte transparent behandeln
  - Push optional (iOS: nur installierte PWA ab 16.4); Datensparsamkeit beachten
- **API-ready:** Controller/Services so strukturieren, dass JSON-Antworten
  (z. B. via API Platform) später ohne Umbau möglich sind → Capacitor-Wrapper
  oder Native-App bleiben als Optionen offen, ohne den Stack zu wechseln.
- Bewusst nicht jetzt: App Stores, native Apps, separate Frontend-Codebasis.

## Bewusste Nicht-Entscheidungen (später, mit ADR)

- Code-Aufgaben mit Auto-Prüfung → braucht Sandbox-Konzept (Phase 3)
- Analytics (wenn überhaupt: selbstgehostet, datensparsam, z. B. Matomo)
- Weitere Berufe: gleiches Modell, nur neue Seed-Bäume
