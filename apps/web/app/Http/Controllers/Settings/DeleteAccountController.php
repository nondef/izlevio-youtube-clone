<?php

namespace App\Http\Controllers\Settings;

use App\Actions\DeleteUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DeleteAccountController extends Controller
{
    public function __invoke(Request $request, DeleteUser $deleteUser)
    {
        $request->validate([
            'password' => ['required', 'current_password:web'],
        ], attributes: ['password' => 'parola']);

        $user = $request->user();

        // Önce çıkış: logout "beni hatırla" jetonunu yenileyip kullanıcıyı kaydeder;
        // silindikten sonra yapılırsa silinen kullanıcı veritabanına yeniden eklenir
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $deleteUser($user);

        return to_route('home');
    }
}
