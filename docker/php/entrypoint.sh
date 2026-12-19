#!/bin/sh
# コンテナ起動時の準備: 依存パッケージ → DB 定義 → (任意) サンプルデータ
set -e
cd /var/www/html

if [ ! -f vendor/autoload.php ]; then
  echo "[app] composer install ..."
  composer install --no-interaction --prefer-dist --no-progress
fi

php bin/migrate.php
if [ "${AUTO_SEED:-0}" = "1" ]; then
  php bin/seed.php --if-empty
fi

# サンプルデータの画像などを root で作った後に、Web サーバー (www-data) が書き込めるようにする
mkdir -p storage/uploads storage/tmp storage/logs
chown -R www-data:www-data storage 2>/dev/null || true
chmod -R ug+rwX storage 2>/dev/null || true

exec docker-php-entrypoint "$@"
