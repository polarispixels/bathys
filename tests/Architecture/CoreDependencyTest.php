<?php

/*
 * The dependency rule from ADR-0007, made executable.
 *
 * Documentation can be ignored; a failing build cannot. These rules keep the
 * core independent of the framework, which is what makes it testable in
 * milliseconds and readable on its own.
 */

arch('the core never depends on the framework or the app layer')
    ->expect('Bathys')
    ->not->toUse(['Illuminate', 'Laravel', 'Inertia', 'App']);

arch('the domain depends on nothing outside itself')
    ->expect('Bathys\Domain')
    ->not->toUse(['Bathys\Application', 'Bathys\Ports']);

arch('ports depend on nothing in the application layer')
    ->expect('Bathys\Ports')
    ->not->toUse('Bathys\Application');

arch('the core declares strict types')
    ->expect('Bathys')
    ->toUseStrictTypes();

arch('only the persistence adapter, factories, and seeders use the record models')
    ->expect(['App\Models\BookRecord', 'App\Models\CategoryRecord'])
    // BookRecord itself may name CategoryRecord: it owns the categories() relationship.
    ->toOnlyBeUsedIn(['App\Adapters\Persistence', 'App\Models\BookRecord', 'Database\Factories', 'Database\Seeders']);

arch('the HTTP layer (controllers, readers, resources, middleware) calls use cases, never repositories, adapters, or records')
    ->expect('App\Http')
    ->not->toUse(['App\Models\BookRecord', 'App\Models\CategoryRecord', 'Bathys\Ports', 'App\Adapters']);
