# 09 – Backup- & Restore-Konzept (Phase 1f vorbereitet)

> Stand: 2026-12-29. Gilt für den Live-Betrieb auf `gerd-server`; vor dem
> ersten öffentlichen Deploy werden Cron/Timer, Passphrase-Datei und der
> EU-Speicherort eingerichtet und ein Restore-Test durchgeführt (Regel F32).

## Ziele

- **Automatisierte tägliche DB-Dumps** (MariaDB), **verschlüsselt** (GPG,
  symmetrisch AES256) abgelegt in einem EU-Speicherort getrennt von den
  Schlüsseln.
- **Code-Backup** = Git-Remote (`Errenge/learningside`) plus Server-Arbeitskopie;
  `.env*`-Dateien werden separat (nicht im Git) gesichert.
- **Restore wird einmal pro Phase getestet** und dokumentiert.

## Bestandteile

| Was | Wo / Wie | Aufbewahrung |
|---|---|---|
| Datenbank | `scripts/backup-db.sh` → `db-YYYYmmdd-HHMMSS.sql.gpg` in `BACKUP_DIR` (Default `/home/gerd-server/backups/LearningSide`) | 14 Tage (`RETENTION_DAYS`) |
| Verschlüsselung | GPG-Passphrase in `BACKUP_PASSPHRASE_FILE` (Default `/etc/learningside-backup.passphrase`, Rechte `0600`, **nicht** im Repo/auf demselben Backup-Medium) | separat sichern |
| Code | Git-Remote + Server-Kopie | dauerhaft |
| Konfiguration | `.env*`-Dateien (Server) getrennt vom Backup-Medium sichern | dauerhaft |
| EU-Speicherort | `BACKUP_DIR` bzw. zusätzliche Kopie auf EU-Speicher (z. B. zweiter EU-Server/verschlüsselter Objektspeicher) – vor Livegang festlegen | gemäß Konzept |

Die Skripte schreiben **kein Klartext-SQL auf die Festplatte**: Der Dump läuft
per Pipe direkt in GPG, der Restore entschlüsselt per Pipe direkt in MariaDB.

## Einrichtung auf dem Server (vor öffentlichem Deploy)

```bash
cd /home/gerd-server/projects/LearningSide
sudo install -m 600 -o gerd-server /dev/null /etc/learningside-backup.passphrase
# Zufällige Passphrase eintragen (z. B. openssl rand -base64 48) und separat sichern:
sudo -u gerd-server sh -c 'openssl rand -base64 48 > /etc/learningside-backup.passphrase'
chmod 600 /etc/learningside-backup.passphrase
sudo mkdir -p /home/gerd-server/backups/LearningSide
sudo chown gerd-server:gerd-server /home/gerd-server/backups/LearningSide
chmod 700 /home/gerd-server/backups/LearningSide
bash -n scripts/backup-db.sh scripts/restore-db.sh
```

Cron-Beispiel (täglich 03:15 Uhr, Ausgabe in Logdatei):

```cron
15 3 * * * cd /home/gerd-server/projects/LearningSide && BACKUP_DIR=/home/gerd-server/backups/LearningSide /usr/bin/bash scripts/backup-db.sh >> /home/gerd-server/backups/LearningSide/backup.log 2>&1
```

Zusätzlich vor Livegang einrichten – abgelaufene offene Einladungen ablaufen
lassen und anonymisieren (Block 18, Datenschutz):

```cron
30 3 * * * cd /home/gerd-server/projects/LearningSide && docker compose exec -T php php bin/console app:invites:expire --no-interaction >> /home/gerd-server/backups/LearningSide/backup.log 2>&1
```

> Vor dem ersten öffentlichen Deploy: Cron einrichten, eine zusätzliche
> verschlüsselte Kopie an einen getrennten EU-Speicherort bringen und den
> Restore-Test (unten) mit der echten Server-Konfiguration durchführen.

## Restore-Ablauf (Test pro Phase)

`scripts/restore-db.sh` erstellt zuerst automatisch ein verschlüsseltes
Sicherheitsbackup der aktuellen DB unter `var/backups/pre-restore/`, stoppt
`nginx`/`php` während des Restores, spielt den Dump ein, startet die Dienste
wieder und führt ausstehende Migrationen aus. Es überschreibt die aktuelle DB
und erfordert eine interaktive Bestätigung (`yes`) oder `--yes`:

```bash
cd /home/gerd-server/projects/LearningSide
BACKUP_PASSPHRASE_FILE=/etc/learningside-backup.passphrase \
  bash scripts/restore-db.sh /home/gerd-server/backups/LearningSide/db-YYYYmmdd-HHMMSS.sql.gpg --yes
```

Hinweise/Risiken:

- Der Dump enthält `DROP TABLE` nur für Tabellen, die im Backup vorkommen.
  **Nach dem Backup-Zeitpunkt neu angelegte Tabellen bleiben bestehen** – ggf.
  vorher manuell bereinigen oder die Datenbank vor dem Restore neu erstellen.
- Nach dem Restore laufen die Migrationen automatisch; danach prüfen:
  `docker compose exec -T php php bin/console doctrine:migrations:current --no-interaction`,
  Login/Startseite, Demo-/Inhaltsdaten (Stichprobe).
- Für einen Test ohne Live-DB eignet sich eine separate Test-Datenbank
  (`DATABASE_URL` überschreiben) oder ein Zeitfenster mit gestoppten Diensten.
- Ergebnis/Datum im Entscheidungsprotokoll oder Betriebslog notieren.

## Rollback

- **Code:** Deploy nur von grünem `main`; bei Fehlern vorherigen Commit
  (`git revert`/neues Deploy) verwenden. Keine Force-Pushes auf `main`.
- **Datenbank:** Migrationen möglichst rückwärtskompatibel halten; vor
  destruktiven Migrationen aktuelles Backup erstellen. Restore siehe oben.

## Status (2026-12-29)

- Skripte und Konzept sind vorbereitet und auf dem Server per `bash -n`
  syntaktisch geprüft.
- Cron/Timer, EU-Speicherort und der erste echte Restore-Test folgen vor dem
  öffentlichen Deploy (Phase 1f Abschluss / Deploy-Entscheidung von Gerde).
