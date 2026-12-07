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

    protected $validwhenblank = false;

    public function getFormFields(Order $order)
    {
        $fields = FieldList::create(
            TextField::create(
                'Code',
                _t(
                    'CouponForm.COUPON',
                    'Enter your coupon code if you have one.'
                )
            )
        );

        return $fields;
    }

    public function setValidWhenBlank($valid)
    {
        $this->validwhenblank = $valid;
    }

    public function validateData(Order $order, array $data)
    {
        $result = new ValidationResult();
        $code = $data['Code'];

        if ($this->validwhenblank && !$code) {
            return $result;
        }

        $rateLimiter = $this->getRateLimiter();

        if ($rateLimiter && !$rateLimiter->canAccess()) {
            $result->addError(
                _t(__CLASS__ . '.TOOMANYATTEMPTS', 'Too many coupon attempts. Please wait a moment and try again.'),
                'Code'
            );

            throw new ValidationException($result);
        }

        // check the coupon exists, and can be used
        if ($coupon = OrderCoupon::get_by_code($code)) {
            if (!$coupon->validateOrder($order, ['CouponCode' => $code])) {
                $result->addError($this->couponErrorMessage($coupon), 'Code');

                throw new ValidationException($result);
            }
        } else {
            if ($rateLimiter) {
                $rateLimiter->hit();
            }

            $result->addError($this->couponErrorMessage(), 'Code');

            throw new ValidationException($result);
        }

        if ($rateLimiter) {
            $rateLimiter->clearAttempts();
        }

        return $result;
    }

    protected function couponErrorMessage(?OrderCoupon $coupon = null)
    {
        if (static::config()->get('generic_coupon_errors')) {
            return _t(__CLASS__ . '.CANNOTAPPLY', "Sorry, that coupon code can't be applied to your order.");
        }

        if ($coupon) {
            return $coupon->getMessage();
        }

        return _t('OrderCouponModifier.NOTFOUND', 'Coupon could not be found');
    }

    protected function getRateLimiter()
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

    public function getData(Order $order)
    {
        return [
            'Code' => Controller::curr()->getRequest()->getSession()->get('cart.couponcode')
        ];
    }

    public function setData(Order $order, array $data)
    {
        if ($data['Code']) {
            Controller::curr()->getRequest()->getSession()->set('cart.couponcode', strtoupper($data['Code']));
        }

        $order->getModifier(OrderDiscountModifier::class, true);
    }
}
