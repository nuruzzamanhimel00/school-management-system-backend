<?php

use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * Meta test (docs/trd.md §5): every /api/v1 route is either on the public whitelist or sits behind
 * auth:sanctum + active, and every admin route additionally has panel:admin and a can: permission.
 */
it('guards every api/v1 route', function () {
    $public = [
        'api.v1.auth.login' => 'throttle:login',
        'api.v1.auth.forgot-password' => 'throttle:password-reset',
        'api.v1.auth.reset-password' => 'throttle:password-reset',
        // The public website (docs/api-spec.md §3F.8): anonymous by design.
        'api.v1.public.site' => 'throttle:public',
        'api.v1.public.cms' => 'throttle:public',
        'api.v1.public.teachers' => 'throttle:public',
        'api.v1.public.classes' => 'throttle:public',
        'api.v1.public.notices.index' => 'throttle:public',
        'api.v1.public.notices.show' => 'throttle:public',
        'api.v1.public.notices.documents.download' => 'throttle:public',
        'api.v1.public.news.index' => 'throttle:public',
        'api.v1.public.news.show' => 'throttle:public',
        'api.v1.public.events.index' => 'throttle:public',
        'api.v1.public.events.show' => 'throttle:public',
        'api.v1.public.gallery.index' => 'throttle:public',
        'api.v1.public.gallery.show' => 'throttle:public',
        'api.v1.public.admission.circulars' => 'throttle:public',
        'api.v1.public.admission.options' => 'throttle:public',
        'api.v1.public.admission.applications.show' => 'throttle:public',
        'api.v1.public.admission.applications.store' => 'throttle:public-write',
        'api.v1.public.contact' => 'throttle:public-write',
    ];

    $problems = [];

    foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1')) {
            continue;
        }

        $name = $route->getName() ?? $route->uri();
        $middleware = $route->gatherMiddleware();

        if (array_key_exists($name, $public)) {
            if (! in_array($public[$name], $middleware, true)) {
                $problems[] = "$name lacks {$public[$name]}";
            }

            continue;
        }

        foreach (['auth:sanctum', 'active'] as $required) {
            if (! in_array($required, $middleware, true)) {
                $problems[] = "$name lacks $required";
            }
        }

        if (str_starts_with($route->uri(), 'api/v1/admin')) {
            $hasPanel = in_array('panel:admin', $middleware, true);
            $hasPermission = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:'));

            if (! $hasPanel || ! $hasPermission) {
                $problems[] = "$name lacks panel:admin or a can: permission";
            }
        }

        // The teacher panel is scoped by panel guard + ownership checks inside the controllers (no admin permissions).
        if (str_starts_with($route->uri(), 'api/v1/teacher') && ! in_array('panel:teacher', $middleware, true)) {
            $problems[] = "$name lacks panel:teacher";
        }

        if (str_starts_with($route->uri(), 'api/v1/parent') && ! in_array('panel:parent', $middleware, true)) {
            $problems[] = "$name lacks panel:parent";
        }
    }

    expect($problems)->toBe([]);
});

it('only references permissions that exist in the catalog', function () {
    $catalog = app(PermissionCatalog::class)->names();
    $unknown = [];

    foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:') && ! in_array(substr($middleware, 4), $catalog, true)) {
                $unknown[] = $middleware;
            }
        }
    }

    expect($unknown)->toBe([]);
});

it('answers 401 to an unauthenticated API call even without an Accept header', function () {
    $this->get('/api/v1/auth/me')->assertUnauthorized();
});
