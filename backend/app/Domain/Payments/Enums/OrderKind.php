<?php

namespace App\Domain\Payments\Enums;

use App\Domain\Academy\Subscriptions;
use App\Domain\Classes\Enrolments;
use App\Domain\Classes\ListingFee;
use App\Domain\Consultancy\Bookings;
use App\Domain\Matching\AssistedMatching;
use App\Domain\Payments\Orders\Sale;
use App\Domain\Placements\PlacementFees;

enum OrderKind: string
{
    case Matching = 'matching';
    case PlacementFee = 'placement_fee';
    case ClassMonth = 'class_month';
    case ClassListing = 'class_listing';
    case AcademyMonth = 'academy_month';
    case Consultation = 'consultation';

    /** What happens when an order of this kind is paid or refunded. */
    public function sale(): Sale
    {
        return app(match ($this) {
            self::Matching => AssistedMatching::class,
            self::PlacementFee => PlacementFees::class,
            self::ClassMonth => Enrolments::class,
            self::ClassListing => ListingFee::class,
            self::AcademyMonth => Subscriptions::class,
            self::Consultation => Bookings::class,
        });
    }

    /** Coupons and credit lower only what ILM itself earns. */
    public function allowsDiscounts(): bool
    {
        return $this === self::Matching;
    }
}
