<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Home')->middleware('guest')->name('home');

Route::middleware('auth')->group(function (): void {
    Route::inertia('generations', 'generations/Index')->name('generations.index');
});
