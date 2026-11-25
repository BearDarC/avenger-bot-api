<?php

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if ($this->app->environment('production') || env('APP_ENV') === 'production') {
            URL::forceScheme('https');
        }

        // 基於資安考量，僅允許本機開發環境 (APP_ENV=local) 存取 OpenAPI 文件
        Gate::define('viewApiDocs', fn ($user = null): bool => $this->app->environment('local'));

        // 只掃描後台管理與業務相關 API，排除 LINE / Telegram Webhook 與系統資訊入口
        Scramble::configure()
            ->routes(function (Route $route): bool {
                return Str::startsWith($route->uri, 'api/')
                    && ! in_array($route->uri, ['api/line', 'api/telegram', 'api/info'], true);
            })
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->secure(
                    SecurityScheme::apiKey('header', 'X-Admin-Token')
                        ->as('AdminTokenAuth')
                        ->setDescription('後台管理員授權碼（對應 LINEBOT_ADMIN_SECRET）')
                );
            });
    }
}
