# Tägliches Backup und Wiederherstellung (Prod)

`deploy/backup.sh` sichert einmal pro Tag verschlüsselt an einen oder mehrere externe Orte. Es ergänzt den Dump vor jedem Deployment ([SERVER-UPDATE.md](SERVER-UPDATE.md#db-backup-vor-jedem-deployment)). Ziel: Fällt der Server aus, gehen höchstens die Daten eines Tages verloren.

## Was wohin geht

| Ebene | Inhalt | Zweck |
| --- | --- | --- |
| Dump vor dem Deployment | Datenbank, auf dem Server | schnelles Zurücksetzen |
| Hetzner-Server-Backup | ganzer Server, täglich, 7 Stände | ganzen Server zurückholen; nur über die Hetzner-Konsole löschbar, nicht vom Server aus |
| `deploy/backup.sh` | Datenbank, `.env`, `docker-compose.override.yml`, `backend/config/jwt`, `backend/.env.local`, `backend/var/app`, `backend/var/uploads`, `/etc/caddy` | unabhängige Kopie bei einem anderen Anbieter |

- **Verschlüsselung:** restic verschlüsselt auf dem Server. Der Schlüssel liegt in `/etc/ematchef/backup.key` und zusätzlich im Passwortmanager. Ohne ihn ist kein Backup lesbar.
- **Aufbewahrung:** 14 Tage täglich, 8 Wochen wöchentlich, 12 Monate monatlich.
- **Zeiten (Uhrzeit des Servers):** Backup täglich 01:30, Rückspielprobe am 2. des Monats um 04:30. Sonntags (UTC) gibt restic Speicher frei und prüft das Ziel.
- **Fehler:** Ohne vollständigen Datenbank-Dump entsteht kein neuer Stand. Fällt ein Ziel aus, werden die anderen trotzdem gesichert, der Lauf gilt aber als fehlgeschlagen.
- **Löschschutz:** Der Server darf in seinen Zielen löschen, sonst wäre keine Aufbewahrung möglich. Mindestens eine Ebene muss deshalb Stände haben, die er nicht löschen kann: das Hetzner-Server-Backup oder automatische Snapshots einer Storage Box.

## Einrichten

Als root auf dem Prod-Server. Die Skripte liegen in `/opt/ematchef/betrieb`, unabhängig vom App-Stand in `/opt/ematchef/prod`. So braucht es kein Release und kein Deployment, und ein Deployment ändert sie nicht.

### 1. Skripte holen (auch für spätere Updates)

```bash
apt install restic lftp
mkdir -p /opt/ematchef/betrieb
cd /opt/ematchef/prod
git fetch --no-tags https://github.com/eMatChef/eMatChef1.git develop
git archive FETCH_HEAD deploy/backup.sh deploy/scheduled-jobs.sh deploy/backup.env.example \
  | tar -x --strip-components=1 -C /opt/ematchef/betrieb
```

`git fetch` lädt nur Objekte; der ausgecheckte Stand und die laufende App bleiben unverändert.

### 2. Zugang zum Ziel

**Mit FTP-Benutzer (Hostpoint, nur nach schriftlicher Zusage).** Einen eigenen FTP-Benutzer anlegen, dessen Pfad auf einen eigenen Ordner **ausserhalb** der Web-Ordner zeigt: Dort wäre er öffentlich erreichbar, und das FTP-Deployment leert seinen Zielordner. Server, Benutzer und Passwort kommen in Schritt 3 in `/etc/ematchef/backup.env`.

- restic schreibt in einen lokalen Ordner, `lftp` überträgt ihn und vergleicht danach jede Datei. Direkt über FTP zu schreiben ist nicht zuverlässig: abgeschnittene Dateien bleiben dabei unbemerkt.
- Die Verbindung braucht TLS und ein gültiges Zertifikat, sonst bricht das Skript ab. Als Server deshalb den Namen aus dem Control Panel verwenden.
- Der lokale Ordner braucht auf dem Server etwa so viel Platz wie das Backup selbst.

**Mit SSH-Schlüssel (z. B. Hetzner Storage Box).**

```bash
ssh-keygen -t ed25519 -N "" -C ematchef-backup -f /root/.ssh/ematchef_backup_ed25519
cat /root/.ssh/ematchef_backup_ed25519.pub   # beim Anbieter hinterlegen
nano /root/.ssh/config
```

```text
Host ematchef-backup-storagebox
  HostName <Server laut Anbieter>
  Port 23
  User <Benutzer>
  IdentityFile /root/.ssh/ematchef_backup_ed25519
  IdentitiesOnly yes
  ServerAliveInterval 30
```

Einmal `sftp ematchef-backup-storagebox` ausführen und den Fingerabdruck mit den Angaben des Anbieters vergleichen. Bei der Storage Box SSH-Zugriff einschalten, ein eigenes Unterkonto mit eigenem Ordner verwenden, automatische Snapshots aktivieren und einen anderen Standort als den des Servers wählen.

### 3. Einstellungen, Schlüssel, erster Lauf

```bash
mkdir -p -m 700 /etc/ematchef
install -m 600 /opt/ematchef/betrieb/backup.env.example /etc/ematchef/backup.env
nano /etc/ematchef/backup.env
cd /opt/ematchef/betrieb
./backup.sh init            # erzeugt den Schlüssel
cat /etc/ematchef/backup.key   # im Passwortmanager ablegen
./backup.sh run
./backup.sh restore-test
./backup.sh cron            # erst einrichten, wenn beides geklappt hat
```

Auch die Zugangsdaten zum Ziel gehören in den Passwortmanager: Nach einem Serververlust braucht es Schlüssel **und** Zugang.

### 4. Meldung bei fehlendem Backup

In Better Stack einen Heartbeat anlegen: alle 24 Stunden, 2 Stunden Toleranz. Die Adresse als `EMATCHEF_BACKUP_HEARTBEAT_URL` eintragen. Das Skript meldet Erfolg nur, wenn alle Ziele gesichert sind, und Fehler sofort (`/fail`). Bleibt die Meldung länger als 26 Stunden aus, alarmiert Better Stack, auch wenn der ganze Server steht. Die Rückspielprobe meldet nichts und steht im Log.

## Kontrolle

```bash
cd /opt/ematchef/betrieb
./backup.sh status                      # Exit 1, wenn ein Ziel älter als 26 Stunden ist
./backup.sh restic hostpoint snapshots
tail -50 /var/log/ematchef-backup.log
```

**Messwerte für das Monitoring:** Gibt es den Ordner `/var/lib/ematchef-monitoring/textfile` (`EMATCHEF_METRICS_DIR`), schreibt jeder Lauf, auch ein fehlgeschlagener, je Ziel `ematchef_backup_<ziel>.prom` für den Node Exporter: letzter Lauf, letzter Erfolg, Dauer, Grösse, Anzahl Stände, letzte Rückspielprobe. `location="local"` ist der lokale Ordner eines FTPS-Ziels, `external` der geprüfte externe Stand. Der Heartbeat bleibt davon unabhängig.

`restore-test` spielt den neuesten Stand in einen Wegwerf-Container ohne Netzwerk ein und vergleicht die Tabellen mit dem Dump. Die laufende Datenbank wird nicht berührt.

## Wiederherstellen auf einem leeren Server

Voraussetzung: Docker, Caddy, git, restic und lftp installiert, Schlüssel und Zugang aus dem Passwortmanager.

```bash
# 1. Zugang und Schlüssel: /etc/ematchef/backup.env und backup.key anlegen (Rechte 600), bei SFTP auch /root/.ssh/config und den SSH-Schlüssel
# 2. Code und Skripte
git clone --branch prod https://github.com/eMatChef/eMatChef1.git /opt/ematchef/prod
#    Skripte nach /opt/ematchef/betrieb holen, siehe «Skripte holen»

# 3. Neuesten Stand holen (oder statt latest eine ID aus «snapshots»)
cd /opt/ematchef/betrieb
./backup.sh fetch hostpoint   # nur bei einem FTPS-Ziel: Backup zuerst auf den Server holen
./backup.sh restic hostpoint restore latest --target /root/restore

# 4. Dateien an ihren Ort (Rechte und Besitzer bleiben erhalten)
cp -a /root/restore/opt/ematchef/prod/. /opt/ematchef/prod/

# 5. Nur die Datenbank starten und einspielen, bevor das Backend Migrationen ausführt
cd /opt/ematchef/prod
docker compose -p ematchef-prod up -d db
# -h 127.0.0.1: erst bereit, wenn die Erstinitialisierung abgeschlossen ist
until docker compose -p ematchef-prod exec -T db pg_isready -q -h 127.0.0.1 -U mvuser -d mvdb; do sleep 2; done
docker compose -p ematchef-prod exec -T db pg_restore -U mvuser -d mvdb --no-owner --exit-on-error \
  < /root/restore/var/lib/ematchef-backup/stage/datenbank.dump

# 6. Backend starten und prüfen
EMATCHEF_COMPOSE_BUILD=1 ./deploy/prod-update.sh up
docker compose -p ematchef-prod exec -T backend php bin/console app:integrity:check --env=prod

# 7. Abgelaufene personenbezogene Angaben erneut entfernen, Kopie löschen
/opt/ematchef/betrieb/scheduled-jobs.sh run security-context
rm -rf /root/restore
```

Danach Caddy-Konfiguration (`/root/restore/etc/caddy`, vor dem Löschen kopieren), App-Dateien (Workflow «Deploy Frontend Prod»), DNS und die Cron-Einträge (`backup.sh cron`, `scheduled-jobs.sh cron`) einrichten. Der Code muss mindestens so neu sein wie der Dump, ältere Migrationen kann er nicht rückgängig machen.
