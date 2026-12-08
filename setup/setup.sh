#!/bin/sh

DB_USER=root
DB_PASS=hrkuser
DB_NAME=frevocrm

echo "***************************"
echo "DB_USER: ${DB_USER}"
echo "DB_PASS: ${DB_PASS}"
echo "DB_NAME: ${DB_NAME}"
echo "***************************"

read -p "実行してもよろしいですか？(y/n):" YN

if [ "${YN}" != "y" ]; then
    exit 1
fi

script_path=$(cd $(dirname $0);pwd)
cd $script_path
cd ..

# config.inc.php はリポジトリに登録されているため、環境ごとの鍵に置き換える。
# 失敗したら DB を作り直す前に中断する。
echo Regenerate application_unique_key.
php setup/regenerate_application_unique_key.php || exit 1

echo Recreate database.
if [ "$DB_PASS" != "" ]; then
    mysql -u$DB_USER -p$DB_PASS $DB_NAME < setup/sql/drop_all_tables.sql
    mysql -u$DB_USER -p$DB_PASS $DB_NAME < setup/sql/dump_firstinstall.sql
else
    mysql -u$DB_USER $DB_NAME < setup/sql/drop_all_tables.sql
    mysql -u$DB_USER $DB_NAME < setup/sql/dump_firstinstall.sql
fi

php setup/Setup.php