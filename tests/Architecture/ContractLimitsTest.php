<?php

declare(strict_types=1);

use App\Http\Api\ReadsBookChange;
use App\Http\Api\ReadsBookFilter;
use App\Http\Api\ReadsNewBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\ReadingNotes;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Summary;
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
        ->and($schemas['Summary']['maxLength'])->toBe(Summary::MAX_LENGTH)
        ->and($schemas['ReadingNotes']['maxLength'])->toBe(ReadingNotes::MAX_LENGTH)
        ->and($schemas['InspectionalNotes']['maxLength'])->toBe(InspectionalNotes::MAX_LENGTH)
        ->and($schemas['DepthValue']['enum'])->toBe(array_map(fn (Depth $depth): int => $depth->value, Depth::cases()))
        ->and($schemas['BookStatus']['enum'])->toBe(array_map(fn (Status $status): string => $status->value, Status::cases()));
});

it('states the same limits in the contract as in the readers', function () {
    $contract = Yaml::parseFile(dirname(__DIR__, 2).'/contracts/openapi.yaml');
    $schemas = $contract['components']['schemas'];

    $filters = [];
    foreach ($contract['paths']['/books']['get']['parameters'] as $parameter) {
        $filters[$parameter['name']] = $parameter['schema'];
    }

    expect($schemas['Authors']['maxItems'])->toBe(ReadsNewBook::MAX_AUTHORS)
        ->and($schemas['CategoryLinkage']['properties']['data']['maxItems'])->toBe(ReadsBookChange::MAX_CATEGORIES)
        ->and($schemas['IsbnInput']['maxLength'])->toBe(ReadsNewBook::MAX_ISBN_LENGTH)
        ->and($filters['filter[author]']['maxLength'])->toBe(Author::MAX_LENGTH)
        ->and($filters['filter[text]']['maxLength'])->toBe(ReadsBookFilter::TEXT_MAX_LENGTH);
});
