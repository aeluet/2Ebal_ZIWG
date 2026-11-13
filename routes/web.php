<?php

use App\Http\Controllers\BezeroaController;
use App\Http\Controllers\OdooPartnerController;
use App\Http\Controllers\OdooProduktuaController;
use App\Http\Controllers\ProduktuaController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/partnerrak', [OdooPartnerController::class, 'index'])->name('partnerrak.index');

Route::get('/bezeroak/sortu', [BezeroaController::class, 'create'])->name('bezeroak.create');
Route::post('/bezeroak', [BezeroaController::class, 'store'])->name('bezeroak.store');

// Zuk zeuk: produktuak
Route::get('/produktuak', [OdooProduktuaController::class, 'index'])->name('produktuak.index');
Route::get('/produktuak/sortu', [ProduktuaController::class, 'create'])->name('produktuak.create');
Route::post('/produktuak', [ProduktuaController::class, 'store'])->name('produktuak.store');
