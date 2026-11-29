#!/bin/sh
# Switches an installed dev shop to the Hyvä theme with the Luma checkout (Hyvä theme fallback),
# the setup most Hyvä shops without Hyvä Checkout use. Installs from Hyvä's public GitHub repos.
# Run in its own stack, after install.sh:
#   docker compose -p mily-magento-hyva -f dev/docker-compose.yml exec php sh /module/dev/install-hyva.sh
set -eu

cd /var/www/html

for package in magento2-theme-module magento2-default-theme magento2-default-theme-csp \
  magento2-base-layout-reset magento2-compat-module-fallback magento2-mollie-theme-bundle \
  magento2-luma-checkout magento2-theme-fallback magento2-order-cancellation-webapi magento2-email-module; do
  composer config "repositories.hyva-themes/$package" git "https://github.com/hyva-themes/$package.git"
done
composer require --no-interaction hyva-themes/magento2-default-theme hyva-themes/magento2-theme-fallback \
  hyva-themes/magento2-luma-checkout

bin/magento setup:upgrade

# Hyvä for the store, Luma on the checkout (paths from Hyva_LumaCheckout's defaults).
theme_id=$(php -r "
require 'app/bootstrap.php';
\$om = Magento\Framework\App\Bootstrap::create(BP, \$_SERVER)->getObjectManager();
echo \$om->create(Magento\Theme\Model\ResourceModel\Theme\Collection::class)
    ->getThemeByFullPath('frontend/Hyva/default')->getId();
")
bin/magento config:set design/theme/theme_id "$theme_id"
bin/magento config:set hyva_theme_fallback/general/enable 1
bin/magento config:set hyva_theme_fallback/general/theme_full_path frontend/Magento/luma

chown -R www-data:www-data var generated pub app/etc
su www-data -s /bin/sh -c "bin/magento cache:flush"
