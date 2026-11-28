<?php

// Application routes live in each module's routes.php (app/Modules/*/routes.php).
// `/` is Discovery's Explore page (M5).

use Illuminate\Support\Facades\Route;

// Unknown URLs: a 404 that runs through the web middleware, so the friendly error page
// gets the signed-in layout (docs/features/ux-improvements.md #1).
Route::fallback(fn () => abort(404));
