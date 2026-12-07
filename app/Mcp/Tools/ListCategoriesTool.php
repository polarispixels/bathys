<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Catalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List every category with the number of books in it (shelf and wanted). Use these exact names in other tools; categories cannot be created here.')]
#[IsReadOnly]
class ListCategoriesTool extends Tool
{
    protected string $name = 'list-categories';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Catalog $catalog): Response|ResponseFactory
    {
        return Response::structured($catalog->categoryDocument());
    }
}
