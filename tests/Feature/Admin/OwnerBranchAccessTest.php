<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderBotConversationState;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OwnerBranchAccessTest extends TestCase
{
    use RefreshDatabase;

    protected Region $malang;
    protected Region $surabaya;
    protected User $admin;
    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'kurir', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);

        $this->malang = Region::create(['name' => 'Malang', 'slug' => 'malang', 'is_active' => true]);
        $this->surabaya = Region::create(['name' => 'Surabaya', 'slug' => 'surabaya', 'is_active' => true]);

        $this->admin = User::create([
            'name' => 'Admin Surabaya',
            'email' => 'admin.branch@test.com',
            'password' => bcrypt('password'),
            'region_id' => $this->surabaya->id,
        ]);
        $this->admin->assignRole('admin');

        $this->owner = User::create([
            'name' => 'Owner',
            'email' => 'owner.branch@test.com',
            'password' => bcrypt('password'),
            'region_id' => $this->surabaya->id,
        ]);
        $this->owner->assignRole('owner');
    }

    protected function makeCustomer(Region $region, string $phone): Customer
    {
        return Customer::create([
            'name' => 'Pembeli',
            'address' => 'Jl. Mawar No 1',
            'phone' => $phone,
            'region_id' => $region->id,
        ]);
    }

    protected function makeConversation(Region $region, string $phone): WhatsAppConversation
    {
        return WhatsAppConversation::create([
            'phone_number' => $phone,
            'profile_name' => 'Pelanggan',
            'region_id' => $region->id,
            'status' => 'active',
            'current_state' => OrderBotConversationState::INIT->value,
        ]);
    }

    public function test_owner_bisa_membuka_dashboard_cabang_lain(): void
    {
        $this->actingAs($this->owner)
            ->get('/admin/dashboard/malang')
            ->assertOk();
    }

    public function test_admin_biasa_ditolak_membuka_dashboard_cabang_lain(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/dashboard/malang')
            ->assertForbidden();
    }

    public function test_admin_biasa_hanya_melihat_chat_cabang_sendiri_walaupun_meminta_semua(): void
    {
        $this->makeConversation($this->malang, '628111111111');
        $this->makeConversation($this->surabaya, '628222222222');

        $response = $this->actingAs($this->admin)->get('/admin/chat?region=all');

        $response->assertOk();
        $regionIds = collect($response->viewData('conversations')->items())->pluck('region_id')->all();
        $this->assertSame([$this->surabaya->id], $regionIds);
    }

    public function test_admin_biasa_ditolak_membuka_chat_cabang_lain(): void
    {
        $conversation = $this->makeConversation($this->malang, '628111111111');

        $this->actingAs($this->admin)
            ->get(route('admin.chat.show', $conversation->id))
            ->assertForbidden();
    }

    public function test_owner_bisa_membuka_chat_cabang_lain(): void
    {
        $conversation = $this->makeConversation($this->malang, '628111111111');

        $this->actingAs($this->owner)
            ->get(route('admin.chat.show', $conversation->id))
            ->assertOk();
    }

    public function test_owner_bisa_melihat_order_cabang_lain(): void
    {
        foreach ([$this->malang, $this->surabaya] as $region) {
            $customer = Customer::create([
                'name' => 'Pembeli',
                'address' => 'Jl. Mawar No 1',
                'phone' => '628'.fake()->numerify('##########'),
                'region_id' => $region->id,
            ]);
            Order::create([
                'customer_id' => $customer->id,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'payment_method' => 'Transfer',
                'total_amount' => 50000,
                'region_id' => $region->id,
                'status' => 'menunggu_verifikasi_admin',
            ]);
        }

        $response = $this->actingAs($this->owner)->get('/admin/orders');

        $response->assertOk();
        $this->assertCount(2, $response->viewData('orders'));
    }

    public function test_admin_biasa_ditolak_mengubah_pengaturan_cabang_lain(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.regions.update', $this->malang), ['owner_phone' => '628123456789'])
            ->assertForbidden();
    }

    public function test_owner_bisa_mengubah_pengaturan_cabang_lain(): void
    {
        $this->actingAs($this->owner)
            ->put(route('admin.regions.update', $this->malang), ['owner_phone' => '628123456789'])
            ->assertRedirect(route('admin.regions.index'));

        $this->assertSame('628123456789', $this->malang->fresh()->owner_phone);
    }

    public function test_admin_biasa_tidak_bisa_preview_penerima_semua_cabang_via_region_zero(): void
    {
        $this->makeCustomer($this->malang, '628111111111');
        $this->makeCustomer($this->surabaya, '628222222222');

        $this->actingAs($this->admin)
            ->get(route('admin.broadcast.preview-count', ['region_id' => 0]))
            ->assertOk()
            ->assertJson(['count' => 1]);
    }

    public function test_admin_biasa_tidak_bisa_broadcast_ke_semua_cabang_via_region_zero(): void
    {
        $template = WhatsAppTemplate::create([
            'name' => 'promo',
            'body_text' => 'Halo {{1}}',
            'parameters_count' => 1,
            'is_active' => true,
        ]);
        $this->makeCustomer($this->malang, '628111111111');
        $this->makeCustomer($this->surabaya, '628222222222');

        $this->actingAs($this->admin)
            ->post(route('admin.broadcast.store'), [
                'whatsapp_template_id' => $template->id,
                'title' => 'Promo',
                'region_id' => 0,
                'parameters' => [1 => 'Pelanggan'],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('region_id');

        $this->assertDatabaseCount('whatsapp_broadcasts', 0);
    }

    public function test_admin_biasa_tidak_bisa_melihat_broadcast_semua_cabang(): void
    {
        $template = WhatsAppTemplate::create([
            'name' => 'global',
            'body_text' => 'Halo',
            'parameters_count' => 0,
            'is_active' => true,
        ]);
        $broadcast = WhatsAppBroadcast::create([
            'user_id' => $this->owner->id,
            'region_id' => null,
            'whatsapp_template_id' => $template->id,
            'title' => 'Broadcast Semua Cabang',
            'status' => 'queued',
            'recipient_count' => 2,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.broadcast.index'))
            ->assertDontSee($broadcast->title);

        $this->actingAs($this->admin)
            ->get(route('admin.broadcast.show', $broadcast))
            ->assertForbidden();
    }
}
