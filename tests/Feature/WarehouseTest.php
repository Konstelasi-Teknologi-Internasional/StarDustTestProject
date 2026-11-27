<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use StarDust\Read\EntryQuery;
use StarDust\StarDust;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        DB::table('users')->truncate();
        DB::table('entry_data')->truncate();
        DB::table('stardust_models')->truncate();
        DB::table('stardust_fields')->truncate();
        DB::table('stardust_pages')->truncate();
        DB::table('stardust_slot_assignments')->truncate();
        DB::table('stardust_import_jobs')->truncate();
        DB::table('stardust_sync_queue')->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        $this->artisan('inventory:setup', ['--seed' => true]);
        $this->seed(UserSeeder::class);
    }

    public function test_admin_perusahaan_can_access_create_warehouse_page(): void
    {
        $adminPerusahaan = User::where('role', 'admin_perusahaan')->first();
        $response = $this->actingAs($adminPerusahaan)->get('/warehouses/create');

        $response->assertStatus(200);
        $response->assertSee('Tambah Gudang Baru');
    }

    public function test_admin_perusahaan_can_create_new_warehouse_via_stardust(): void
    {
        $adminPerusahaan = User::where('role', 'admin_perusahaan')->first();

        $payload = [
            'name' => 'Gudang Hub Semarang',
            'code' => 'WH-SMG-04',
            'location' => 'Kawasan Industri Terboyo, Semarang',
            'manager' => 'Hendra Wijaya',
        ];

        $response = $this->actingAs($adminPerusahaan)->post('/warehouses', $payload);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Check StarDust entry creation
        $stardust = app(StarDust::class);
        $models = $stardust->listModels(1);
        $gudangModel = collect($models)->firstWhere('name', 'gudang');

        $page = $stardust->read(new EntryQuery(
            tenantId: 1,
            modelId: $gudangModel->modelId,
            pageSize: 200,
        ));

        $names = collect($page->rows)->map(fn ($r) => $r->fields['name'] ?? null)->all();
        $this->assertContains('Gudang Hub Semarang', $names);
    }

    public function test_admin_platform_cannot_access_create_warehouse_page(): void
    {
        $adminPlatform = User::where('role', 'admin_platform')->first();
        $response = $this->actingAs($adminPlatform)->get('/warehouses/create');

        $response->assertStatus(403);
    }

    public function test_admin_platform_cannot_store_new_warehouse(): void
    {
        $adminPlatform = User::where('role', 'admin_platform')->first();

        $payload = [
            'name' => 'Gudang Unauthorized Platform',
            'code' => 'WH-UNAUTH-01',
            'location' => 'Jakarta',
            'manager' => 'Nobody',
        ];

        $response = $this->actingAs($adminPlatform)->post('/warehouses', $payload);

        $response->assertStatus(403);
    }

    public function test_staff_cannot_access_create_warehouse_page(): void
    {
        $staff = User::whereIn('role', ['staff_gudang', 'staff'])->first();
        $response = $this->actingAs($staff)->get('/warehouses/create');

        $response->assertStatus(403);
    }

    public function test_staff_cannot_store_new_warehouse(): void
    {
        $staff = User::whereIn('role', ['staff_gudang', 'staff'])->first();

        $payload = [
            'name' => 'Gudang Unauthorized',
            'code' => 'WH-UNAUTH-99',
            'location' => 'Unknown',
            'manager' => 'Nobody',
        ];

        $response = $this->actingAs($staff)->post('/warehouses', $payload);

        $response->assertStatus(403);
    }

    public function test_admin_perusahaan_can_create_warehouse_for_new_company_with_tenant_id_other_than_1(): void
    {
        $newCompany = Company::create([
            'name' => 'PT Mandiri Logistik Baru',
            'code' => 'MLB-02',
        ]);

        $adminPerusahaanBaru = User::create([
            'name' => 'Direktur Baru',
            'email' => 'direkturbaru@mlb.com',
            'password' => bcrypt('password'),
            'role' => UserRole::AdminPerusahaan,
            'company_id' => $newCompany->id,
        ]);

        $adminPerusahaanBaru->managedCompanies()->syncWithoutDetaching([
            $newCompany->id => ['access_level' => 'owner'],
        ]);

        $payload = [
            'name' => 'Gudang Cabang Bandung',
            'code' => 'WH-BDG-01',
            'location' => 'Gedebage, Bandung',
            'manager' => 'Cecep Supriatna',
            'company_id' => $newCompany->id,
        ];

        $response = $this->actingAs($adminPerusahaanBaru)->post('/warehouses', $payload);

        $response->assertRedirect(route('company.dashboard'));
        $response->assertSessionHas('success');

        // Check StarDust entry creation for new tenant
        $stardust = app(StarDust::class);
        $models = $stardust->listModels($newCompany->id);
        $gudangModel = collect($models)->firstWhere('name', 'gudang');

        $this->assertNotNull($gudangModel, 'Model gudang harus otomatis terprovision di StarDust untuk tenant baru.');

        $page = $stardust->read(new EntryQuery(
            tenantId: $newCompany->id,
            modelId: $gudangModel->modelId,
            pageSize: 200,
        ));

        $names = collect($page->rows)->map(fn ($r) => $r->fields['name'] ?? null)->all();
        $this->assertContains('Gudang Cabang Bandung', $names);
    }
}
