<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();

        Auth::viaRequest('api-token', function (Request $request) {
            $token = $request->bearerToken();

            return $token ? ApiToken::findByPlainText($token)?->user : null;
        });

        // Path resources are looked up only among the authenticated user's data.
        Route::bind('account', fn (string $name) => Auth::user()->accounts()->where('name', $name)->firstOrFail());

        Route::bind('transaction', fn (string $id) => Transaction::ownedBy(Auth::user())->with('account')->findOrFail($id));
    }
}
