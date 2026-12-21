<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Company\Models\Company;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_pwa_static_assets_and_manifest_are_valid(): void
    {
        $manifestPath = public_path('manifest.webmanifest');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('BarPOS ERP', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertNotEmpty($manifest['icons']);
        $this->assertNotEmpty($manifest['shortcuts']);

        foreach (['sw.js', 'offline.html', 'icons/icon.svg', 'icons/icon-192x192.png', 'icons/icon-512x512.png', 'icons/icon-maskable-512x512.png', 'icons/apple-touch-icon.png'] as $rel) {
            $this->assertFileExists(public_path($rel), "Missing PWA file: {$rel}");
        }
    }

    public function test_login_and_dashboard_include_pwa_meta_tags_and_install_banner(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('theme-color', false)
            ->assertSee('apple-touch-icon.png', false)
            ->assertSee('pwa-install-banner', false);

        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();

        $this->actingAs($admin)
            ->withSession(['active_company_id' => $cronus->id])
            ->get('/')
            ->assertOk()
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('apple-touch-icon.png', false)
            ->assertSee('pwa-install-banner', false);
    }
}
