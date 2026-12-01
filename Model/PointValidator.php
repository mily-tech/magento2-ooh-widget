<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Framework\Exception\LocalizedException;
use Mily\OohWidget\Api\Data\PointInterface;

/**
 * Checks a point sent from the checkout and turns it into quote and order columns.
 *
 * The point comes from the shopper's browser, so only its shape is checked: Mily stores no selection
 * to check it against.
 */
class PointValidator
{
    /** Column => [getter, max length, required]. */
    private const TEXT_FIELDS = [
        'mily_point_id' => ['getId', 64, true],
        'mily_point_carrier' => ['getCarrier', 64, true],
        'mily_point_name' => ['getName', 255, false],
        'mily_point_address' => ['getAddress', 255, false],
        'mily_point_town' => ['getTown', 128, false],
        'mily_point_town_id' => ['getTownId', 64, false],
    ];

    private const KINDS = ['parcel_locker', 'parcel_shop'];

    /**
     * The point's values keyed by column.
     *
     * @param PointInterface|null $point
     * @return array<string, string|int|null>
     * @throws LocalizedException when the point is missing or malformed
     */
    public function toColumns(?PointInterface $point): array
    {
        if ($point === null) {
            throw new LocalizedException(__('Select pickup point'));
        }

        $columns = [];
        foreach (self::TEXT_FIELDS as $column => [$getter, $maxLength, $required]) {
            $columns[$column] = $this->text($point->$getter(), $maxLength, $required);
        }

        // A kind this version does not know is left out, not refused: a new one at Mily must not
        // stop the checkout.
        $kind = $point->getKind();
        $columns['mily_point_kind'] = in_array($kind, self::KINDS, true) ? $kind : null;
        $columns['mily_point_pay_by_cash'] = $point->getPayByCash() ? 1 : 0;
        $columns['mily_point_pay_by_card'] = $point->getPayByCard() ? 1 : 0;

        return $columns;
    }

    /**
     * Columns that clear a saved point.
     *
     * @return array<string, null>
     */
    public function emptyColumns(): array
    {
        $columns = array_fill_keys(array_keys(self::TEXT_FIELDS), null);
        $columns['mily_point_kind'] = null;
        $columns['mily_point_pay_by_cash'] = null;
        $columns['mily_point_pay_by_card'] = null;

        return $columns;
    }

    /**
     * Valid UTF-8 text within its length, without control characters; null when empty and optional.
     *
     * @param mixed $value
     * @param int $maxLength
     * @param bool $required
     * @return string|null
     * @throws LocalizedException
     */
    private function text($value, int $maxLength, bool $required): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                throw $this->invalid();
            }

            return null;
        }
        if (!is_string($value)
            || !mb_check_encoding($value, 'UTF-8')
            || mb_strlen($value) > $maxLength
            || preg_match('/[\x00-\x1F\x7F]/', $value)
        ) {
            throw $this->invalid();
        }

        return $value;
    }

    /**
     * The error for a malformed point.
     *
     * @return LocalizedException
     */
    private function invalid(): LocalizedException
    {
        return new LocalizedException(__('The pickup point could not be saved. Select it again.'));
    }
}
