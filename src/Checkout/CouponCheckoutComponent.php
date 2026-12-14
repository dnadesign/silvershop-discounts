<?php

namespace SilverShop\Discounts\Checkout;

use SilverShop\Checkout\Component\CheckoutComponent;
use SilverShop\Discounts\Model\OrderCoupon;
use SilverShop\Discounts\Model\Modifiers\OrderDiscountModifier;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\ValidationResult;
use SilverStripe\ORM\ValidationException;
use SilverStripe\Control\Controller;
use SilverShop\Model\Order;

class CouponCheckoutComponent extends CheckoutComponent
{
    /**
     * Use one message for unknown and invalid codes, so responses don't reveal which codes exist.
     */
    private static $generic_coupon_errors = false;

    protected bool $validwhenblank = false;

    public function getFormFields(Order $order): FieldList
    {
        return FieldList::create(
            TextField::create(
                'Code',
                _t(
                    'CouponForm.COUPON',
                    'Enter your coupon code if you have one.'
                )
            )
        );
    }

    public function setValidWhenBlank(bool $valid): void
    {
        $this->validwhenblank = $valid;
    }

    public function validateData(Order $order, array $data): bool
    {
        $validationResult = ValidationResult::create();
        $code = $data['Code'];

        if ($this->validwhenblank && !$code) {
            return $validationResult->isValid();
        }

        // check the coupon exists, and can be used
        if ($coupon = OrderCoupon::get_by_code($code)) {
            if (!$coupon->validateOrder($order, ['CouponCode' => $code])) {
                $validationResult->addError($this->couponErrorMessage($coupon), 'Code');

                throw ValidationException::create($validationResult);
            }
        } else {
            $validationResult->addError($this->couponErrorMessage(), 'Code');

            throw ValidationException::create($validationResult);
        }

        return $validationResult->isValid();
    }

    protected function couponErrorMessage(?OrderCoupon $coupon = null): string
    {
        if (static::config()->get('generic_coupon_errors')) {
            return _t(__CLASS__ . '.CANNOTAPPLY', "Sorry, that coupon code can't be applied to your order.");
        }

        if ($coupon) {
            return $coupon->getMessage();
        }

        return _t('OrderCouponModifier.NOTFOUND', 'Coupon could not be found');
    }

    public function getData(Order $order): array
    {
        return [
            'Code' => Controller::curr()->getRequest()->getSession()->get('cart.couponcode')
        ];
    }

    public function setData(Order $order, array $data): Order
    {
        if ($data['Code']) {
            Controller::curr()->getRequest()->getSession()->set('cart.couponcode', strtoupper((string) $data['Code']));
        }

        $order->getModifier(OrderDiscountModifier::class, true);
        return $order;
    }
}
