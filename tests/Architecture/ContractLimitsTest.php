<?php

declare(strict_types=1);

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryName;
use Symfony\Component\Yaml\Yaml;

/*
 * contracts/openapi.yaml wins over the code (ADR-0005), so a limit that drifts
 * between the two should fail the build, not surprise a client.
 */

it('states the same limits in the contract as in the domain', function () {
    $schemas = Yaml::parseFile(dirname(__DIR__, 2).'/contracts/openapi.yaml')['components']['schemas'];

    expect($schemas['Title']['maxLength'])->toBe(Title::MAX_LENGTH)
        ->and($schemas['Authors']['items']['maxLength'])->toBe(Author::MAX_LENGTH)
        ->and($schemas['CategoryAttributes']['properties']['name']['maxLength'])->toBe(CategoryName::MAX_LENGTH)
        ->and($schemas['CoverUrl']['maxLength'])->toBe(CoverUrl::MAX_LENGTH)
        ->and($schemas['DepthValue']['enum'])->toBe(array_map(fn (Depth $depth): int => $depth->value, Depth::cases()))
        ->and($schemas['BookStatus']['enum'])->toBe(array_map(fn (Status $status): string => $status->value, Status::cases()));
});
