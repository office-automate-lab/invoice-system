#!/bin/bash
# MySQL コンテナの初回起動時だけ実行される。テスト用データベースを作り、アプリ用ユーザーに権限を付ける。
set -e
TEST_DB="${DB_TEST_NAME:-invoice_test}"
mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${TEST_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
GRANT ALL PRIVILEGES ON \`${TEST_DB}\`.* TO '${MYSQL_USER}'@'%';
FLUSH PRIVILEGES;
SQL
