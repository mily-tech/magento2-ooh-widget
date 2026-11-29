# Mily OOH Checkout Widget for Magento 2

Shows the Mily pickup point widget (parcel lockers and parcel shops) in the Magento checkout and
saves the point the shopper chose on the order.

## Development

A local Mage-OS shop in Docker. This repository is mounted into its `app/code/Mily/OohWidget`, so
edits apply at once; shops install the package into `vendor/` with Composer instead. Emails the
shop sends land in Mailpit at http://localhost:8025.

```bash
cp dev/.env.example dev/.env
docker compose -f dev/docker-compose.yml up -d --build
docker compose -f dev/docker-compose.yml exec php sh /module/dev/install.sh
```

The shop runs at http://localhost:8080, the admin at http://localhost:8080/admin with the
credentials from `dev/.env`.

Run `bin/magento` as `www-data` (`exec -u www-data`), or the files it writes lock the shop out
of its own cache.

Checks:

```bash
docker compose -f dev/docker-compose.yml exec -u www-data php bin/magento module:status Mily_OohWidget
docker compose -f dev/docker-compose.yml exec php vendor/bin/phpcs --standard=Magento2 --extensions=php,phtml --ignore=/module/dev,/module/vendor /module
docker compose -f dev/docker-compose.yml exec php vendor/bin/phpunit -c /module/phpunit.xml.dist
```
