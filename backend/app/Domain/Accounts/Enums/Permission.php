<?php

namespace App\Domain\Accounts\Enums;

enum Permission: string
{
    case ApproveUsers = 'approve_users';
    case VerifyTutors = 'verify_tutors';
    case ManagePlacements = 'manage_placements';
    case ManageClasses = 'manage_classes';
    case ChangeFees = 'change_fees';
    case ApprovePayouts = 'approve_payouts';
    case HandleReports = 'handle_reports';
    case EditPages = 'edit_pages';
    case ManageCatalog = 'manage_catalog';
    case ManageSettings = 'manage_settings';
}
