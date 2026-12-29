<?php

namespace App\Domain\Accounts\Enums;

enum OtpPurpose: string
{
    case Register = 'register';
    /** Joins an online class; makes the account when there is none. */
    case Join = 'join';
    case Login = 'login';
    case StaffLogin = 'staff_login';
    case ResetPassword = 'reset_password';
}
