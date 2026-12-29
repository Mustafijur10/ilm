<?php

namespace App\Providers;

use App\Domain\Tutors\Enums\VerificationLevel;
use App\Integrations\Sms\LogSmsSender;
use App\Integrations\Sms\SmsSender;
use App\Integrations\Video\LiveKitRooms;
use App\Integrations\Video\TestRooms;
use App\Integrations\Video\VideoRooms;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerVideo();
        $this->app->bind(SmsSender::class, function (): SmsSender {
            $driver = config('ilm.sms.driver');

            if ($driver === 'log' && ! $this->app->isProduction()) {
                return new LogSmsSender(storage_path('logs/'.config('ilm.sms.log_file')));
            }

            throw new RuntimeException("SMS driver [{$driver}] cannot be used here.");
        });
    }

    /** Opened by the rooms of lessons and consultations. */
    private function registerVideo(): void
    {
        $this->app->bind(VideoRooms::class, config('ilm.video.driver') === 'livekit' ? LiveKitRooms::class : TestRooms::class);
    }

    public function boot(): void
    {
        // Laravel binds only text-backed enums to routes by itself.
        Route::bind('level', fn (string $value): VerificationLevel => VerificationLevel::tryFrom((int) $value) ?? abort(404));

        // Reject misspelled fields and hidden extra queries while developing.
        Model::shouldBeStrict(! $this->app->isProduction());

        TrustProxies::at(explode(',', config('ilm.trusted_proxies')));

        Password::defaults(fn () => Password::min(8)->max(72)->numbers());

        // Many homes in Bangladesh share one address, so these stay generous.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('reveals', fn (Request $request) => Limit::perHour(30)->by($request->user()->id));
        RateLimiter::for('forms', fn (Request $request) => Limit::perHour(30)->by($request->ip()));
        RateLimiter::for('payments', fn (Request $request) => Limit::perHour(40)->by($request->user()->id));
        RateLimiter::for('chat', fn (Request $request) => Limit::perMinute(30)->by($request->user()->id));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perHour(60)->by($request->user()->id));
    }
}
