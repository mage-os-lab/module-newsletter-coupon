<?php
declare(strict_types=1);

namespace MageOS\NewsletterCoupon\Plugin;

use Magento\Quote\Model\Quote\Address;
use Magento\SalesRule\Model\CouponFactory;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\ValidateCoupon;
use MageOS\NewsletterCoupon\Api\SubscriberInformationRepositoryInterface;
use MageOS\NewsletterCoupon\Helper\ConfigurationHelper;

/**
 * Rejects expired newsletter coupons, or coupons of disabled subscriptions, during totals collection,
 * so the check applies to every channel (cart page, REST, GraphQL, custom checkouts).
 */
class ValidateNewsletterCoupon
{
    /**
     * ValidateNewsletterCoupon constructor.
     * @param CouponFactory $couponFactory
     * @param SubscriberInformationRepositoryInterface $subscriberInformationRepository
     * @param ConfigurationHelper $configurationHelper
     */
    public function __construct(
        protected CouponFactory $couponFactory,
        protected SubscriberInformationRepositoryInterface $subscriberInformationRepository,
        protected ConfigurationHelper $configurationHelper
    )
    {
    }

    /**
     * @param ValidateCoupon $subject
     * @param bool $result
     * @param Rule $rule
     * @param Address $address
     * @param string|null $couponCode
     * @return bool
     */
    public function afterExecute(
        ValidateCoupon $subject,
        bool $result,
        Rule $rule,
        Address $address,
        ?string $couponCode = null
    ): bool {
        if (!$result
            || !$couponCode
            || !$this->configurationHelper->isCouponGenerationAvailable()
            || (int)$rule->getId() !== (int)$this->configurationHelper->getUsedSalesRuleId()
        ) {
            return $result;
        }

        $coupon = $this->couponFactory->create();
        $coupon->load($couponCode, 'code');
        if (!$coupon->getCouponId()) {
            return $result;
        }

        $subscriberInformation = $this->subscriberInformationRepository->getByCouponId($coupon->getCouponId());
        if ($subscriberInformation === null || !$subscriberInformation->getId()) {
            return $result;
        }

        $delayExpression = $this->configurationHelper->getDelayExpression();
        if ($delayExpression === null) {
            $delayExpression = CheckNewsletterCoupon::DEFAULT_DELAY_EXPRESSION;
        }
        $expirationDate = strtotime($subscriberInformation->getCreatedAt() . $delayExpression);
        $today = strtotime(date("Y-m-d"));

        if (!$subscriberInformation->getIsEnabled() || $expirationDate < $today) {
            $rule->setIsValidForAddress($address, false);
            return false;
        }

        return $result;
    }
}
