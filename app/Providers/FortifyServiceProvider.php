<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Requests\LoginRequest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
// use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable; たぶんいらないから後で消す
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(FortifyLoginRequest::class, LoginRequest::class);

        // ログイン成功時のリダイレクト先を権限によって分岐
        $this->app->singleton(LoginResponse::class, function () {
            return new class implements LoginResponse
            {
                public function toResponse($request)
                {
                    $user = auth()->user();

                    // 管理者の場合は管理者用のトップ（一覧）へリダイレクト
                    if ($user && method_exists($user, 'isAdmin') && $user->isAdmin()) {
                        return redirect()->route('admin.index');
                    }

                    // 一般ユーザーの場合は通常の勤怠一覧へリダイレクト
                    return redirect()->route('attendance.index');
                }
            };
        });

        // Fortify が LogoutResponse インターフェースを必要とした時に、自作の処理を返すよう上書きする
        $this->app->singleton(LogoutResponse::class, function ($app) {
            return new class implements LogoutResponse
            {
                public function toResponse($request)
                {
                    // 直前のページやリクエストURLで管理者か一般ユーザーかを判定
                    $referer = $request->headers->get('referer');

                    // adminが含まれる場合管理者用のログインページにリダイレクト
                    if ($referer && str_contains($referer, '/admin')) {
                        return redirect()->route('admin.login');
                    }

                    return redirect()->route('login');
                }
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        // Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);　たぶんいらないので後で消す

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        /** 今回はたぶん2要素認証(ワンタイムパスワードなど)は使わないためあとで消す
         *RateLimiter::for('two-factor', function (Request $request) {
         *    return Limit::perMinute(5)->by($request->session()->get('login.id'));
         *});
         */

        // 管理者用ログインフォームのビュー指定
        Fortify::loginView(function (Request $request) {

            // 管理者用ログイン画面指定
            if ($request->is('admin/login') || $request->routeIs('admin.login')) {
                return view('admin.admin-login');
            }

            // それ以外（一般ユーザー用の）画面指定
            return view('user.user-login');
        });

        // ユーザー登録フォームのビュー指定
        Fortify::registerView(function () {
            return view('user.register');
        });

    }
}
