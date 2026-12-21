<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Logo e ícono de la Fundación Queremos a Ocumare en el sistema. */
class BrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_logo_files_exist(): void
    {
        foreach (['favicon.ico', 'images/logo.png', 'images/logo-mark.png', 'images/icon-192.png', 'images/icon-512.png', 'images/apple-touch-icon.png'] as $file) {
            $this->assertFileExists(public_path($file), $file);
        }
    }

    public function test_login_shows_the_logo_and_the_icon(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('images/logo.png', false)
            ->assertSee('alt="Fundación Queremos a Ocumare: una mano amiga"', false)
            ->assertSee('rel="icon"', false)
            ->assertSee('images/apple-touch-icon.png', false);
    }

    public function test_app_menu_and_queue_monitor_show_the_logo(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('images/logo-mark.png', false)
            ->assertSee('rel="icon"', false);

        $this->actingAs($user)->get(route('queue.index'))
            ->assertOk()
            ->assertSee('images/logo-mark.png', false)
            ->assertSee('rel="icon"', false);
    }

    public function test_vercel_serves_the_images_folder(): void
    {
        $routes = json_decode(file_get_contents(base_path('vercel.json')), true)['routes'];
        $sources = array_column($routes, 'src');

        // La regla de imágenes va antes de la que manda todo a PHP.
        $this->assertContains('/images/(.*)', $sources);
        $this->assertLessThan(array_search('/(.*)', $sources), array_search('/images/(.*)', $sources));
    }
}
