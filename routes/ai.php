<?php

use App\Mcp\Servers\BathysServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

// Discovery and dynamic client registration. Registration is open to any client
// by design (RFC 7591), so the `mcp-oauth` limiter allows only a few an hour.
Route::middleware('throttle:mcp-oauth')->group(function () {
    Mcp::oauthRoutes();
});

// A token must carry the `mcp:use` scope that Mcp::oauthRoutes() grants, not just exist.
Mcp::web('/mcp', BathysServer::class)->middleware(['auth:api', CheckToken::using('mcp:use'), 'throttle:api']);
