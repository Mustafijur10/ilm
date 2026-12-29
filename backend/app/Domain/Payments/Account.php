<?php

namespace App\Domain\Payments;

use App\Domain\Payments\Enums\PaymentMethod;

/** The accounts of the ledger. */
enum Account: string
{
    // Money ILM has or will get.
    case Bkash = 'bkash';
    case Nagad = 'nagad';
    case Card = 'card';
    case Bank = 'bank';
    case Cash = 'cash';

    // Costs.
    case GatewayFees = 'gateway_fees';

    case CostSalaries = 'cost_salaries';
    case CostCoordinators = 'cost_coordinators';
    case CostMarketing = 'cost_marketing';
    case CostSoftware = 'cost_software';
    case CostOffice = 'cost_office';
    case CostOther = 'cost_other';
    case ReferralCosts = 'referral_costs';

    // Income.
    case MatchingIncome = 'matching_income';
    case PlacementIncome = 'placement_income';
    case ClassIncome = 'class_income';
    case AcademyIncome = 'academy_income';
    case ConsultIncome = 'consult_income';

    /** Families paid for classes that did not take place yet. */
    case AcademyHeld = 'academy_held';

    /** Clients paid for sessions that did not take place yet. */
    case ConsultHeld = 'consult_held';

    /** Money that changes from one currency into another. */
    case Exchange = 'exchange';

    /** Money ILM holds for a teacher until the next payout. */
    case TeacherShare = 'teacher_share';

    /** Paid twice or too late: it belongs to the payer until it is sent back. */
    case ToReturn = 'to_return';

    /** @return list<self> What ILM earns. */
    public static function income(): array
    {
        return [self::MatchingIncome, self::PlacementIncome, self::ClassIncome, self::AcademyIncome, self::ConsultIncome];
    }

    /** @return list<self> What ILM pays for itself. */
    public static function costs(): array
    {
        return [
            self::CostSalaries, self::CostCoordinators, self::CostMarketing, self::ReferralCosts, self::CostSoftware, self::GatewayFees,
            self::CostOffice, self::CostOther,
        ];
    }

    /** @return list<self> Where money really is. */
    public static function money(): array
    {
        return [self::Bkash, self::Nagad, self::Card, self::Bank, self::Cash];
    }

    public static function of(PaymentMethod $method): self
    {
        return self::from($method->value);
    }
}
