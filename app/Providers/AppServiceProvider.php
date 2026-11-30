<?php

namespace App\Providers;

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
        // Pixel de rastreo en todo correo HTML que envíe la aplicación.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, [\App\Listeners\EmailPixelListener::class, 'sending']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSent::class, [\App\Listeners\EmailPixelListener::class, 'sent']);

        \Illuminate\Support\Facades\View::composer('layouts.public', \App\View\Composers\PublicLayoutComposer::class);
        \Illuminate\Support\Facades\View::composer('layouts.admin', function ($view) {
            $view->with([
                'unreadContactMessages' => \App\Models\ContactMessage::unread()->count(),
                'unreadEventContacts' => \App\Models\EventContact::unread()->count(),
            ]);
        });
    }
}
