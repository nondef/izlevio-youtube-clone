<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Oturumdaki kullanıcının kendi bilgileri (e-posta modelde gizli olduğu için açıkça verilir)
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user()->only('id', 'name', 'email', 'created_at');
});
