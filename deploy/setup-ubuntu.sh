#!/usr/bin/env bash
# Фермерский рынок.66 — первичная настройка Ubuntu-сервера (Nginx + PHP-FPM)
#
# Запуск на сервере от root:
#   bash setup-ubuntu.sh /var/www/kombiner example.ru
#
# Второй аргумент (домен) можно не указывать — тогда сайт откроется по IP.
# После запуска положить файлы сайта в /var/www/kombiner (или они уже там).

set -euo pipefail

SITE_DIR="${1:-/var/www/kombiner}"
DOMAIN="${2:-}"

export DEBIAN_FRONTEND=noninteractive

echo "==> Обновление пакетов"
apt-get update -y
apt-get install -y nginx php-fpm php-cli php-mbstring unzip rsync certbot python3-certbot-nginx ufw

PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
echo "==> PHP $PHPV"

mkdir -p "$SITE_DIR"

echo "==> Настройка Nginx"
cat > /etc/nginx/sites-available/kombiner <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN:-_};

    root ${SITE_DIR};
    index index.html index.php;

    client_max_body_size 10m;

    # данные и фото
    location / {
        try_files \$uri \$uri/ =404;
    }

    # PHP (страница управления)
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php${PHPV}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
    }

    # не отдавать служебные файлы
    location ~ /\. {
        deny all;
    }
}
EOF

ln -sf /etc/nginx/sites-available/kombiner /etc/nginx/sites-enabled/kombiner
rm -f /etc/nginx/sites-enabled/default

nginx -t
systemctl reload nginx

echo "==> Права"
chown -R www-data:www-data "$SITE_DIR"
find "$SITE_DIR" -type d -exec chmod 755 {} \;
find "$SITE_DIR" -type f -exec chmod 644 {} \;

echo "==> Брандмауэр"
ufw allow OpenSSH >/dev/null 2>&1 || true
ufw allow 80/tcp >/dev/null 2>&1 || true
ufw allow 443/tcp >/dev/null 2>&1 || true
ufw --force enable >/dev/null 2>&1 || true

if [ -n "$DOMAIN" ]; then
  echo
  echo "==> Сервер настроен. Когда DNS домена ${DOMAIN} будет указывать на этот IP,"
  echo "    выпустите сертификат:"
  echo "      certbot --nginx -d ${DOMAIN} -d www.${DOMAIN} --redirect"
  echo
fi

echo "Готово. Проверьте: http://${DOMAIN:-IP-сервера}/"
