<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\Permission;
use App\Domain\Accounts\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Consultant;
use App\Models\Order;
use App\Models\Placement;
use App\Models\Report;
use App\Models\Requirement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The search box above every admin page. Staff find only what they may open. */
class SearchController extends Controller
{
    private const int MOST = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $text = trim($request->validate(['q' => ['required', 'string', 'min:2', 'max:60']])['q']);
        $staff = $request->user();
        $can = fn (Permission $permission): bool => $staff->can($permission->value);
        $found = [];

        if ($can(Permission::VerifyTutors)) {
            $found['tutors'] = $this->people(User::query()->verifiableBy($staff), $text)
                ->map(fn (User $user): array => $this->hit($user->name, $user->phone, "/admin/tutors?user={$user->id}"));
        }

        if ($can(Permission::ManagePlacements)) {
            $guardians = Requirement::query()->manageableBy($staff)->whereHas('guardian', fn (Builder $user) => $this->named($user, $text));
            $found['requirements'] = Requirement::with('guardian')->whereKey($this->number($text, 'REQ', 1000))->manageableBy($staff)->get()
                ->concat($guardians->with('guardian')->latest('id')->limit(self::MOST)->get())->unique('id')->take(self::MOST)
                ->map(fn (Requirement $item): array => $this->hit($item->reference(), $item->guardian->name, "/admin/requirements?job={$item->id}"));
            $found['placements'] = Placement::with(['guardian', 'tutorProfile.user'])->manageableBy($staff)
                ->where(fn (Builder $any) => $any->whereKey($this->number($text, 'PL', 1000))
                    ->orWhereHas('guardian', fn (Builder $user) => $this->named($user, $text))->orWhereHas('tutorProfile.user', fn (Builder $user) => $this->named($user, $text)))
                ->latest('id')->limit(self::MOST)->get()
                ->map(fn (Placement $item): array => $this->hit($item->reference(), "{$item->tutorProfile->user->name} · {$item->guardian->name}", '/admin/placements?search='.$item->reference()));
        }

        if ($can(Permission::ApprovePayouts)) {
            $found['orders'] = Order::with('user')->where(fn (Builder $any) => $any->where('reference', $text)->orWhereHas('user', fn (Builder $user) => $this->named($user, $text)))
                ->latest('id')->limit(self::MOST)->get()
                ->map(fn (Order $item): array => $this->hit($item->reference, "{$item->user->name} · {$item->title()}", '/admin/payments?search='.$item->reference));
        }

        if ($can(Permission::ManageClasses)) {
            $found['students'] = $this->people(User::query()->role(Role::Student->value), $text)
                ->map(fn (User $user): array => $this->hit($user->name, $user->phone, '/admin/access?tab=accounts&search='.urlencode($user->phone)));
            $found['classrooms'] = Classroom::where(fn (Builder $any) => $any->whereKey($this->number($text, 'CL', 1000))->orWhereLike('title', $this->like($text)))
                ->latest('id')->limit(self::MOST)->get()->map(fn (Classroom $item): array => $this->hit($item->title, $item->reference(), "/admin/classes/{$item->id}"));
            // Bookings are left out: who sees an expert is private.
            $found['consultants'] = Consultant::with('user')->whereHas('user', fn (Builder $user) => $this->named($user, $text))->limit(self::MOST)->get()
                ->map(fn (Consultant $item): array => $this->hit($item->user->name, $item->title ?? $item->user->phone, "/admin/consultancy?tab=consultants&id={$item->id}"));
        }

        if ($can(Permission::HandleReports)) {
            $found['reports'] = Report::whereKey($this->number($text, 'RP', 1000))->get()
                ->map(fn (Report $item): array => $this->hit($item->reference(), null, "/admin/reports/{$item->id}"));
        }

        return response()->json(['data' => collect($found)->map->values()->filter->isNotEmpty()]);
    }

    /**
     * @param  Builder<User>  $query
     * @return Collection<int, User>
     */
    private function people(Builder $query, string $text): Collection
    {
        return $query->where(fn (Builder $user) => $this->named($user, $text))->orderBy('name')->limit(self::MOST)->get()->toBase();
    }

    /** By name, email or a part of the phone number. */
    private function named(Builder $user, string $text): void
    {
        $digits = ltrim((string) preg_replace('/\D/', '', $text), '0');
        $isPhone = strlen($digits) >= 4 && preg_match('/^[+\d\s()-]+$/', $text) === 1;
        $user->where(fn (Builder $any) => $isPhone
            ? $any->whereLike('users.phone', "%{$digits}%")
            : $any->whereLike('users.name', $this->like($text))->orWhereLike('users.email', $this->like($text)));
    }

    /** The database number of "PL-1042", or 0 when the text is something else. */
    private function number(string $text, string $prefix, int $added): int
    {
        return preg_match("/^{$prefix}[- ]?(\d{1,9})$/i", $text, $match) === 1 ? max(0, (int) $match[1] - $added) : 0;
    }

    private function like(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }

    /** @return array{title: string, text: string|null, path: string} */
    private function hit(string $title, ?string $text, string $path): array
    {
        return ['title' => $title, 'text' => $text, 'path' => $path];
    }
}
