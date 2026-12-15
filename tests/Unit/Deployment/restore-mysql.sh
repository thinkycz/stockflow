#!/usr/bin/env bash
# A private, socket-only server. Never read credentials or dump an existing database.
set -euo pipefail
umask 077
root=$(mktemp -d /tmp/stockflow-restore.XXXXXXXX)
socket="$root/mysql.sock"
client=(--no-defaults --protocol=socket --socket="$socket" --user=root)
cleanup() {
    if [[ -S "$socket" ]]; then
        mysqladmin "${client[@]}" shutdown || return 1
    fi
    rm -rf "$root"
}
trap cleanup EXIT
mysqld --no-defaults --initialize-insecure --datadir="$root/data" --log-error="$root/init.log"
mysqld --no-defaults --skip-networking --mysqlx=OFF --datadir="$root/data" --socket="$socket" --pid-file="$root/mysql.pid" --daemonize --log-error="$root/server.log"
mysql "${client[@]}" -e 'CREATE DATABASE snapshot_test; CREATE DATABASE restored_test;'
export APP_ENV=testing APP_CONFIG_CACHE="$root/config.php" DB_CONNECTION=mysql DB_DATABASE=snapshot_test DB_SOCKET="$socket" DB_USERNAME=root DB_PASSWORD='' QUEUE_CONNECTION=sync MAIL_MAILER=array
php artisan migrate --force --quiet
mysql "${client[@]}" snapshot_test <<'SQL'
INSERT INTO items(title, purchase_price) VALUES ('Restore fixture', 12.34);
INSERT INTO stock_movements(number,type,occurred_at,total_quantity,exact_quantity,total_value) VALUES ('RESTORE-1','incoming',NOW(),0,0.125,1.54);
INSERT INTO stock_movement_items(stock_movement_id,item_id,quantity,unit_cost,total) SELECT m.id,i.id,0.125,i.purchase_price,1.54 FROM stock_movements m CROSS JOIN items i WHERE m.number='RESTORE-1' AND i.title='Restore fixture';
SQL
mysqldump "${client[@]}" --single-transaction --set-gtid-purged=OFF snapshot_test >"$root/backup.sql"
mysql "${client[@]}" restored_test <"$root/backup.sql"
check=$(mysql "${client[@]}" -N restored_test -e "SELECT COUNT(*) FROM stock_movements m JOIN stock_movement_items l ON l.stock_movement_id=m.id JOIN items i ON l.item_id=i.id WHERE m.number='RESTORE-1' AND m.exact_quantity=l.quantity AND l.quantity=0.125 AND l.total=1.54 AND i.title='Restore fixture' AND i.purchase_price=l.unit_cost")
[[ "$check" == 1 ]]
for db in snapshot_test restored_test; do
    mysqldump "${client[@]}" --skip-comments --order-by-primary --set-gtid-purged=OFF "$db" >"$root/$db.sql"
done
cmp "$root/snapshot_test.sql" "$root/restored_test.sql"
echo "Verified full schema and synthetic movement restore."
