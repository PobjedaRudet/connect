<?php

namespace App\Http\Middleware;

use App\Services\RiskAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            // Računa se na serveru (App\Services\RiskAccess): isadmin koji ekran dobija preko auth.user nije pouzdan.
            // Treba samo na /rizici stranicama i početnoj (kartica sektora), pa se drugdje ne računa.
            'rizici' => fn () => $this->riziciFlags($request),
            'flash' => [
                'error' => fn () => $request->session()->get('error'),
                'success' => fn () => $request->session()->get('success'),
            ],
        ];
    }

    /**
     * @return array{can_manage: bool, can_settings: bool, has_department_access: bool}
     */
    private function riziciFlags(Request $request): array
    {
        $user = $request->user();

        if (! $user || ! ($request->is('/') || $request->routeIs('rizici.*'))) {
            return ['can_manage' => false, 'can_settings' => false, 'has_department_access' => false];
        }

        $access = app(RiskAccess::class);
        $isManager = $access->isManager($user);

        return [
            'can_manage' => $isManager,
            'can_settings' => $isManager,
            'has_department_access' => $isManager || $access->hasAnyDepartmentAccess($user),
        ];
    }
}
