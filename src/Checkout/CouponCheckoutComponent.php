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
use SilverStripe\Core\Cache\RateLimiter;
use SilverShop\Model\Order;

class CouponCheckoutComponent extends CheckoutComponent
{
    /**
     * Unknown codes allowed from one IP before it is blocked for apply_attempt_decay minutes.
     * 0 disables the limit.
     */
    private static $apply_attempt_limit = 10;

    private static $apply_attempt_decay = 5;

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

        $rateLimiter = $this->getRateLimiter();

        if ($rateLimiter && !$rateLimiter->canAccess()) {
            $validationResult->addError(
                _t(__CLASS__ . '.TOOMANYATTEMPTS', 'Too many coupon attempts. Please wait a moment and try again.'),
                'Code'
            );

            throw ValidationException::create($validationResult);
        }

        // check the coupon exists, and can be used
        if ($coupon = OrderCoupon::get_by_code($code)) {
            if (!$coupon->validateOrder($order, ['CouponCode' => $code])) {
                $validationResult->addError($this->couponErrorMessage($coupon), 'Code');

                throw ValidationException::create($validationResult);
            }
        } else {
            if ($rateLimiter) {
                $rateLimiter->hit();
            }

            $validationResult->addError($this->couponErrorMessage(), 'Code');

            throw ValidationException::create($validationResult);
        }

        if ($rateLimiter) {
            $rateLimiter->clearAttempts();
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

    protected function getRateLimiter(): ?RateLimiter
    {
        $limit = (int) static::config()->get('apply_attempt_limit');
        $controller = Controller::has_curr() ? Controller::curr() : null;

        if ($limit <= 0 || !$controller) {
            return null;
        }

        $ip = $controller->getRequest()->getIP() ?: 'unknown';
        $decay = max(1, (int) static::config()->get('apply_attempt_decay'));

        return RateLimiter::create('shop-coupon-apply-' . md5($ip), $limit, $decay);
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
