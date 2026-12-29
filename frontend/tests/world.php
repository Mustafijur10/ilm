<?php

// Sample data for the test that opens every page. Prints addresses and phones as JSON.
// Runs only through "artisan" in helpers.ts, which uses the test database.
// All workers share it: the first one makes it, the others wait and get the same.

use App\Domain\Academy\Subscriptions;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Classes\Coursework;
use App\Domain\Classes\Enrolments;
use App\Domain\Consultancy\Bookings;
use App\Domain\Consultancy\Slots;
use App\Domain\Payments\Checkout;
use App\Domain\Payments\Expenses;
use App\Domain\Payments\Payouts;
use App\Domain\Payments\Refunds;
use App\Domain\Placements\PlacementFees;
use App\Domain\Safety\Enums\ReportType;
use App\Domain\Safety\Reports;
use App\Models\AcademyCourse;
use App\Models\AcademyPlan;
use App\Models\Area;
use App\Models\Campaign;
use App\Models\Classroom;
use App\Models\ConsultBooking;
use App\Models\Consultant;
use App\Models\ContactMessage;
use App\Models\Note;
use App\Models\Order;
use App\Models\Placement;
use App\Models\Requirement;
use App\Models\TutorProfile;
use App\Models\User;

if (DB::connection()->getDatabaseName() === 'ilm') {
    exit('Only for the test database.');
}

$lock = Cache::lock('world', 120);
$lock->block(120);

if (Cache::has('world')) {
    $lock->release();
    echo Cache::get('world');

    return;
}

$person = fn (Role $role, string $name, array $more = []): User => User::factory()->withRole($role)->create(['name' => $name, ...$more]);
$pay = fn (Order $order) => app(Checkout::class)->takeCash($order);
Area::where('slug', 'mirpur')->update(['is_live' => true]);

$guardian = $person(Role::Guardian, 'Farhana Akter', ['area_id' => Area::where('slug', 'mirpur-10')->value('id')]);
$tutorUser = $person(Role::Tutor, 'Nusrat Jahan', ['gender' => 'female', 'channel' => 'facebook']);
$tutor = TutorProfile::factory()->for($tutorUser)->teaching('Physics', 6000, ['Class 9', 'Class 10'])->teaching('Mathematics', 5000, ['Class 8'])
    ->in('mirpur-10', 'kazipara')->free([6, 1, 3])->create(['level' => 4, 'teach_mode' => 'both']);
$tutor->verifications()->createMany(array_map(fn (int $level): array => ['level' => $level, 'status' => 'approved', 'submitted_at' => now(), 'reviewed_at' => now()], [2, 3, 4]));
$waiting = TutorProfile::factory()->for($person(Role::Tutor, 'Sumaiya Islam', ['gender' => 'female']))->teaching('Chemistry', 5500)->in('mirpur-10')->create(['level' => 1]);
$waiting->verifications()->create(['level' => 2, 'status' => 'submitted', 'submitted_at' => now()->subHours(5)]);
User::factory()->withRole(Role::Guardian)->pending()->create(['name' => 'Rafiqul Islam', 'area_id' => Area::where('slug', 'mirpur-10')->value('id')]);

// Home tuition: an open request with applications, and three tuitions.
$open = Requirement::factory()->forSubjects('Physics', 'Mathematics')->create(['guardian_id' => $guardian->id]);
$open->applications()->create(['tutor_profile_id' => $tutor->id, 'status' => 'applied', 'source' => 'tutor', 'match_percent' => 92, 'message' => 'I teach physics near you and can start this week.']);
$job = Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $guardian->id]);

foreach ([5, 40, 60] as $days) {
    $placement = Placement::factory()->startedDaysAgo($days)->create([
        'requirement_id' => Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $guardian->id, 'status' => 'started'])->id, 'tutor_profile_id' => $tutor->id,
    ]);
}

app(PlacementFees::class)->runDay();
$pay(app(PlacementFees::class)->pay($placement));
app(Refunds::class)->request(Order::latest('id')->first(), 'by_mistake', 'Paid twice by mistake.');

// Live classes.
$classroom = Classroom::factory()->create(['tutor_profile_id' => $tutor->id, 'chapters' => 10, 'chapters_done' => 3]);
Classroom::factory()->create(['tutor_profile_id' => $tutor->id, 'title' => 'SSC Chemistry batch', 'status' => 'review', 'submitted_at' => now()]);
$student = $person(Role::Student, 'Rafi Hasan');
[$seat, $order] = app(Enrolments::class)->join($student, $classroom, ['student_name' => 'Rafi Hasan'], false);
$pay($order);
$work = app(Coursework::class);
$assignment = $work->assign($classroom, ['title' => 'Newton: ten questions', 'instructions' => "Solve questions 1 to 10.\nShow your steps.", 'marks' => 20, 'due_at' => now()->addDays(3)]);
$work->handIn($assignment, $seat, ['text' => 'F = ma, so a = 2 m/s².']);
$question = ['text' => 'What is the unit of force?', 'options' => ['Joule', 'Newton', 'Watt'], 'answer' => 1];
$test = $work->addTest($classroom, ['title' => 'Chapter 3', 'opens_at' => now()->subHour(), 'closes_at' => now()->addDays(2), 'minutes' => 20, 'questions' => [$question, $question]]);
$work->post($classroom, null, 'Bring your lab book tomorrow.');
$classroom->materials()->create(['title' => 'Formula sheet', 'kind' => 'link', 'link' => 'https://example.com/formulas']);
Note::create(['user_id' => $tutorUser->id, 'classroom_id' => $classroom->id, 'title' => 'Lesson plan', 'body' => 'Forces first, then friction.']);
$lesson = $classroom->sessions()->create(['starts_at' => now()->subMinutes(5), 'minutes' => 60, 'topic' => 'Friction', 'is_planned' => false]);
$classroom->sessions()->create(['starts_at' => now()->subDays(2), 'minutes' => 60, 'topic' => 'Vectors', 'is_planned' => false, 'started_at' => now()->subDays(2), 'ended_at' => now()->subDays(2)->addHour()]);

// Online academy.
$plan = AcademyPlan::where('classes', 8)->firstOrFail();
$subscription = app(Subscriptions::class)->enrol([
    'name' => 'Nazmul Huda', 'phone' => '+9715'.random_int(10000000, 99999999), 'locale' => 'en', 'student_name' => 'Zayan', 'student_age' => 8, 'country' => 'AE', 'timezone' => 'Asia/Dubai',
    'academy_course_id' => AcademyCourse::value('id'), 'meeting_link' => 'https://meet.google.com/abc-defg-hij',
    'times' => [['weekday' => 1, 'starts_at' => '18:00'], ['weekday' => 4, 'starts_at' => '18:00']],
], $plan, $tutor, null);
$pay(app(Subscriptions::class)->openOrder($subscription));
// The payment sent a temporary password, which nobody here can read.
$family = $subscription->user()->firstOrFail();
$family->forceFill(['password' => 'password1', 'must_change_password' => false, 'temporary_password_expires_at' => null])->save();
$subscription->reports()->create(['tutor_profile_id' => $tutor->id, 'month' => now()->format('Y-m'), 'rating' => 4, 'progress' => 'Zayan reads fluently now.', 'next_goals' => 'Longer texts.']);

// Consultancy: one session now, one finished.
$expertUser = $person(Role::Consultant, 'Farzana Ahmed', ['gender' => 'female']);
$expert = Consultant::factory()->for($expertUser)->create();
Consultant::factory()->for($person(Role::Consultant, 'Imran Kabir', ['gender' => 'male']))->create(['status' => 'review', 'verified_at' => null]);

foreach (['confirmed', 'completed'] as $index => $state) {
    $slot = app(Slots::class)->free($expert, 45, 1)[0]->toIso8601String();
    $pay(app(Bookings::class)->book($student, $expert, ['kind' => 'full', 'mode' => 'video', 'starts_at' => $slot, 'topic' => 'Which group after SSC?']));
    $booking = ConsultBooking::latest('id')->first();
    $booking->update($state === 'confirmed' ? ['starts_at' => now()->subMinutes(2)->startOfMinute()]
        : ['starts_at' => now()->subDays(2)->startOfHour(), 'status' => 'completed', 'finished_at' => now()->subDay(), 'plan' => 'Read the science book first.', 'note' => 'Likes physics.']);
    $now ??= $booking->id;
}

app(Bookings::class)->complain($booking, false, 'technical', 'The sound did not work.');

// Work for staff, and an order nobody paid yet.
$report = app(Reports::class)->open(ReportType::FeeDispute, ['reporter_id' => $guardian->id, 'reporter_name' => $guardian->name, 'reporter_phone' => $guardian->phone, 'about_user_id' => $tutorUser->id, 'details' => 'We agreed on another fee.'], true, []);
ContactMessage::create(['name' => 'Rahim Uddin', 'phone' => '+8801700000001', 'role' => 'school', 'topic' => 'partnership', 'message' => 'Can we work together?', 'locale' => 'en']);
Campaign::create(['kind' => 'link', 'name' => 'Leaflets in Mirpur', 'channel' => 'partner', 'code' => 'leaflets', 'is_draft' => false, 'starts_on' => now()->toDateString()]);
app(Expenses::class)->add(['day' => now('Asia/Dhaka')->toDateString(), 'category' => 'marketing', 'channel' => 'partner', 'note' => 'Leaflets', 'amount_minor' => 350000, 'method' => 'cash']);
app(Payouts::class)->prepare(now('Asia/Dhaka')->startOfDay()->toImmutable());
$unpaid = app(PlacementFees::class)->pay(Placement::where('fee_status', 'due')->firstOrFail());
$phone = fn (User $user): string => $user->phone;

$world = json_encode([
    'phones' => array_map($phone, ['guardian' => $guardian, 'tutor' => $tutorUser, 'student' => $student, 'family' => $family, 'consultant' => $expertUser]),
    'open' => $open->id, 'job' => $job->id, 'tutor' => $tutor->slug, 'classroom' => $classroom->id, 'classSlug' => $classroom->slug, 'assignment' => $assignment->id,
    'test' => $test->id, 'lesson' => $lesson->id, 'seat' => $seat->id, 'booking' => $now, 'expert' => $expert->slug, 'report' => $report->id,
    'unpaid' => $unpaid->reference, 'paid' => Order::where('status', 'paid')->where('user_id', $tutorUser->id)->value('reference'),
]);
Cache::forever('world', $world);
$lock->release();
echo $world;
