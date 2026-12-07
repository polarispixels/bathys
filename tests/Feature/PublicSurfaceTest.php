<?php

declare(strict_types=1);

use App\Models\BookRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Bathys is public to read and private to change. This walk is the guard: a
 * new route is private until someone adds it, by name, to the list below.
 */

/** The only routes a signed-out visitor may reach. */
function publicRouteNames(): array
{
    return [
        'home',
        'books.show',
        'login',
        'login.store',
        'passkey.login-options',
        'passkey.login',
        'sign-in-link.show',
        'sign-in-link.store',
        'docs.index',
        'docs.raw.index',
        'docs.raw',
        'docs.show',
        'docs.llms',
        'well-known.passkeys',
        // OAuth for AI clients: discovery documents, a client registering itself, and the token exchange.
        'mcp.oauth.protected-resource',
        'mcp.oauth.protected-resource.nested',
        'mcp.oauth.authorization-server',
        'mcp.oauth.authorization-server.nested',
        'mcp.oauth.register',
        'passport.token',
    ];
}

/** Routes the framework registers without a name. */
function publicRouteUris(): array
{
    return ['up'];
}

/** The MCP package answers GET and DELETE on its endpoint with a bare 405. Only POST does the work, and POST is behind auth. */
function isConstantRefusal(RoutingRoute $route): bool
{
    return $route->uri() === 'mcp' && ! in_array('POST', $route->methods(), true);
}

/**
 * Routes whose controller does the sign-in check itself. Passport's authorize
 * screen sends a guest to sign in (see OAuthAccessTest). Middleware added to it
 * from outside would not survive `artisan optimize` caching the routes.
 */
function signInCheckedInController(): array
{
    return ['passport.authorizations.authorize'];
}

function isPublicRoute(RoutingRoute $route): bool
{
    return in_array($route->getName(), publicRouteNames(), true)
        || in_array($route->uri(), publicRouteUris(), true)
        || in_array($route->getName(), signInCheckedInController(), true)
        || isConstantRefusal($route);
}

function requiresSignIn(RoutingRoute $route): bool
{
    foreach ($route->gatherMiddleware() as $middleware) {
        if (is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:'))) {
            return true;
        }
    }

    return false;
}

it('puts every route that is not on the public list behind auth', function () {
    $open = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! isPublicRoute($route) && ! requiresSignIn($route)) {
            $open[] = implode('|', $route->methods()).' /'.ltrim($route->uri(), '/');
        }
    }

    expect($open)->toBe([], 'These routes are reachable without signing in: '.implode(', ', $open));
});

it('keeps every name on the public list pointing at a real route', function () {
    $registered = collect(Route::getRoutes()->getRoutes())->map(fn (RoutingRoute $route) => $route->getName())->filter()->all();

    foreach (publicRouteNames() as $name) {
        expect($registered)->toContain($name);
    }
});

it('lets a guest change nothing: every public route that writes is a sign-in route', function () {
    // The last two are the OAuth handshake: a client registers, then trades a code the signed-in owner approved for a token.
    $signIn = ['login.store', 'passkey.login', 'sign-in-link.store', 'mcp.oauth.register', 'passport.token'];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! isPublicRoute($route)) {
            continue;
        }

        $writes = array_diff($route->methods(), ['GET', 'HEAD']);
        if ($writes === []) {
            continue;
        }

        $allowed = in_array($route->getName(), $signIn, true) || isConstantRefusal($route);
        expect($allowed)->toBeTrue('Public route '.implode('|', $writes).' /'.$route->uri().' changes things.');
    }
});

it('shows a guest the shelf and a book, but not the settings or the API', function () {
    $book = BookRecord::query()->firstOrFail();

    $this->get('/')->assertOk();
    $this->get("/books/{$book->id}")->assertOk();
    $this->get('/settings/profile')->assertRedirect('/login');
    $this->getJson('/api/books')->assertUnauthorized();
});

it('shares no user with a guest on the shelf and a book page', function () {
    $book = BookRecord::query()->firstOrFail();

    foreach (['/', "/books/{$book->id}"] as $path) {
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
    }
});

it('shares only the id, name, and email of the signed-in user', function () {
    $user = User::factory()->create();
    $book = BookRecord::query()->firstOrFail();

    foreach (['/', "/books/{$book->id}"] as $path) {
        $this->actingAs($user)->get($path)->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', ['id' => $user->id, 'name' => $user->name, 'email' => $user->email]));
    }
});
