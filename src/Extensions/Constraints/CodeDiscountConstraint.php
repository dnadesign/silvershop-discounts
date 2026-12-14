<?php

namespace SilverShop\Discounts\Extensions\Constraints;

use SilverShop\Discounts\Model\Discount;
use SilverStripe\ORM\DataList;

/**
 * @property ?string $Code
 */
class CodeDiscountConstraint extends DiscountConstraint
{
    private static array $db = [
        'Code' => 'Varchar(25)'
    ];

    public function filter(DataList $dataList): DataList
    {
        if ($code = $this->findCouponCode()) {
            return $dataList->where(['("Code" IS NULL) OR ("Code" = ?)' => $code]);
        }

        return $dataList->where('"Code" IS NULL');
    }

    public function check(Discount $discount): bool
    {
        $code = strtolower($this->findCouponCode() ?? '');

        if ($discount->Code && ($code !== strtolower($discount->Code ?? ''))) {
            $this->error("Coupon code doesn't match " . $code);
            return false;
        }

        return true;
    }

    protected function findCouponCode(): ?string
    {
        return $this->context['CouponCode'] ?? null;
    }
}
