#!/bin/sh
# Applies the Mily settings from dev/.env to the local shop. The key is never printed.
# Run: docker compose -f dev/docker-compose.yml exec -u www-data php sh /module/dev/configure.sh
# After editing dev/.env, recreate the container first: docker compose -f dev/docker-compose.yml up -d --force-recreate php
set -eu

cd /var/www/html

bin/magento config:set mily_ooh/general/enabled 1
bin/magento config:set mily_ooh/general/shipping_methods flatrate_flatrate
# A second method, to check that switching away hides the widget.
bin/magento config:set carriers/freeshipping/active 1

if [ -n "${MILY_API_URL:-}" ]; then
  bin/magento config:set mily_ooh/advanced/api_url "$MILY_API_URL"
fi

if [ -n "${MILY_API_KEY:-}" ]; then
  bin/magento config:set mily_ooh/general/api_key "$MILY_API_KEY" > /dev/null
  echo "API key set."
else
  echo "MILY_API_KEY is empty in dev/.env: no key set."
fi

# The test widget host joins the checkout's CSP through the dev module; the file is not committed.
whitelist=/module/dev/app-code/Mily/OohWidgetDev/etc/csp_whitelist.xml
if [ -n "${MILY_WIDGET_ORIGIN:-}" ]; then
  cat > "$whitelist" <<XML
<?xml version="1.0"?>
<csp_whitelist xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
               xsi:noNamespaceSchemaLocation="urn:magento:module:Magento_Csp:etc/csp_whitelist.xsd">
    <policies>
        <policy id="frame-src">
            <values>
                <value id="mily-ooh-widget-test" type="host">$MILY_WIDGET_ORIGIN</value>
            </values>
        </policy>
    </policies>
</csp_whitelist>
XML
else
  rm -f "$whitelist"
fi

bin/magento cache:flush > /dev/null
