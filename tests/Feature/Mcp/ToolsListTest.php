<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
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

it('lists the six tools over HTTP for a signed-in token holder', function () {
    Passport::actingAs(User::factory()->create(), ['mcp:use']);

    $names = collect($this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertOk()
        ->json('result.tools'))->pluck('name')->sort()->values()->all();

    expect($names)->toBe(['add-book', 'get-book', 'list-categories', 'search-books', 'set-edition', 'update-book']);
});
