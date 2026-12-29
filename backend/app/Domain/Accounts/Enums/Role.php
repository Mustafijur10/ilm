<?php

namespace App\Domain\Accounts\Enums;

enum Role: string
{
    case Guardian = 'guardian';
    case Tutor = 'tutor';
    case Family = 'family';
    case Student = 'student';
    case Consultant = 'consultant';

    case SuperAdmin = 'super_admin';
    case Operations = 'operations';
    case AreaCoordinator = 'area_coordinator';
    case Finance = 'finance';
    case ContentEditor = 'content_editor';

    /** Roles a visitor can choose on the register page. */
    public const array SELF_REGISTER = [self::Guardian, self::Tutor, self::Family, self::Consultant];

    /** Accounts that can join online classes: students, and those who enrol their children. */
    public const array LEARNERS = [self::Student, self::Guardian, self::Family];

    public const array STAFF = [
        self::SuperAdmin,
        self::Operations,
        self::AreaCoordinator,
        self::Finance,
        self::ContentEditor,
    ];

    /**
     * The staff matrix from the design's settings page.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => Permission::cases(),
            self::Operations => [
                Permission::ApproveUsers,
                Permission::VerifyTutors,
                Permission::ManagePlacements,
                Permission::ManageClasses,
                Permission::HandleReports,
                Permission::ManageCatalog,
            ],
            self::AreaCoordinator => [
                Permission::ApproveUsers,
                Permission::VerifyTutors,
                Permission::ManagePlacements,
            ],
            self::Finance => [Permission::ChangeFees, Permission::ApprovePayouts],
            self::ContentEditor => [Permission::EditPages],
            default => [],
        };
    }
}
