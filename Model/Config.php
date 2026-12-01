<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The module's settings: Stores > Configuration > Sales > Mily pickup point widget.
 */
class Config
{
    public const XML_ENABLED = 'mily_ooh/general/enabled';
    public const XML_API_KEY = 'mily_ooh/general/api_key';
    public const XML_SHIPPING_METHODS = 'mily_ooh/general/shipping_methods';
    public const XML_HIDE_CASH_ON_DELIVERY = 'mily_ooh/general/hide_cash_on_delivery';
    public const XML_CASH_ON_DELIVERY_RULE = 'mily_ooh/general/cash_on_delivery_rule';
    public const XML_CASH_PAYMENT_METHODS = 'mily_ooh/general/cash_payment_methods';
    public const XML_LANGUAGE = 'mily_ooh/general/language';
    public const XML_DESKTOP_DISPLAY = 'mily_ooh/general/desktop_display';
    public const XML_HEIGHT_DESKTOP = 'mily_ooh/general/height_desktop';
    public const XML_HEIGHT_MOBILE = 'mily_ooh/general/height_mobile';
    public const XML_API_URL = 'mily_ooh/advanced/api_url';
    public const XML_WIDGET_URL = 'mily_ooh/advanced/widget_url';
    public const XML_OWN_METHOD_ACTIVE = 'carriers/milyooh/active';

    /** The module's own shipping method, Model\Carrier\PickupPoint. */
    public const OWN_METHOD = 'milyooh_pickup';

    /** Cash on delivery rules: hidden for a point that takes neither cash nor card, or no cash. */
    public const RULE_NEITHER = 'neither';
    public const RULE_NO_CASH = 'no_cash';

    /** Where the widget shows on a desktop: in the checkout, or in a window opened from a button. */
    public const DISPLAY_INLINE = 'inline';
    public const DISPLAY_WINDOW = 'window';

    private const DEFAULT_API_URL = 'https://api.app.milytech.com';
    private const DEFAULT_WIDGET_ORIGIN = 'https://ooh-widget.milytech.com';
    private const DEFAULT_HEIGHT_DESKTOP = '600px';
    private const DEFAULT_HEIGHT_MOBILE = '85vh';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param LocaleMapper $localeMapper
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly LocaleMapper $localeMapper
    ) {
    }

    /**
     * Whether the widget is on for the website.
     *
     * @param int|null $websiteId
     * @return bool
     */
    public function isEnabled(?int $websiteId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_WEBSITE, $websiteId);
    }

    /**
     * The API key, or an empty string.
     *
     * Stored encrypted; the `backend_model` in config.xml makes Magento decrypt it on read.
     *
     * @param int|null $websiteId
     * @return string
     */
    public function getApiKey(?int $websiteId = null): string
    {
        return $this->websiteValue(self::XML_API_KEY, $websiteId);
    }

    /**
     * The widget API's base URL, without a trailing slash.
     *
     * @param int|null $websiteId
     * @return string
     */
    public function getApiUrl(?int $websiteId = null): string
    {
        $url = rtrim($this->websiteValue(self::XML_API_URL, $websiteId), '/');

        return $url === '' ? self::DEFAULT_API_URL : $url;
    }

    /**
     * The widget's origin, which the checkout's CSP lets load in an iframe.
     *
     * An `https://` origin (host and optional port) from the settings, else production's.
     *
     * @param int|null $websiteId
     * @return string
     */
    public function getWidgetOrigin(?int $websiteId = null): string
    {
        $url = $this->websiteValue(self::XML_WIDGET_URL, $websiteId);

        return preg_match('#^(https://[a-z0-9.-]+(?::\d{1,5})?)(?:/\S*)?$#i', $url, $match)
            ? $match[1]
            : self::DEFAULT_WIDGET_ORIGIN;
    }

    /**
     * Shipping method codes (`carrier_method`) that show the widget.
     *
     * The ones from the settings, and the module's own method when it is on.
     *
     * @param int|null $websiteId
     * @return string[]
     */
    public function getShippingMethods(?int $websiteId = null): array
    {
        $codes = $this->codes(self::XML_SHIPPING_METHODS, $websiteId);
        if ($this->scopeConfig->isSetFlag(self::XML_OWN_METHOD_ACTIVE, ScopeInterface::SCOPE_WEBSITE, $websiteId)) {
            $codes[] = self::OWN_METHOD;
        }

        return array_values(array_unique($codes));
    }

    /**
     * Whether the shop's rule hides cash on delivery for a point that takes these.
     *
     * @param bool $payByCash
     * @param bool $payByCard
     * @param int|null $websiteId
     * @return bool
     */
    public function hidesCashOnDeliveryFor(bool $payByCash, bool $payByCard, ?int $websiteId = null): bool
    {
        if ($payByCash) {
            return false;
        }

        return !$payByCard
            || $this->websiteValue(self::XML_CASH_ON_DELIVERY_RULE, $websiteId) === self::RULE_NO_CASH;
    }

    /**
     * Payment method codes that count as cash on delivery.
     *
     * None when the widget or the option is off.
     *
     * @param int|null $websiteId
     * @return string[]
     */
    public function getCashPaymentMethods(?int $websiteId = null): array
    {
        $hide = $this->isEnabled($websiteId) && $this->scopeConfig->isSetFlag(
            self::XML_HIDE_CASH_ON_DELIVERY,
            ScopeInterface::SCOPE_WEBSITE,
            $websiteId
        );

        return $hide ? $this->codes(self::XML_CASH_PAYMENT_METHODS, $websiteId) : [];
    }

    /**
     * Widget language for the store view: the fixed one from the settings, else from its locale.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getWidgetLocale(?int $storeId = null): string
    {
        $language = (string)$this->scopeConfig->getValue(
            self::XML_LANGUAGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($language === 'sr' || $language === 'en') {
            return $language;
        }

        $storeLocale = (string)$this->scopeConfig->getValue(
            'general/locale/code',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $this->localeMapper->toWidgetLocale($storeLocale);
    }

    /**
     * Where the widget shows on a desktop; a phone always shows it in the checkout.
     *
     * @param int|null $websiteId
     * @return string DISPLAY_INLINE or DISPLAY_WINDOW
     */
    public function getDesktopDisplay(?int $websiteId = null): string
    {
        return $this->websiteValue(self::XML_DESKTOP_DISPLAY, $websiteId) === self::DISPLAY_WINDOW
            ? self::DISPLAY_WINDOW
            : self::DISPLAY_INLINE;
    }

    /**
     * Iframe height on desktop, as a CSS length.
     *
     * @param int|null $websiteId
     * @return string
     */
    public function getHeightDesktop(?int $websiteId = null): string
    {
        return $this->cssLength(
            $this->websiteValue(self::XML_HEIGHT_DESKTOP, $websiteId),
            self::DEFAULT_HEIGHT_DESKTOP
        );
    }

    /**
     * Iframe height on a phone, as a CSS length.
     *
     * @param int|null $websiteId
     * @return string
     */
    public function getHeightMobile(?int $websiteId = null): string
    {
        return $this->cssLength(
            $this->websiteValue(self::XML_HEIGHT_MOBILE, $websiteId),
            self::DEFAULT_HEIGHT_MOBILE
        );
    }

    /**
     * A website-scope value as a trimmed string.
     *
     * @param string $path
     * @param int|null $websiteId
     * @return string
     */
    private function websiteValue(string $path, ?int $websiteId): string
    {
        return trim((string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_WEBSITE, $websiteId));
    }

    /**
     * A comma-separated website-scope value as a list of codes.
     *
     * @param string $path
     * @param int|null $websiteId
     * @return string[]
     */
    private function codes(string $path, ?int $websiteId): array
    {
        $codes = array_map('trim', explode(',', $this->websiteValue($path, $websiteId)));

        return array_values(array_filter($codes, static fn (string $code): bool => $code !== ''));
    }

    /**
     * The value when it is a plain px, vh or % length, else the default.
     *
     * @param string $value
     * @param string $default
     * @return string
     */
    private function cssLength(string $value, string $default): string
    {
        return preg_match('/^\d{1,4}(px|vh|%)$/', $value) ? $value : $default;
    }
}
