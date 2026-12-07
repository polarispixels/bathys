<?php

declare(strict_types=1);

use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// Passport needs signing keys to answer even a refusal. CI has none, so each test makes a throwaway pair outside the repository.
beforeEach(function () {
    $this->keyDirectory = sys_get_temp_dir().'/bathys-oauth-keys-'.uniqid();
    File::ensureDirectoryExists($this->keyDirectory);
    Passport::loadKeysFrom($this->keyDirectory);
    Artisan::call('passport:keys', ['--length' => 1024, '--silent' => true]);
});

afterEach(function () {
    Passport::loadKeysFrom(storage_path());
    File::deleteDirectory($this->keyDirectory);
});

function initializeRequest(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => new stdClass,
            'clientInfo' => ['name' => 'test', 'version' => '1.0.0'],
        ],
    ];
}

it('refuses the MCP endpoint without a token and points to the resource metadata', function () {
    $response = $this->postJson('/mcp', initializeRequest());

    $response->assertUnauthorized();
    expect($response->headers->get('WWW-Authenticate'))->toContain('oauth-protected-resource');
});

it('answers initialize for a signed-in token holder', function () {
    Passport::actingAs(User::factory()->create(), ['mcp:use']);

    $this->postJson('/mcp', initializeRequest())
        ->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'Bathys')
        ->assertJsonPath('result.instructions', fn (string $text) => str_contains($text, 'Adler'));
});

it('publishes the OAuth discovery documents to anyone', function () {
    $this->getJson('/.well-known/oauth-protected-resource')->assertOk()->assertJsonStructure(['resource', 'authorization_servers']);
    $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonStructure(['issuer', 'authorization_endpoint', 'token_endpoint']);
});

it('sends a signed-out visitor to sign in before the approve screen', function () {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Test client', ['https://client.example/callback'], false);
    // Passport checks the sign-in itself, after the request is valid (so with PKCE, as every MCP client sends).
    $query = http_build_query(['client_id' => $client->getKey(), 'response_type' => 'code', 'redirect_uri' => 'https://client.example/callback', 'scope' => 'mcp:use', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256']);

    $this->get('/oauth/authorize?'.$query)->assertRedirect(route('login'));
});

it('shows a signed-in owner the approve screen', function () {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Test client', ['https://client.example/callback'], false);
    $query = http_build_query(['client_id' => $client->getKey(), 'response_type' => 'code', 'redirect_uri' => 'https://client.example/callback', 'scope' => 'mcp:use', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256']);

    $this->actingAs(User::factory()->create())->get('/oauth/authorize?'.$query)->assertOk()->assertSee('Test client');
});

it('has no device-code, token-management, or personal-token routes', function () {
    $paths = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->uri())->all();

    expect($paths)->not->toContain('oauth/device')
        ->and($paths)->not->toContain('oauth/device/code')
        ->and($paths)->not->toContain('oauth/clients')
        ->and($paths)->not->toContain('oauth/personal-access-tokens');
});

it('sets the security headers on the MCP refusal and keeps it JSON', function () {
    $response = $this->postJson('/mcp', initializeRequest());

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Type'))->toContain('application/json');
});

/** @param  list<string>  $redirects */
function registerClient(array $redirects): TestResponse
{
    return test()->postJson('/oauth/register', ['client_name' => 'Some client', 'redirect_uris' => $redirects]);
}

it('lets a client register only with a callback of a known client', function (string $redirect, bool $allowed) {
    $response = registerClient([$redirect]);

    $allowed ? $response->assertSuccessful() : $response->assertStatus(400);
})->with([
    'the Claude app' => ['https://claude.ai/api/mcp/auth_callback', true],
    'the Claude app on claude.com' => ['https://claude.com/api/mcp/auth_callback', true],
    'a local client (Claude Code, OpenClaw)' => ['http://localhost:33418/callback', true],
    'a loopback address' => ['http://127.0.0.1:8976/oauth/callback', true],
    'any other site' => ['https://evil.example/cb', false],
    'a look-alike host' => ['https://claude.ai.evil.example/cb', false],
]);

it('refuses a token that lacks the MCP scope', function () {
    Passport::actingAs(User::factory()->create(), ['other']);

    $this->postJson('/mcp', initializeRequest())->assertForbidden();
});

it('issues access tokens for an hour and refresh tokens for 30 days', function () {
    expect(CarbonInterval::instance(Passport::tokensExpireIn())->totalHours)->toEqual(1)
        ->and(CarbonInterval::instance(Passport::refreshTokensExpireIn())->totalDays)->toEqual(30);
});

it('limits client registration to five an hour from one address', function () {
    foreach (range(1, 5) as $attempt) {
        registerClient(['http://localhost:1/callback'])->assertSuccessful();
    }

    registerClient(['http://localhost:1/callback'])->assertTooManyRequests();
    $this->getJson('/.well-known/oauth-authorization-server')->assertOk();
});
