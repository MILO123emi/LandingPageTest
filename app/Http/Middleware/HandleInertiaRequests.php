<?php

namespace App\Http\Middleware;

use App\Data\AdminSiteData;
use App\Support\AuthArt;
use App\Support\Brand;
use App\Support\CurrentSite;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'brand' => ['logo' => Brand::logo()],
            'authArt' => fn (): array => $request->routeIs('login', 'password.confirm', 'password.recovery.*', 'password.change')
                ? AuthArt::photos()
                : [],
            'auth' => [
                'user' => $request->user(),
            ],
            'adminSites' => fn () => $request->user()
                ? $request->user()->sites()->orderBy('name')->get()->map(AdminSiteData::fromSite(...))->values()->all()
                : [],
            'currentSite' => fn () => ($site = app(CurrentSite::class)->get()) ? AdminSiteData::fromSite($site) : null,
            // Built here, not compiled into the JS: the hidden path differs per server.
            'authRoutes' => fn (): array => [
                'login' => route('login', absolute: false),
                'loginStore' => route('login.store', absolute: false),
                'logout' => route('logout', absolute: false),
                'recoveryCreate' => route('password.recovery.create', absolute: false),
                'recoveryStore' => route('password.recovery.store', absolute: false),
                'recoveryEdit' => route('password.recovery.edit', absolute: false),
                'recoveryUpdate' => route('password.recovery.update', absolute: false),
                'confirmStore' => route('password.confirm.store', absolute: false),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
