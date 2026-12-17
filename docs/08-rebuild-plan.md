# 08 – Rebuild-Plan (Block-Freigabe)

> Stand 2026-12-10. Alter Stand archiviert im Branch `archive/phase-1`.

## Arbeitsweise

1. Block im Arbeitsverzeichnis schreiben (**nicht committen**).
2. Frischen Review-Agenten (leerer Kontext) den Diff prüfen lassen; Befunde
   beheben und nachprüfen lassen, bis er zufrieden ist.
3. Inhalte zusätzlich von **zwei unabhängigen Agenten** fachlich prüfen lassen.
4. Diff im Chat zeigen – erst jetzt geht der Block an Gerde zur Freigabe.
5. Nach Freigabe: Branch, Commit, Push, Pull Request (`gh pr create`), Merge.

## Blöcke

| # | Inhalt | Status |
|---|---|---|
| 1 | User-Entity + Repository + Migration + Security-Provider | freigegeben |
| 2 | Registrierung + E-Mail-Verifizierung (signierter Link) | freigegeben |
| 3 | Login/Logout + Layout/Navigation + Throttling | freigegeben |
| 4 | Passwort-Reset | freigegeben |
| 4b | i18n (EN/DE, Standard EN) + englische Routen | zur Freigabe |
| 5 | Inhaltsmodell: Profession/Topic/Lesson + Migration | offen |
| 6 | Markdown-Rendering + Lernseiten (`/lernen`) | offen |
| 7 | YAML-Import + Publish-Command (Review dokumentiert) | offen |
| 8 | Daily Fact (Konzept: `docs/07-daily-facts.md`) | offen |
| 9 | Dark Mode + Demo-Seed + Quick-Login (dev/test) | offen |
| 10 | Admin-/Workflow-UI (Phase 1e) | offen |

Reihenfolge änderbar – auf Zuruf.
