#!/usr/bin/env bash
# Build init/master.sql.gz: master data only (no transactions, stock 0) from live bengkel_pro.
# Live DB is only read (mysqldump --single-transaction). All cleanup runs on deploy_staging.
# Usage: CSV=/path/katalog.csv ./buat-db-master.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="$HERE/init/master.sql.gz"
CSV="${CSV:-/home/faujixx/Downloads/template_master_produk (4) - perbaikan.csv}"
ENVF="${ENVF:-/run/media/faujixx/72968FBF968F8279/file praktik web (2)/file praktik web/laravelbengkel/.env}"
C="${MYSQL_CONTAINER:-laravelbengkel-mysql-1}"
export MYSQL_PWD="$(grep '^DB_PASSWORD=' "$ENVF" | cut -d= -f2-)"
SRC=bengkel_pro; STG=deploy_staging
my()  { docker exec -i -e MYSQL_PWD "$C" mysql -uroot --default-character-set=utf8mb4 "$@"; }
myq() { my -N -B "$@"; }

echo "== 1. copy $SRC -> $STG (read only on source)"
my -e "DROP DATABASE IF EXISTS $STG; CREATE DATABASE $STG CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
docker exec -e MYSQL_PWD "$C" mysqldump -uroot --single-transaction --no-tablespaces --default-character-set=utf8mb4 --skip-comments "$SRC" | my "$STG"

echo "== 2. load catalogue keys from CSV (barcodes + normalised names, same rules as K32 importer)"
python3 -I - "$CSV" <<'PY' | my "$STG"
import csv, re, sys
rows = list(csv.reader(open(sys.argv[1], encoding='cp1252', newline=''), delimiter=';'))
h = [x.strip().upper() for x in rows[0]]
ib, inm, isku = h.index('BARCODE'), h.index('NAMA ITEM'), h.index('KODE ITEM')
q = lambda s: "'" + s.replace('\\', '\\\\').replace("'", "''") + "'"
norm = lambda s: re.sub(r'\s+', ' ', s).strip().lower()
print("SET NAMES utf8mb4; CREATE TABLE _keys (kind CHAR(1), val VARCHAR(255), KEY(kind,val)) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;")
seen = set()
for r in rows[1:]:
    r += [''] * (len(h) - len(r))
    ks = [('b', b.strip()) for b in r[ib].split(';') if b.strip()]
    if r[inm].strip(): ks.append(('n', norm(r[inm])))
    if r[isku].strip(): ks.append(('s', r[isku].strip()))
    for k in ks:
        if k not in seen:
            seen.add(k); print(f"INSERT INTO _keys VALUES ('{k[0]}',{q(k[1][:255])});")
PY

echo "== 3. cleanup on $STG"
my "$STG" <<'SQL'
SET FOREIGN_KEY_CHECKS=0;
CREATE TABLE _keep (id BIGINT UNSIGNED PRIMARY KEY);
INSERT INTO _keep SELECT p.id FROM products p WHERE p.deleted_at IS NULL AND (
    EXISTS (SELECT 1 FROM _keys k WHERE k.kind='s' AND k.val=p.sku)
 OR EXISTS (SELECT 1 FROM product_barcodes b JOIN _keys k ON k.kind='b' AND k.val=b.barcode WHERE b.product_id=p.id)
 OR EXISTS (SELECT 1 FROM _keys k WHERE k.kind='n' AND k.val=LOWER(TRIM(REGEXP_REPLACE(p.name,'\\s+',' ')))));
CREATE TABLE _dropped_products AS SELECT id, sku, name FROM products WHERE id NOT IN (SELECT id FROM _keep);
CREATE TABLE _dropped_people AS
  SELECT 'customer' t, name FROM customers UNION ALL SELECT 'supplier', name FROM suppliers
  UNION ALL SELECT 'employee', name FROM employees WHERE user_id IS NULL;
-- products and dependants (only kept products)
DELETE FROM products WHERE id NOT IN (SELECT id FROM _keep);
DELETE FROM product_aliases           WHERE product_id NOT IN (SELECT id FROM _keep);
DELETE FROM product_barcodes          WHERE product_id NOT IN (SELECT id FROM _keep);
DELETE FROM product_details           WHERE product_id NOT IN (SELECT id FROM _keep);
DELETE FROM product_motorcycle_types  WHERE product_id NOT IN (SELECT id FROM _keep);
DELETE FROM product_racks             WHERE product_id NOT IN (SELECT id FROM _keep);
DELETE FROM product_unit_conversions  WHERE product_id NOT IN (SELECT id FROM _keep);
DELETE FROM product_substitutes WHERE product_id NOT IN (SELECT id FROM _keep) OR substitute_product_id NOT IN (SELECT id FROM _keep);
-- bundles: keep only if product and all components kept
DELETE FROM bundles WHERE product_id NOT IN (SELECT id FROM _keep)
   OR id IN (SELECT bundle_id FROM bundle_components WHERE component_product_id NOT IN (SELECT id FROM _keep))
   OR id NOT IN (SELECT bundle_id FROM bundle_components);
DELETE FROM bundle_components WHERE bundle_id NOT IN (SELECT id FROM bundles);
-- people: employees only if linked to a user; customers/suppliers empty
UPDATE product_details SET supplier_id=NULL;
DELETE FROM employees WHERE user_id IS NULL;
SQL
# Daftar ini = App\Services\DataResetService::TRANSACTIONS/PEOPLE + audit_logs + sessions (fitur app sengaja menyimpan keduanya).
TRUNC="sales sale_items sale_item_batches returns return_items return_item_batches goods_receivings goods_receiving_items receiving_attachments goods_returns goods_return_items stock_batches physical_stock_logs stock_opnames stock_opname_items journal_entries journal_lines owner_settlements cash_deposits closed_periods intercompany_entries expenses debts debt_installments customer_payments supplier_payments kasbons commissions payrolls attendances audit_logs announcements sessions cache cache_locks jobs job_batches failed_jobs password_reset_tokens product_notes product_suppliers service_boms damaged_items customers suppliers"
echo "== 4. reports before dropping helper tables"
my "$STG" -e "SELECT COUNT(*) AS dropped_products FROM _dropped_products; SELECT sku,name FROM _dropped_products ORDER BY id LIMIT 10; SELECT t, GROUP_CONCAT(name SEPARATOR ' | ') AS dropped FROM _dropped_people GROUP BY t; SELECT COUNT(*) AS kept_products FROM products; SELECT id,name,username,role_id,(SELECT name FROM roles r WHERE r.id=role_id) role FROM users"

echo "== 5. truncate transaction tables, drop helpers"
{ echo "SET FOREIGN_KEY_CHECKS=0;"; for t in $TRUNC; do echo "TRUNCATE TABLE \`$t\`;"; done
  echo "DROP TABLE _keys,_keep,_dropped_products,_dropped_people;"; } | my "$STG"

echo "== 6. orphan check (every FK, non-null child without parent)"
BAD=0
while IFS=$'\t' read -r ct cc pt pc; do
  n=$(myq "$STG" -e "SELECT COUNT(*) FROM \`$ct\` c LEFT JOIN \`$pt\` p ON p.\`$pc\`=c.\`$cc\` WHERE c.\`$cc\` IS NOT NULL AND p.\`$pc\` IS NULL")
  [ "$n" != 0 ] && { echo "ORPHAN $ct.$cc -> $pt.$pc : $n"; BAD=1; }
done < <(myq -e "SELECT table_name,column_name,referenced_table_name,referenced_column_name FROM information_schema.key_column_usage WHERE table_schema='$STG' AND referenced_table_name IS NOT NULL")
echo "orphans: $([ $BAD = 0 ] && echo none || echo FOUND)"; [ $BAD = 0 ]

echo "== 7. exact row counts"
for t in $(myq "$STG" -e "SHOW TABLES"); do printf '%s\t%s\n' "$t" "$(myq "$STG" -e "SELECT COUNT(*) FROM \`$t\`")"; done | column -t

echo "== 8. dump -> $OUT"
docker exec -e MYSQL_PWD "$C" mysqldump -uroot --single-transaction --no-tablespaces --default-character-set=utf8mb4 --set-gtid-purged=OFF --skip-comments "$STG" \
  | sed -E 's#/\*!50013 DEFINER=[^*]*\*/##; s#DEFINER=`[^`]*`@`[^`]*`##g' | gzip -9 > "$OUT"
ls -l "$OUT"
