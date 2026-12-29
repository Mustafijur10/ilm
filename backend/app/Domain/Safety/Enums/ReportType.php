<?php

namespace App\Domain\Safety\Enums;

enum ReportType: string
{
    case Safety = 'safety';
    case FeeDispute = 'fee_dispute';
    case MissedClasses = 'missed_classes';
    case FakeProfile = 'fake_profile';
    case GuardianConduct = 'guardian_conduct';
    case AdvanceFee = 'advance_fee';
    case Other = 'other';

    /** Where our team starts. They can change it after reading the report. */
    public function severity(): Severity
    {
        return match ($this) {
            self::Safety => Severity::High,
            self::FeeDispute, self::FakeProfile, self::AdvanceFee => Severity::Medium,
            default => Severity::Low,
        };
    }
}
