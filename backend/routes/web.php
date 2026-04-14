<?php

use Illuminate\Support\Facades\Route;

// Redirect bare / to the admin login page
Route::get('/', fn () => redirect()->route('admin.login'));
