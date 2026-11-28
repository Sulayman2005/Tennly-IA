#!/bin/bash
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly

BACKUP_DIR="/home/ubuntu/tennly/backups"
LOG="/home/ubuntu/tennly/backups/backup.log"
STAMP=$(date +%Y%m%d_%H%M%S)
OUT="$BACKUP_DIR/tennly_$STAMP.sql.gz"
RETENTION_DAYS=14

mkdir -p "$BACKUP_DIR"

echo "----------------------------------------" >> "$LOG"
date >> "$LOG"

if docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T db sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" tennly' | gzip > "$OUT"; then
    SIZE=$(du -h "$OUT" | cut -f1)
    echo "OK : sauvegarde créée -> $OUT ($SIZE)" >> "$LOG"
else
    echo "ÉCHEC de la sauvegarde -> suppression du fichier partiel" >> "$LOG"
    rm -f "$OUT"
    exit 1
fi

echo "Nettoyage des sauvegardes de plus de $RETENTION_DAYS jours..." >> "$LOG"
find "$BACKUP_DIR" -name 'tennly_*.sql.gz' -mtime +$RETENTION_DAYS -print -delete >> "$LOG"

echo "Terminé." >> "$LOG"
