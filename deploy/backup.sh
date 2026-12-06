#!/usr/bin/env bash
set -euo pipefail
umask 077

: "${MYSQL_BACKUP_CNF:=/etc/hygears/backup.cnf}"
: "${HYGEARS_ROOT:=/var/www/hygears}"
: "${AGE_RECIPIENT:?Set AGE_RECIPIENT to the backup age public key}"
: "${OCI_BUCKET:?Set OCI_BUCKET to the private backup bucket name}"
: "${OCI_NAMESPACE:?Set OCI_NAMESPACE to the Object Storage namespace}"
: "${OCI_REGION:=ap-singapore-1}"
: "${DB_NAME:=hygears_db}"

if [[ ! -r "$MYSQL_BACKUP_CNF" ]]; then
  echo "Cannot read backup database credentials: $MYSQL_BACKUP_CNF" >&2
  exit 1
fi
if [[ ! -d "$HYGEARS_ROOT/uploads" ]]; then
  echo "Uploads directory is missing: $HYGEARS_ROOT/uploads" >&2
  exit 1
fi

work_dir="$(mktemp -d)"
trap 'rm -rf -- "$work_dir"' EXIT
timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
archive_name="hygears-${timestamp}.tar.gz"
encrypted_name="${archive_name}.age"

mysqldump --defaults-extra-file="$MYSQL_BACKUP_CNF" \
  --single-transaction --routines --triggers --no-tablespaces "$DB_NAME" \
  > "$work_dir/database.sql"
tar -czf "$work_dir/$archive_name" \
  -C "$work_dir" database.sql \
  -C "$HYGEARS_ROOT" uploads
age --recipient "$AGE_RECIPIENT" \
  --output "$work_dir/$encrypted_name" "$work_dir/$archive_name"
oci os object put \
  --bucket-name "$OCI_BUCKET" \
  --namespace "$OCI_NAMESPACE" \
  --name "hygears/daily/$encrypted_name" \
  --file "$work_dir/$encrypted_name" \
  --region "$OCI_REGION" \
  --force

echo "Encrypted database and uploads backup uploaded: $encrypted_name"
