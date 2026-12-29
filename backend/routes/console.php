<?php

use App\Domain\Academy\Subscriptions;
use App\Domain\Accounts\FirstLogin;
use App\Domain\Classes\ClassSessions;
use App\Domain\Classes\Enrolments;
use App\Domain\Classes\LiveRoom;
use App\Domain\Consultancy\Bookings;
use App\Domain\Growth\Campaigns;
use App\Domain\Matching\AssistedMatching;
use App\Domain\Payments\Payouts;
use App\Domain\Payments\Refunds;
use App\Domain\Payments\WatchPayments;
use App\Domain\Placements\PlacementFees;
use App\Integrations\Video\VideoFiles;
use App\Models\MessageLog;
use App\Models\OtpCode;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [OtpCode::class, UserNotification::class, MessageLog::class]])->daily();

Schedule::call(fn (WatchPayments $watch) => $watch->finishOpen())->everyFiveMinutes()->name('payments.finish-open')->withoutOverlapping();
Schedule::call(fn (WatchPayments $watch) => $watch->match(CarbonImmutable::yesterday('Asia/Dhaka')))
    ->dailyAt('10:00')->timezone('Asia/Dhaka')->name('payments.match')->withoutOverlapping();
Schedule::call(fn (AssistedMatching $matching) => $matching->refundLate())->everyFifteenMinutes()->name('matching.refund-late')->withoutOverlapping();
Schedule::call(fn (PlacementFees $fees) => $fees->runDay())->dailyAt('09:00')->timezone('Asia/Dhaka')->name('placements.fees')->withoutOverlapping();
Schedule::call(fn (Enrolments $enrolments) => $enrolments->runDay())->dailyAt('08:30')->timezone('Asia/Dhaka')->name('classes.enrolments')->withoutOverlapping();
Schedule::call(fn (ClassSessions $sessions) => $sessions->planAll())->dailyAt('01:00')->timezone('Asia/Dhaka')->name('classes.plan')->withoutOverlapping();
Schedule::call(fn (FirstLogin $logins) => $logins->forgetUnused())->daily()->name('accounts.forget-first-passwords');
Schedule::call(fn (LiveRoom $room) => $room->endForgotten())->everyTenMinutes()->name('classes.end-forgotten')->withoutOverlapping();
Schedule::call(fn (LiveRoom $room, VideoFiles $files) => $room->deleteOld($files))->dailyAt('03:00')->timezone('Asia/Dhaka')->name('classes.delete-recordings')->withoutOverlapping();
Schedule::call(fn (Payouts $payouts) => $payouts->runDay())->dailyAt('06:00')->timezone('Asia/Dhaka')->name('payments.payouts')->withoutOverlapping();
Schedule::call(fn (Bookings $bookings, Refunds $refunds) => $bookings->run($refunds))->everyFiveMinutes()->name('consult.run')->withoutOverlapping();
Schedule::call(fn (Campaigns $campaigns) => $campaigns->sendDue())->everyFiveMinutes()->name('growth.campaigns')->withoutOverlapping();
Schedule::call(fn (Subscriptions $academy) => $academy->runDay())->dailyAt('08:00')->timezone('Asia/Dhaka')->name('academy.subscriptions')->withoutOverlapping();
