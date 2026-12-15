<?php

namespace App\Providers;

use App\Models\Billing\Subscription;
use App\Service\Forms\Analytics\IpLocation\InternetDataProvider;
use App\Service\Forms\Analytics\IpLocation\IpLocationHttpClient;
use App\Service\Forms\Analytics\IpLocation\IpinfoProvider;
use App\Service\Forms\Analytics\IpLocation\IpLocationProvider;
use App\Service\Forms\Analytics\IpLocationService;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;
use RuntimeException;
use Stripe\StripeClient;
use Aws\Sns\MessageValidator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(): void
    {
        $toPublicUrl = static function (string $relativeUrl): string {
            $appUrl = config('app.url');

            if (! is_string($appUrl) || $appUrl === '') {
                return $relativeUrl;
            }

            return rtrim($appUrl, '/') . '/' . ltrim($relativeUrl, '/');
        };

        URL::macro('publicSignedRoute', function ($name, $parameters = [], $expiration = null) use ($toPublicUrl): string {
            return $toPublicUrl(URL::signedRoute($name, $parameters, $expiration, false));
        });

        URL::macro('temporaryPublicSignedRoute', function ($name, $expiration, $parameters = []): string {
            return URL::publicSignedRoute($name, $parameters, $expiration);
        });

        if (config('filesystems.default') === 'local') {
            Storage::disk('local')->buildTemporaryUrlsUsing(function ($path, $expiration, $options): string {
                return URL::temporaryPublicSignedRoute(
                    'local.temp',
                    $expiration,
                    array_merge($options, ['path' => $path])
                );
            });
        }

        JsonResource::withoutWrapping();
        Cashier::calculateTaxes();
        Cashier::useSubscriptionModel(Subscription::class);

        if ($this->app->environment('testing')) {
            $this->ensureSafeTestingDatabase();
            Schema::defaultStringLength(191);
        }

        Validator::includeUnvalidatedArrayKeys();

        Event::listen(function (\SocialiteProviders\Manager\SocialiteWasCalled $event): void {
            $event->extendSocialite('stripe', \SocialiteProviders\Stripe\Provider::class);
        });

        // Route model bindings for performance optimization
        Route::bind('workspace', function ($value): \App\Models\Workspace {
            return \App\Models\Workspace::with([
                'users' => fn (BelongsToMany $q): BelongsToMany => $q->withPivot('role')
            ])->findOrFail((int) $value);
        });

        Route::bind('form', function ($value): \App\Models\Forms\Form {
            // Support both numeric ID and slug resolution (compact, common part outside ternary)
            $query = \App\Models\Forms\Form::query();
            // Signed file downloads only need the form id for storage path — skip eager loads.
            $route = request()->route();
            if (! $route?->named('open.forms.submissions.file')) {
                $query->with(['workspace.users' => fn (BelongsToMany $q): BelongsToMany => $q->withPivot('role')]);
            }
            return is_numeric($value)
                ? $query->findOrFail((int) $value)
                : $query->where('slug', $value)->firstOrFail();
        });

        Route::bind('user', function ($value): \App\Models\User {
            return \App\Models\User::findOrFail((int) $value);
        });

        // OIDC connection binding - load with workspace relationship for policy checks
        Route::bind('connection', function ($value): \App\Enterprise\Oidc\Models\IdentityConnection {
            return \App\Enterprise\Oidc\Models\IdentityConnection::with('workspace')
                ->findOrFail((int) $value);
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register(): void
    {
        if (config('jwt.blacklist_store') !== null) {
            $this->app->when(\Tymon\JWTAuth\Providers\Storage\Illuminate::class)
                ->needs(\Illuminate\Contracts\Cache\Repository::class)
                ->give(fn ($app): \Illuminate\Contracts\Cache\Repository => $app['cache']->store($app['config']->get('jwt.blacklist_store')));
        }

        $this->app->bind(\Aws\Sns\MessageValidator::class, fn (): MessageValidator => new \Aws\Sns\MessageValidator(
            fn ($url): string => \Illuminate\Support\Facades\Cache::remember(
                'sns-signing-cert:'.hash('sha256', $url),
                3600,
                function () use ($url): string {
                    try {
                        return \Illuminate\Support\Facades\Http::timeout(5)->withOptions(['allow_redirects' => false])
                            ->get($url)->throw()->body();
                    } catch (\Illuminate\Http\Client\ConnectionException|\Illuminate\Http\Client\RequestException $e) {
                        abort(503, 'SNS certificate temporarily unavailable.');
                    }
                }
            )
        ));

        $this->app->singleton(StripeClient::class, function (): StripeClient {
            return new StripeClient(config('cashier.secret'));
        });

        // OAuth Services
        $this->app->singleton(\App\Service\OAuth\OAuthContextService::class);
        $this->app->singleton(\App\Service\OAuth\OAuthInviteService::class);
        $this->app->singleton(\App\Service\OAuth\OAuthUserDataService::class);
        $this->app->singleton(\App\Service\OAuth\OAuthFlowOrchestrator::class);

        // Plan Service (singleton for caching efficiency)
        $this->app->singleton(\App\Service\Plan\PlanService::class);

        // Form analytics IP location, with the provider picked from config
        $this->app->singleton(IpLocationHttpClient::class, fn (): IpLocationHttpClient => new IpLocationHttpClient());
        $this->app->bind(IpLocationService::class, fn (): IpLocationService => new IpLocationService($this->ipLocationProvider()));
    }

    /**
     * IP_LOCATION_PROVIDER picks ipinfo, internetdata or none. Unset, Cloud keeps ipinfo, and a self-hosted
     * instance uses ipinfo when IPINFO_TOKEN is set and InternetData otherwise. Null turns lookups off.
     */
    private function ipLocationProvider(): ?IpLocationProvider
    {
        $token = config('services.ipinfo.token');
        $timeout = (int) config('services.ip_location.request_timeout', 5);
        $provider = config('services.ip_location.provider')
            ?: ($token || !config('app.self_hosted') ? 'ipinfo' : 'internetdata');

        return match (strtolower($provider)) {
            'ipinfo' => $token ? new IpinfoProvider($this->app->make(IpLocationHttpClient::class), $token, $timeout) : null,
            'internetdata' => new InternetDataProvider($this->app->make(IpLocationHttpClient::class), $timeout),
            default => null,
        };
    }

    private function ensureSafeTestingDatabase(): void
    {
        $connectionName = config('database.default');
        $connections = config('database.connections', []);
        $connection = $connections[$connectionName] ?? null;

        if (!is_array($connection)) {
            throw new RuntimeException('Missing database configuration for the active test connection.');
        }

        $driver = strtolower((string) ($connection['driver'] ?? ''));
        $url = strtolower((string) ($connection['url'] ?? ''));
        $database = strtolower((string) ($connection['database'] ?? ''));

        if ($driver !== 'sqlite') {
            throw new RuntimeException('Only sqlite is allowed while testing.');
        }

        $isInMemoryDatabase = $database === ':memory:';
        $isTestingDatabase = str_contains($database, 'test');
        $isSafeUrl = $url === '';

        if ($isSafeUrl && ($isInMemoryDatabase || $isTestingDatabase)) {
            return;
        }

        throw new RuntimeException('Unsafe testing sqlite configuration detected.');
    }

}
