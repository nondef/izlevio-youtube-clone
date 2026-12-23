<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

// Uygulamanın tamamı yönetim paneli
Route::redirect('/', '/admin');

// Panelin dili (kullanıcı menüsü ve giriş ekranı)
Route::get('locale/{locale}', LocaleController::class)->name('locale.update');
