<?php

namespace SilverShop\Discounts\Extensions;

use SilverStripe\ORM\DataExtension;
use SilverStripe\Core\Config\Config;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordViewer;
use SilverStripe\ORM\ArrayList;
use SilverStripe\ORM\DB;
use SilverShop\Discounts\Model\Discount;
use SilverShop\Discounts\Model\PartialUseDiscount;
use SilverShop\Discounts\Model\Modifiers\OrderDiscountModifier;

class DiscountedOrderExtension extends DataExtension
{
    public function updateCMSFields(FieldList $fields)
    {
        $fields->addFieldsToTab(
            'Root.Discounts',
            $grid = new GridField(
                'Discounts',
                Config::inst()->get(Discount::class, 'plural_name'),
                $this->Discounts(),
                new GridFieldConfig_RecordViewer()
            )
        );

        $grid->setModelClass(Discount::class);
    }

    /**
     * Get all discounts that have been applied to an order.
     *
     * @return ArrayList
     */
    public function Discounts()
    {
        $finalDiscounts = new ArrayList();

        foreach ($this->owner->Modifiers() as $modifier) {
            if ($modifier instanceof OrderDiscountModifier) {
                foreach ($modifier->Discounts() as $discount) {
                    $finalDiscounts->push($discount);
                }
            }
        }

        foreach ($this->owner->Items() as $item) {
            foreach ($item->Discounts() as $discount) {
                $finalDiscounts->push($discount);
            }
        }

        $finalDiscounts->removeDuplicates();

        return $finalDiscounts;
    }

    /**
     * Re-check use limits under a lock before a cart's payment is created, so two checkouts can't
     * both pass the check before either payment exists. The lock is held until the request ends.
     */
    public function canPay($member = null)
    {
        if (!$this->owner->IsCart()) {
            return null;
        }

        foreach ($this->owner->Discounts() as $discount) {
            if (!$discount->UseLimit) {
                continue;
            }

            if (!DB::get_conn()->getLock('silvershop-discount-use-' . $discount->ID, 10)
                || $discount->getUseCount($this->owner->ID) >= $discount->UseLimit
            ) {
                return false;
            }
        }

        return null;
    }

    /**
     * Remove any partial discounts
     */
    public function onPlaceOrder()
    {
        $partials = $this->owner->Discounts()->filter('ClassName', PartialUseDiscount::class);

        foreach ($partials as $discount) {
            //only bother creating a remainder discount, if savings have been made
            if ($savings = $discount->getSavingsForOrder($this->owner)) {
                $discount->createRemainder($savings);
                //deactivate discounts
                $discount->Active = false;
                $discount->write();
            }
        }
    }

    /**
     * Remove discounts
     */
    public function removeDiscounts()
    {
        foreach ($this->owner->Items() as $item) {
            $item->Discounts()->removeAll();
        }
        foreach ($this->owner->Modifiers() as $modifier) {
            if ($modifier instanceof OrderDiscountModifier) {
                $modifier->Discounts()->removeAll();
            }
        }
    }
}
