#!/bin/sh
# Installs Mage-OS with the module into the php container's /var/www/html.
# Run once: docker compose -f dev/docker-compose.yml exec php sh /module/dev/install.sh
# Another Mage-OS release, as its own stack (stop the main one first, they share ports):
#   docker compose -p mily-magento-248 -f dev/docker-compose.yml up -d --build
#   docker compose -p mily-magento-248 -f dev/docker-compose.yml exec -e MAGEOS_VERSION=2.3.0 php sh /module/dev/install.sh
# Running it again reinstalls the shop and wipes its database.
set -eu

cd /var/www/html

if [ ! -f bin/magento ]; then
  composer create-project --no-interaction --no-install --repository-url=https://repo.mage-os.org/ \
    "mage-os/project-community-edition${MAGEOS_VERSION:+=$MAGEOS_VERSION}" /tmp/magento
  # Older releases pin libraries with known advisories; fine for a local test shop only.
  composer --working-dir=/tmp/magento config audit.block-insecure false
  composer --working-dir=/tmp/magento install --no-interaction
  cp -a /tmp/magento/. /var/www/html/
  rm -rf /tmp/magento
fi

bin/magento setup:install \
  --base-url="$BASE_URL" \
  --db-host=db --db-name=magento --db-user=magento --db-password=magento \
  --admin-firstname=Admin --admin-lastname=Mily --admin-email=admin@example.com \
  --admin-user="$ADMIN_USER" --admin-password="$ADMIN_PASSWORD" \
  --language=en_US --currency=RSD --timezone=Europe/Belgrade --use-rewrites=1 \
  --search-engine=opensearch --opensearch-host=opensearch --opensearch-port=9200 \
  --backend-frontname=admin \
  --cleanup-database

# Admin without two-factor sign-in. Older Mage-OS releases have no PasskeyAuth.
bin/magento module:disable MageOS_PasskeyAuth Magento_TwoFactorAuth \
  || bin/magento module:disable Magento_TwoFactorAuth
# Dev-only module from dev/app-code: allows Mily's dev widget in the checkout's CSP.
bin/magento module:enable Mily_OohWidgetDev
bin/magento deploy:mode:set developer
# Plain admin URLs, so a page can be opened by its address.
bin/magento config:set admin/security/use_form_key 0
# Emails go to the mail container. A release without the SMTP setting sends no emails.
bin/magento config:set system/smtp/transport smtp \
  && bin/magento config:set system/smtp/host mail \
  && bin/magento config:set system/smtp/port 1025 \
  || echo "No SMTP setting in this release: emails are not sent."
bin/magento setup:upgrade
bin/magento cache:flush
# Only what Magento writes to; the mounted module stays as it is on the host.
chown -R www-data:www-data var generated pub app/etc
su www-data -s /bin/sh /module/dev/configure.sh
su www-data -s /bin/sh -c "php /module/dev/seed-product.php && php /module/dev/seed-customer.php && bin/magento indexer:reindex"
