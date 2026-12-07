<?php

use App\Mcp\Servers\BathysServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// Discovery, dynamic client registration, and the token routes. Registration is
// open to any client by design (RFC 7591), so it is throttled.
Route::middleware('throttle:10,1')->group(function () {
    Mcp::oauthRoutes();
});

Mcp::web('/mcp', BathysServer::class)->middleware(['auth:api', 'throttle:api']);
