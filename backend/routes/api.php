<?php

use App\Domain\Accounts\Enums\Permission;
use App\Domain\Accounts\Enums\Role;
use App\Http\Controllers\Api\V1\AcademyController;
use App\Http\Controllers\Api\V1\Admin\AcademyController as AdminAcademyController;
use App\Http\Controllers\Api\V1\Admin\AccessController;
use App\Http\Controllers\Api\V1\Admin\ApprovalController;
use App\Http\Controllers\Api\V1\Admin\BannerController;
use App\Http\Controllers\Api\V1\Admin\CatalogController;
use App\Http\Controllers\Api\V1\Admin\ClassController as AdminClassController;
use App\Http\Controllers\Api\V1\Admin\ConsultancyController as AdminConsultancyController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\FinanceController;
use App\Http\Controllers\Api\V1\Admin\MarketingController;
use App\Http\Controllers\Api\V1\Admin\MessageController;
use App\Http\Controllers\Api\V1\Admin\PageController;
use App\Http\Controllers\Api\V1\Admin\PaymentController;
use App\Http\Controllers\Api\V1\Admin\PayoutController;
use App\Http\Controllers\Api\V1\Admin\PlacementController as AdminPlacementController;
use App\Http\Controllers\Api\V1\Admin\RequirementController;
use App\Http\Controllers\Api\V1\Admin\SafetyController;
use App\Http\Controllers\Api\V1\Admin\SearchController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\TeamController;
use App\Http\Controllers\Api\V1\Admin\TutorController;
use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\MyDataController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\ClassFileController;
use App\Http\Controllers\Api\V1\ClassroomController;
use App\Http\Controllers\Api\V1\ConsultancyController;
use App\Http\Controllers\Api\V1\Consultant\BookingController as ConsultantBookingController;
use App\Http\Controllers\Api\V1\Consultant\ProfileController as ConsultantProfileController;
use App\Http\Controllers\Api\V1\ConsultBookingController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\EarningsController;
use App\Http\Controllers\Api\V1\Family\AcademyController as FamilyAcademyController;
use App\Http\Controllers\Api\V1\Guardian\PlacementController as GuardianPlacementController;
use App\Http\Controllers\Api\V1\Guardian\RequirementController as GuardianRequirementController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LiveRoomController;
use App\Http\Controllers\Api\V1\NoteController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PhotoController;
use App\Http\Controllers\Api\V1\PublicInfoController;
use App\Http\Controllers\Api\V1\ReferralController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RequirementHintController;
use App\Http\Controllers\Api\V1\Student\ClassController as StudentClassController;
use App\Http\Controllers\Api\V1\Student\WorkController as StudentWorkController;
use App\Http\Controllers\Api\V1\Teacher\AcademyController as TeacherAcademyController;
use App\Http\Controllers\Api\V1\Teacher\ClassroomController as TeacherClassroomController;
use App\Http\Controllers\Api\V1\Teacher\WorkController as TeacherWorkController;
use App\Http\Controllers\Api\V1\Tutor\JobController;
use App\Http\Controllers\Api\V1\Tutor\PlacementController as TutorPlacementController;
use App\Http\Controllers\Api\V1\Tutor\ProfileController;
use App\Http\Controllers\Api\V1\Tutor\VerificationController;
use App\Http\Controllers\Api\V1\TutorSearchController;
use App\Http\Middleware\EnsureAccountReady;
use App\Http\Middleware\RequireBrowserSession;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class);
    Route::get('/site', [PublicInfoController::class, 'site']);
    Route::get('/areas', [PublicInfoController::class, 'areas']);
    Route::get('/areas/{area}/tutors', [TutorSearchController::class, 'index']);
    Route::get('/tutors', [TutorSearchController::class, 'index']);
    Route::get('/tutors/{slug}', [TutorSearchController::class, 'show']);
    Route::get('/subjects', [PublicInfoController::class, 'subjects']);
    Route::get('/requirement-hints', [RequirementHintController::class, 'show']);
    Route::post('/waitlist', [RequirementHintController::class, 'joinWaitlist'])->middleware('throttle:forms');
    Route::get('/pricing', [PublicInfoController::class, 'pricing']);
    Route::get('/pricing/quote', [PublicInfoController::class, 'quote']);
    Route::get('/photos/{name}', PhotoController::class)->where('name', '[a-z0-9]{40}\.jpg');

    Route::get('/pages', [ContentController::class, 'pages']);
    Route::get('/pages/{slug}', [ContentController::class, 'page']);
    Route::get('/content/{kind}', [ContentController::class, 'items']);
    Route::get('/banners', [ContentController::class, 'banners']);
    Route::get('/classrooms', [ClassroomController::class, 'index']);
    Route::get('/classrooms/{slug}', [ClassroomController::class, 'show']);
    Route::post('/classrooms/{slug}/waitlist', [ClassroomController::class, 'joinWaitlist'])->middleware('throttle:forms');
    Route::post('/classrooms/{slug}/join', [ClassroomController::class, 'join'])->middleware([RequireBrowserSession::class, 'throttle:auth']);
    Route::post('/contact-messages', [ContentController::class, 'contact'])->middleware('throttle:forms');
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:forms');
    Route::get('/reports', [ReportController::class, 'index'])->middleware(['auth:sanctum', EnsureAccountReady::class.':waiting']);

    Route::prefix('auth')->middleware(RequireBrowserSession::class)->group(function (): void {
        Route::get('/otp', [OtpController::class, 'show']);

        Route::middleware('throttle:auth')->group(function (): void {
            Route::post('/register', RegisterController::class);
            Route::post('/login', [LoginController::class, 'store']);
            Route::post('/otp/send', [LoginController::class, 'code']);
            Route::post('/otp/resend', [OtpController::class, 'resend']);
            Route::post('/otp/verify', [OtpController::class, 'verify']);
            Route::post('/password/forgot', [PasswordController::class, 'forgot']);
            Route::post('/password/reset', [PasswordController::class, 'reset']);
        });

        // Open to accounts that are still waiting for approval.
        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/me', [LoginController::class, 'me']);
            Route::post('/logout', [LoginController::class, 'destroy']);
            Route::post('/password/first', [PasswordController::class, 'first']);
            Route::middleware(['throttle:auth', EnsureAccountReady::class.':waiting'])->group(function (): void {
                Route::get('/my-data', [MyDataController::class, 'show']);
                Route::post('/my-data/delete', [MyDataController::class, 'destroy']);
            });
            Route::put('/password', [PasswordController::class, 'update'])->middleware(['throttle:auth', EnsureAccountReady::class.':waiting']);
        });
    });

    Route::prefix('notifications')
        ->middleware(['auth:sanctum', EnsureAccountReady::class.':waiting'])
        ->group(function (): void {
            Route::get('/', [NotificationController::class, 'index']);
            Route::post('/read', [NotificationController::class, 'readAll']);
            Route::post('/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification');
        });

    // Guardians may post while they wait; tutors see it after the approval.
    Route::prefix('guardian/requirements')
        ->middleware(['auth:sanctum', EnsureAccountReady::class.':waiting', 'role:'.Role::Guardian->value.',web'])
        ->group(function (): void {
            Route::get('/', [GuardianRequirementController::class, 'index']);
            Route::post('/', [GuardianRequirementController::class, 'store']);
            Route::get('/{requirement}', [GuardianRequirementController::class, 'show'])->whereNumber('requirement');
            Route::post('/{requirement}/close', [GuardianRequirementController::class, 'close'])->whereNumber('requirement');
            Route::post('/{requirement}/matching', [GuardianRequirementController::class, 'buyMatching'])->whereNumber('requirement');
            Route::post('/{requirement}/applications/{application}/decision', [GuardianRequirementController::class, 'decide'])
                ->whereNumber(['requirement', 'application']);
        });

    Route::prefix('guardian')
        ->middleware(['auth:sanctum', EnsureAccountReady::class, 'role:'.Role::Guardian->value.',web'])
        ->group(function (): void {
            Route::post('/applications/{application}/placement', [GuardianPlacementController::class, 'store'])->whereNumber('application');
            Route::get('/placements', [GuardianPlacementController::class, 'index']);
            Route::post('/placements/{placement}/salary', [GuardianPlacementController::class, 'salary'])->whereNumber('placement');
            Route::post('/placements/{placement}/end', [GuardianPlacementController::class, 'end'])->whereNumber('placement');
            Route::post('/placements/{placement}/review', [GuardianPlacementController::class, 'review'])->whereNumber('placement');
        });

    // The payment of a new student sends a temporary password; the result page still has to open.
    Route::get('/orders/{order}', [CheckoutController::class, 'show'])->middleware(['auth:sanctum', EnsureAccountReady::class.':waiting,first']);

    Route::middleware(['auth:sanctum', EnsureAccountReady::class.':waiting'])->prefix('orders')->group(function (): void {
        Route::get('/', [CheckoutController::class, 'index']);
        Route::post('/{order}/coupon', [CheckoutController::class, 'applyCoupon'])->middleware('throttle:payments');
        Route::delete('/{order}/coupon', [CheckoutController::class, 'removeCoupon']);
        Route::post('/{order}/pay', [CheckoutController::class, 'pay'])->middleware('throttle:payments');
        Route::post('/{order}/refund', [CheckoutController::class, 'requestRefund']);
    });

    // Gateways send payers back with either method, and without our cookies.
    Route::match(['get', 'post'], '/payments/{payment}/return', [CheckoutController::class, 'comeBack']);
    Route::get('/academy', [AcademyController::class, 'index']);
    Route::post('/academy/trials', [AcademyController::class, 'trial'])->middleware('throttle:forms');

    Route::get('/consultancy', [ConsultancyController::class, 'categories']);
    Route::get('/consultants', [ConsultancyController::class, 'index']);
    Route::get('/consultants/{slug}', [ConsultancyController::class, 'show']);
    Route::post('/consultants/{slug}/bookings', [ConsultancyController::class, 'book'])->middleware('throttle:forms');

    Route::middleware(['auth:sanctum', EnsureAccountReady::class.':waiting'])->group(function (): void {
        Route::get('/consult-bookings', [ConsultBookingController::class, 'index']);
        Route::prefix('consult-bookings/{booking}')->whereNumber('booking')->group(function (): void {
            Route::get('/', [ConsultBookingController::class, 'show']);
            Route::get('/slots', [ConsultBookingController::class, 'slots']);
            Route::post('/move', [ConsultBookingController::class, 'move']);
            Route::post('/cancel', [ConsultBookingController::class, 'cancel']);
            Route::post('/review', [ConsultBookingController::class, 'rate']);
            Route::post('/dispute', [ConsultBookingController::class, 'complain']);
            Route::post('/enter', [ConsultBookingController::class, 'enter']);
            Route::post('/look', [ConsultBookingController::class, 'look']);
            Route::post('/messages', [ConsultBookingController::class, 'say'])->middleware('throttle:chat');
            Route::post('/end', [ConsultBookingController::class, 'end']);
        });
    });

    Route::prefix('consultant')
        ->middleware(['auth:sanctum', EnsureAccountReady::class, 'role:'.Role::Consultant->value.',web'])
        ->group(function (): void {
            Route::get('/bookings', [ConsultantBookingController::class, 'index']);
            Route::get('/bookings/{booking}', [ConsultantBookingController::class, 'show'])->whereNumber('booking');
            Route::put('/bookings/{booking}/notes', [ConsultantBookingController::class, 'write'])->whereNumber('booking');
            Route::get('/profile', [ConsultantProfileController::class, 'show']);
            Route::put('/profile', [ConsultantProfileController::class, 'update']);
            Route::put('/times', [ConsultantProfileController::class, 'updateTimes']);
            Route::post('/credentials', [ConsultantProfileController::class, 'upload'])->middleware('throttle:uploads');
            Route::delete('/credentials/{credential}', [ConsultantProfileController::class, 'removeCredential'])->whereNumber('credential');
            Route::post('/submit', [ConsultantProfileController::class, 'submit']);
        });

    Route::post('/video/webhook', [LiveRoomController::class, 'webhook']);
    Route::post('/payments/webhooks/sslcommerz', [CheckoutController::class, 'sslCommerz']);

    Route::prefix('applications/{application}')->whereNumber('application')
        ->middleware(['auth:sanctum', EnsureAccountReady::class])
        ->group(function (): void {
            Route::post('/phone', [ApplicationController::class, 'phone'])->middleware('throttle:reveals');
            Route::post('/demo', [ApplicationController::class, 'proposeDemo']);
            Route::post('/demo/answer', [ApplicationController::class, 'answerDemo']);
        });

    Route::prefix('tutor')
        ->middleware(['auth:sanctum', EnsureAccountReady::class, 'role:'.Role::Tutor->value.',web'])
        ->group(function (): void {
            Route::get('/jobs', [JobController::class, 'index']);
            Route::get('/jobs/{job}', [JobController::class, 'show'])->whereNumber('job');
            Route::post('/jobs/{job}/applications', [JobController::class, 'apply'])->whereNumber('job');
            Route::get('/applications', [JobController::class, 'applications']);
            Route::get('/dues', [TutorPlacementController::class, 'dues']);
            Route::get('/placements', [TutorPlacementController::class, 'index']);
            Route::prefix('placements/{placement}')->whereNumber('placement')->group(function (): void {
                Route::post('/answer', [TutorPlacementController::class, 'answer']);
                Route::post('/salary', [TutorPlacementController::class, 'salary']);
                Route::post('/pay', [TutorPlacementController::class, 'pay']);
                Route::post('/fee-review', [TutorPlacementController::class, 'askReview']);
                Route::post('/end', [TutorPlacementController::class, 'end']);
            });
            Route::post('/applications/{application}/withdraw', [JobController::class, 'withdraw'])->whereNumber('application');
        });

    Route::prefix('student')
        ->middleware(['auth:sanctum', EnsureAccountReady::class.':waiting', 'role:'.implode('|', array_column(Role::LEARNERS, 'value')).',web'])
        ->group(function (): void {
            Route::get('/overview', [StudentClassController::class, 'overview']);
            Route::get('/schedule', [StudentClassController::class, 'schedule']);
            Route::get('/profile', [StudentClassController::class, 'profile']);
            Route::put('/profile', [StudentClassController::class, 'updateProfile']);
            Route::get('/classes', [StudentClassController::class, 'index']);
            Route::prefix('classes/{enrolment}')->whereNumber('enrolment')->group(function (): void {
                Route::get('/', [StudentClassController::class, 'show']);
                Route::post('/pay', [StudentClassController::class, 'pay']);
                Route::post('/leave', [StudentClassController::class, 'leave']);
            });
            Route::get('/assignments/{assignment}', [StudentWorkController::class, 'assignment'])->whereNumber('assignment');
            Route::post('/assignments/{assignment}/submission', [StudentWorkController::class, 'handIn'])->whereNumber('assignment')->middleware('throttle:uploads');
            Route::prefix('tests/{test}')->whereNumber('test')->group(function (): void {
                Route::get('/', [StudentWorkController::class, 'test']);
                Route::post('/start', [StudentWorkController::class, 'start']);
                Route::post('/finish', [StudentWorkController::class, 'finish']);
            });
        });

    Route::prefix('family')
        ->middleware(['auth:sanctum', EnsureAccountReady::class.':waiting', 'role:'.Role::Family->value.',web'])
        ->group(function (): void {
            Route::get('/academy', [FamilyAcademyController::class, 'index']);
            Route::post('/students/{subscription}/pay', [FamilyAcademyController::class, 'pay'])->whereNumber('subscription');
            Route::post('/students/{subscription}/stop', [FamilyAcademyController::class, 'stop'])->whereNumber('subscription');
            Route::post('/classes/{session}/cancel', [FamilyAcademyController::class, 'cancel'])->whereNumber('session');
        });

    Route::prefix('teacher')
        ->middleware(['auth:sanctum', EnsureAccountReady::class, 'role:'.Role::Tutor->value.',web'])
        ->group(function (): void {
            Route::get('/overview', [TeacherClassroomController::class, 'overview']);
            Route::get('/students', [TeacherClassroomController::class, 'students']);
            Route::get('/schedule', [TeacherClassroomController::class, 'schedule']);
            Route::get('/classrooms', [TeacherClassroomController::class, 'index']);
            Route::post('/classrooms', [TeacherClassroomController::class, 'store']);
            Route::prefix('classrooms/{classroom}')->whereNumber('classroom')->group(function (): void {
                Route::get('/', [TeacherClassroomController::class, 'show']);
                Route::put('/', [TeacherClassroomController::class, 'update']);
                Route::post('/submit', [TeacherClassroomController::class, 'submit']);
                Route::post('/pause', [TeacherClassroomController::class, 'pause']);
                Route::post('/close', [TeacherClassroomController::class, 'close']);
                Route::post('/copy', [TeacherClassroomController::class, 'copy']);
                Route::post('/lessons', [TeacherClassroomController::class, 'addLesson']);
                Route::post('/posts', [TeacherClassroomController::class, 'post'])->middleware('throttle:forms');
                Route::post('/materials', [TeacherWorkController::class, 'addMaterial'])->middleware('throttle:uploads');
                Route::post('/assignments', [TeacherWorkController::class, 'addAssignment'])->middleware('throttle:uploads');
                Route::post('/tests', [TeacherWorkController::class, 'addTest']);
            });
            Route::prefix('lessons/{session}')->whereNumber('session')->group(function (): void {
                Route::patch('/', [TeacherClassroomController::class, 'updateLesson']);
                Route::post('/cancel', [TeacherClassroomController::class, 'cancelLesson']);
                Route::post('/attendance', [TeacherClassroomController::class, 'attendance']);
            });
            Route::get('/academy', [TeacherAcademyController::class, 'index']);
            Route::post('/academy/classes/{session}/mark', [TeacherAcademyController::class, 'mark'])->whereNumber('session');
            Route::post('/academy/students/{subscription}/report', [TeacherAcademyController::class, 'report'])->whereNumber('subscription');
            Route::delete('/materials/{material}', [TeacherWorkController::class, 'removeMaterial'])->whereNumber('material');
            Route::get('/assignments/{assignment}', [TeacherWorkController::class, 'assignment'])->whereNumber('assignment');
            Route::delete('/assignments/{assignment}', [TeacherWorkController::class, 'removeAssignment'])->whereNumber('assignment');
            Route::post('/submissions/{submission}/check', [TeacherWorkController::class, 'check'])->whereNumber('submission');
            Route::get('/tests/{test}', [TeacherWorkController::class, 'test'])->whereNumber('test');
            Route::delete('/tests/{test}', [TeacherWorkController::class, 'removeTest'])->whereNumber('test');
        });

    Route::middleware(['auth:sanctum', EnsureAccountReady::class.':waiting'])->group(function (): void {
        Route::get('/notes', [NoteController::class, 'index']);
        Route::post('/notes', [NoteController::class, 'store']);
        Route::put('/notes/{note}', [NoteController::class, 'update'])->whereNumber('note');
        Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->whereNumber('note');
        Route::get('/class-files/material/{material}', [ClassFileController::class, 'material'])->whereNumber('material');
        Route::get('/class-files/assignment/{assignment}', [ClassFileController::class, 'assignment'])->whereNumber('assignment');
        Route::get('/class-files/submission/{submission}', [ClassFileController::class, 'submission'])->whereNumber('submission');
    });

    Route::middleware(['auth:sanctum', EnsureAccountReady::class.':waiting'])->group(function (): void {
        Route::prefix('class-sessions/{session}')->whereNumber('session')->group(function (): void {
            Route::get('/', [LiveRoomController::class, 'show']);
            Route::post('/enter', [LiveRoomController::class, 'enter']);
            Route::post('/look', [LiveRoomController::class, 'look']);
            Route::post('/messages', [LiveRoomController::class, 'say'])->middleware('throttle:chat');
            Route::post('/hand', [LiveRoomController::class, 'hand']);
            Route::post('/mute', [LiveRoomController::class, 'mute']);
            Route::post('/record', [LiveRoomController::class, 'record']);
            Route::post('/end', [LiveRoomController::class, 'end']);
        });
        Route::get('/class-recordings/{recording}', [LiveRoomController::class, 'watch'])->whereNumber('recording');
    });

    Route::middleware(['auth:sanctum', EnsureAccountReady::class, 'role:'.Role::Tutor->value.'|'.Role::Consultant->value.',web'])->group(function (): void {
        Route::get('/earnings', [EarningsController::class, 'show']);
        Route::put('/payout-account', [EarningsController::class, 'saveAccount'])->middleware('throttle:reveals');
    });

    Route::middleware(['auth:sanctum', EnsureAccountReady::class.':waiting'])->group(function (): void {
        Route::get('/referrals', [ReferralController::class, 'show']);
        Route::put('/offers', [ReferralController::class, 'offers']);
    });

    // Tutors prepare their profile while they wait for approval.
    Route::prefix('tutor')
        ->middleware(['auth:sanctum', EnsureAccountReady::class.':waiting', 'role:'.Role::Tutor->value.',web'])
        ->group(function (): void {
            Route::get('/profile', [ProfileController::class, 'show']);
            Route::put('/profile', [ProfileController::class, 'updateBasics']);
            Route::put('/subjects', [ProfileController::class, 'updateSubjects']);
            Route::put('/schedule', [ProfileController::class, 'updateSchedule']);
            Route::post('/references', [ProfileController::class, 'storeReference']);
            Route::delete('/references/{reference}', [ProfileController::class, 'destroyReference'])->whereNumber('reference');
            Route::get('/verifications', [VerificationController::class, 'index']);
            Route::post('/verifications/{level}/submit', [VerificationController::class, 'submit']);

            Route::middleware('throttle:uploads')->group(function (): void {
                Route::post('/photo', [ProfileController::class, 'updatePhoto']);
                Route::post('/verifications/{level}/documents', [VerificationController::class, 'upload']);
            });
            Route::delete('/documents/{document}', [VerificationController::class, 'removeDocument'])->whereNumber('document');
        });

    Route::middleware(['auth:sanctum', EnsureAccountReady::class])->group(function (): void {
        Route::get('/documents/{document}', [TutorController::class, 'showDocument'])
            ->whereNumber('document')
            ->middleware(['signed:relative', 'can:'.Permission::VerifyTutors->value])
            ->name('documents.show');

        Route::prefix('admin')->group(function (): void {
            Route::get('/dashboard', DashboardController::class)->middleware('role:'.implode('|', array_column(Role::STAFF, 'value')).',web');

            Route::get('/search', SearchController::class)->middleware(['role:'.implode('|', array_column(Role::STAFF, 'value')).',web', 'throttle:chat']);

            Route::middleware('can:'.Permission::ApprovePayouts->value)->prefix('finance')->group(function (): void {
                Route::get('/', [FinanceController::class, 'index']);
                Route::get('/transactions', [FinanceController::class, 'transactions']);
                Route::get('/export', [FinanceController::class, 'export']);
                Route::get('/expenses', [FinanceController::class, 'expenses']);
                Route::post('/expenses', [FinanceController::class, 'addExpense']);
                Route::post('/expenses/{expense}/void', [FinanceController::class, 'voidExpense'])->whereNumber('expense');
            });

            Route::middleware('can:'.Permission::EditPages->value)->prefix('marketing')->group(function (): void {
                Route::get('/', [MarketingController::class, 'index']);
                Route::post('/audience', [MarketingController::class, 'audience']);
                Route::post('/campaigns', [MarketingController::class, 'save']);
                Route::put('/campaigns/{campaign}', [MarketingController::class, 'save'])->whereNumber('campaign');
                Route::delete('/campaigns/{campaign}', [MarketingController::class, 'destroy'])->whereNumber('campaign');
            });

            Route::middleware('can:'.Permission::HandleReports->value)->group(function (): void {
                Route::get('/messages', [MessageController::class, 'index']);
                Route::post('/messages/{message}/answer', [MessageController::class, 'answer'])->whereNumber('message');
                Route::get('/reports', [SafetyController::class, 'index']);
                Route::get('/reports/files/{file}', [SafetyController::class, 'file'])->whereNumber('file');
                Route::get('/suspensions', [SafetyController::class, 'suspended']);
                Route::delete('/suspensions/{user}', [SafetyController::class, 'reopen'])->whereNumber('user');
                Route::prefix('reports/{report}')->whereNumber('report')->group(function (): void {
                    Route::get('/', [SafetyController::class, 'show']);
                    Route::get('/contacts', [SafetyController::class, 'contacts']);
                    Route::post('/notes', [SafetyController::class, 'note']);
                    Route::post('/severity', [SafetyController::class, 'severity']);
                    Route::post('/pause', [SafetyController::class, 'pause']);
                    Route::post('/suspend', [SafetyController::class, 'suspend']);
                    Route::post('/resolve', [SafetyController::class, 'resolve']);
                });
            });

            Route::middleware('can:'.Permission::EditPages->value)->group(function (): void {
                Route::get('/pages', [PageController::class, 'index']);
                Route::post('/pages', [PageController::class, 'store']);
                Route::prefix('pages/{page}')->whereNumber('page')->group(function (): void {
                    Route::get('/', [PageController::class, 'show']);
                    Route::get('/preview', [PageController::class, 'preview']);
                    Route::put('/', [PageController::class, 'update']);
                    Route::delete('/draft', [PageController::class, 'discard']);
                    Route::delete('/', [PageController::class, 'destroy']);
                });
                Route::post('/images', [PageController::class, 'image'])->middleware('throttle:uploads');
                Route::get('/content/{kind}', [PageController::class, 'items']);
                Route::post('/content/{kind}', [PageController::class, 'storeItem']);
                Route::put('/content/{kind}/order', [PageController::class, 'sortItems']);
                Route::put('/content/items/{item}', [PageController::class, 'updateItem'])->whereNumber('item');
                Route::delete('/content/items/{item}', [PageController::class, 'destroyItem'])->whereNumber('item');
                Route::get('/banners', [BannerController::class, 'index']);
                Route::post('/banners', [BannerController::class, 'store']);
                Route::put('/banners/order', [BannerController::class, 'sort']);
                Route::put('/banners/{banner}', [BannerController::class, 'update'])->whereNumber('banner');
                Route::delete('/banners/{banner}', [BannerController::class, 'destroy'])->whereNumber('banner');
            });

            Route::middleware('can:'.Permission::ApproveUsers->value)->group(function (): void {
                Route::get('/approvals', [ApprovalController::class, 'index']);
                Route::get('/approvals/{user}', [ApprovalController::class, 'show'])->whereNumber('user');
                Route::post('/approvals/{user}/decision', [ApprovalController::class, 'decide'])->whereNumber('user');
            });

            Route::middleware('can:'.Permission::VerifyTutors->value)->group(function (): void {
                Route::get('/tutors', [TutorController::class, 'index']);
                Route::get('/tutors/{user}', [TutorController::class, 'show'])->whereNumber('user');
                Route::post('/tutors/{user}/verifications/{level}/decision', [TutorController::class, 'decide'])->whereNumber('user');
                Route::post('/tutors/{user}/references/{reference}/called', [TutorController::class, 'referenceCalled'])->whereNumber(['user', 'reference']);
                Route::post('/tutors/{user}/suspension', [TutorController::class, 'suspend'])
                    ->whereNumber('user')->middleware('can:'.Permission::HandleReports->value);
                Route::post('/documents/{document}/link', [TutorController::class, 'documentLink'])->whereNumber('document');
            });

            Route::middleware('can:'.Permission::ManagePlacements->value)->prefix('requirements')->group(function (): void {
                Route::get('/', [RequirementController::class, 'index']);
                Route::post('/', [RequirementController::class, 'store']);
                Route::get('/{requirement}', [RequirementController::class, 'show'])->whereNumber('requirement');
                Route::post('/{requirement}/suggestions', [RequirementController::class, 'suggest'])->whereNumber('requirement');
                Route::post('/{requirement}/close', [RequirementController::class, 'close'])->whereNumber('requirement');
            });

            Route::middleware('can:'.Permission::ManagePlacements->value)->prefix('placements')->group(function (): void {
                Route::get('/', [AdminPlacementController::class, 'index']);
                Route::get('/export', [AdminPlacementController::class, 'export']);
                Route::post('/', [AdminPlacementController::class, 'store']);
                Route::prefix('{placement}')->whereNumber('placement')->group(function (): void {
                    Route::get('/contacts', [AdminPlacementController::class, 'contacts']);
                    Route::post('/check-in', [AdminPlacementController::class, 'checkIn']);
                    Route::post('/remind', [AdminPlacementController::class, 'remind']);
                    Route::post('/end', [AdminPlacementController::class, 'end']);
                    Route::post('/fee-decision', [AdminPlacementController::class, 'decideFee']);
                    Route::post('/review', [AdminPlacementController::class, 'hideReview']);
                });
            });

            Route::middleware('can:'.Permission::ApprovePayouts->value)->group(function (): void {
                Route::get('/payments', [PaymentController::class, 'index']);
                Route::get('/payments/export', [PaymentController::class, 'export']);
                Route::get('/payments/checking', [PaymentController::class, 'checking']);
                Route::post('/payments/{payment}/decision', [PaymentController::class, 'decide']);
                Route::get('/payments/{payment}/slip', [PaymentController::class, 'slip']);
                Route::post('/orders/{order}/cash', [PaymentController::class, 'cash']);
                Route::post('/orders/{order}/refund', [PaymentController::class, 'startRefund']);
                Route::get('/refunds', [PaymentController::class, 'refunds']);
                Route::post('/refunds/{refund}/decision', [PaymentController::class, 'decideRefund'])->whereNumber('refund');
                Route::post('/refunds/{refund}/sent', [PaymentController::class, 'refundSent'])->whereNumber('refund');
                Route::get('/gateways', [PaymentController::class, 'gateways']);
                Route::get('/payouts', [PayoutController::class, 'index']);
                Route::post('/payout-batches/{batch}/approve', [PayoutController::class, 'approve'])->whereNumber('batch');
                Route::get('/payout-batches/{batch}/file', [PayoutController::class, 'file'])->whereNumber('batch');
                Route::post('/payout-batches/{batch}/sent', [PayoutController::class, 'allSent'])->whereNumber('batch');
                Route::post('/payouts/{payout}/hold', [PayoutController::class, 'hold'])->whereNumber('payout');
                Route::post('/payouts/{payout}/release', [PayoutController::class, 'release'])->whereNumber('payout');
                Route::post('/payouts/{payout}/sent', [PayoutController::class, 'sent'])->whereNumber('payout');
                Route::get('/coupons', [PaymentController::class, 'coupons']);
                Route::post('/coupons', [PaymentController::class, 'storeCoupon']);
                Route::patch('/coupons/{coupon}', [PaymentController::class, 'updateCoupon'])->whereNumber('coupon');
            });

            Route::middleware('can:'.Permission::ManageClasses->value)->group(function (): void {
                Route::get('/classrooms', [AdminClassController::class, 'index']);
                Route::prefix('classrooms/{classroom}')->whereNumber('classroom')->group(function (): void {
                    Route::get('/', [AdminClassController::class, 'show']);
                    Route::post('/decision', [AdminClassController::class, 'decide']);
                    Route::post('/pause', [AdminClassController::class, 'pause']);
                    Route::post('/close', [AdminClassController::class, 'close']);
                });
                Route::prefix('consultancy')->group(function (): void {
                    Route::get('/', [AdminConsultancyController::class, 'index']);
                    Route::get('/export', [AdminConsultancyController::class, 'export']);
                    Route::get('/consultants', [AdminConsultancyController::class, 'consultants']);
                    Route::post('/consultants', [AdminConsultancyController::class, 'store']);
                    Route::get('/consultants/{consultant}', [AdminConsultancyController::class, 'consultant'])->whereNumber('consultant');
                    Route::post('/consultants/{consultant}/decision', [AdminConsultancyController::class, 'decide'])->whereNumber('consultant');
                    Route::get('/credentials/{credential}', [AdminConsultancyController::class, 'credential'])->whereNumber('credential');
                    Route::get('/disputes', [AdminConsultancyController::class, 'disputes']);
                    Route::post('/disputes/{dispute}/decision', [AdminConsultancyController::class, 'decideDispute'])->whereNumber('dispute');
                });
                Route::prefix('academy')->group(function (): void {
                    Route::get('/', [AdminAcademyController::class, 'index']);
                    Route::get('/students', [AdminAcademyController::class, 'students']);
                    Route::post('/students', [AdminAcademyController::class, 'enrol']);
                    Route::put('/students/{subscription}', [AdminAcademyController::class, 'change'])->whereNumber('subscription');
                    Route::get('/teachers', [AdminAcademyController::class, 'teachers']);
                    Route::post('/trials/{trial}/schedule', [AdminAcademyController::class, 'schedule'])->whereNumber('trial');
                    Route::post('/trials/{trial}/finish', [AdminAcademyController::class, 'finish'])->whereNumber('trial');
                    Route::post('/classes/{session}/mark', [AdminAcademyController::class, 'mark'])->whereNumber('session');
                    Route::post('/classes/{session}/move', [AdminAcademyController::class, 'move'])->whereNumber('session');
                });
                Route::get('/access', [AccessController::class, 'index']);
                Route::get('/access/accounts', [AccessController::class, 'accounts']);
                Route::post('/access/accounts/{user}/login', [AccessController::class, 'send'])->whereNumber('user');
            });

            Route::middleware('can:'.Permission::ApprovePayouts->value)->group(function (): void {
                Route::get('/class-revenue', [AdminClassController::class, 'revenue']);
                Route::get('/class-refunds', [AdminClassController::class, 'refunds']);
            });

            Route::middleware('can:'.Permission::ManageCatalog->value)->group(function (): void {
                Route::get('/areas', [CatalogController::class, 'areas']);
                Route::post('/areas', [CatalogController::class, 'storeArea']);
                Route::patch('/areas/{area}', [CatalogController::class, 'updateArea']);
                Route::get('/categories', [CatalogController::class, 'categories']);
                Route::post('/categories', [CatalogController::class, 'storeCategory']);
                Route::patch('/categories/{category}', [CatalogController::class, 'updateCategory']);
            });

            // Each settings group checks its own permission.
            Route::get('/settings/{group}', [SettingsController::class, 'show']);
            Route::put('/settings/{group}', [SettingsController::class, 'update']);

            Route::get('/academy/plans', [AdminAcademyController::class, 'plans'])
                ->middleware('permission:'.Permission::ManageClasses->value.'|'.Permission::ChangeFees->value.',web');

            Route::middleware('can:'.Permission::ChangeFees->value)->group(function (): void {
                Route::get('/pricing', [SettingsController::class, 'pricing']);
                Route::get('/consultancy/categories', [AdminConsultancyController::class, 'categories']);
                Route::post('/consultancy/categories', [AdminConsultancyController::class, 'saveCategory']);
                Route::put('/consultancy/categories/{category}', [AdminConsultancyController::class, 'saveCategory'])->whereNumber('category');
                Route::put('/academy/plans/{plan}', [AdminAcademyController::class, 'updatePlan'])->whereNumber('plan');
                Route::put('/academy/courses/{course}', [AdminAcademyController::class, 'updateCourse'])->whereNumber('course');
                Route::put('/fee-slabs', [SettingsController::class, 'updateSlabs']);
                Route::put('/packages', [SettingsController::class, 'updatePackages']);
            });

            Route::middleware('can:'.Permission::ManageSettings->value)->group(function (): void {
                Route::get('/team', [TeamController::class, 'index']);
                Route::post('/team', [TeamController::class, 'store']);
                Route::patch('/team/{user}', [TeamController::class, 'update'])->whereNumber('user');
                Route::post('/team/{user}/password', [TeamController::class, 'password'])->whereNumber('user');
            });
        });
    });
});
