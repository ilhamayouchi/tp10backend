<?php
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'));
Route::get('/up', fn () => response()->json(['status' => 'ok']));
