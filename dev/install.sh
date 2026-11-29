#!/bin/sh
# Installs Mage-OS with the module into the php container's /var/www/html.
# Run once: docker compose -f dev/docker-compose.yml exec php sh /module/dev/install.sh
# Running it again reinstalls the shop and wipes its database.
set -eu

cd /var/www/html

if [ ! -f bin/magento ]; then
  composer create-project --no-interaction --repository-url=https://repo.mage-os.org/ \
    mage-os/project-community-edition /tmp/magento
  cp -a /tmp/magento/. /var/www/html/
  rm -rf /tmp/magento
fi

composer config repositories.mily path /module
composer require --no-interaction 'mily/module-ooh-widget:*@dev'

bin/magento setup:install \
  --base-url="$BASE_URL" \
  --db-host=db --db-name=magento --db-user=magento --db-password=magento \
  --admin-firstname=Admin --admin-lastname=Mily --admin-email=admin@example.com \
  --admin-user="$ADMIN_USER" --admin-password="$ADMIN_PASSWORD" \
  --language=en_US --currency=RSD --timezone=Europe/Belgrade --use-rewrites=1 \
  --search-engine=opensearch --opensearch-host=opensearch --opensearch-port=9200 \
  --backend-frontname=admin \
  --cleanup-database

bin/magento module:disable MageOS_PasskeyAuth Magento_TwoFactorAuth
bin/magento deploy:mode:set developer
bin/magento setup:upgrade
bin/magento cache:flush
chown -R www-data:www-data /var/www/html
