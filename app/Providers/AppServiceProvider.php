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
        // Las subidas temporales de Livewire van al mismo disco que los exámenes. En Vercel el
        // disco local no persiste entre peticiones y el cuerpo está limitado a 4.5 MB; con un
        // disco S3 (Supabase) el navegador sube directo al bucket mediante URL firmada.
        config([
            'livewire.temporary_file_upload.disk' => config('filesystems.attachments_disk'),
            'livewire.temporary_file_upload.rules' => ['required', 'file', 'max:10240'],
        ]);
    }
}
