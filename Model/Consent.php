<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

/**
 * Normalizes the shopper's consent from the shop's cookie banner to a `milyAnalytics` value the
 * widget accepts: `basic`, `basic,location` or `denied`. Anything else is not sent.
 */
class Consent
{
    private const ACCEPTED = [
        'basic' => 'basic',
        'basic,location' => 'basic,location',
        'denied' => 'denied',
    ];

    /**
     * The value to send, or null to send none.
     *
     * @param mixed $value
     * @return string|null
     */
    public function normalize(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $purposes = array_unique(array_filter(array_map(
            static fn (string $purpose): string => strtolower(trim($purpose)),
            explode(',', $value)
        )));
        sort($purposes);

        return self::ACCEPTED[implode(',', $purposes)] ?? null;
    }
}
