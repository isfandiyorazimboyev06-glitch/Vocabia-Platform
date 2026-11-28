<?php

use Illuminate\Support\Facades\Route;

// Application routes live in each module's routes.php (app/Modules/*/routes.php).
// This file only holds the M0 placeholder page. Discovery takes over `/` (Explore)
// when it is built.
Route::inertia('/', 'Welcome')->name('home');
