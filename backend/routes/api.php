<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (Laravel 13 API-only backend)
|--------------------------------------------------------------------------
| The backend is the authoritative business and security boundary. Domain
| routes are registered here, grouped by domain, as approved Foundation
| capabilities are implemented. No web/session blade routes are served.
*/

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));
});
