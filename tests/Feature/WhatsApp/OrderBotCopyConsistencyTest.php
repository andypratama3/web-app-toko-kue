<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\OrderBotConversationState;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Region;
use App\Services\WhatsApp\OrderBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsBotWorld;
use Tests\TestCase;

/**
 * Konsistensi copy bot: urutan varian di katalog/detail = pilihan varian,
 * judul kategori memuat kota (R-09), ringkasan tanpa kata "slot" nyasar,
 * dan daftar produk diulang setelah masuk keranjang (R-10).
 */
class OrderBotCopyConsistencyTest extends TestCase
{
    use BuildsBotWorld;
    use RefreshDatabase;

    protected OrderBotService $bot;

    protected Region $region;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => ['id' => 'wamid']], 200)]);
        $this->bindRecordingWhatsapp();
        $this->region = $this->makeRegion('Surabaya');

        $category = $this->makeCategory('Tumpeng');
        // Varian sengaja tidak urut harga: termahal dulu.
        $this->makeProduct($category, 'Kue Ijo', [
            ['name' => 'Isi 12', 'price' => 50000],
            ['name' => 'Isi 3', 'price' => 9000],
        ]);
        $this->makeProduct($category, 'Kue Pandan', [
            ['name' => 'Isi 5', 'price' => 25000],
        ]);

        $this->bot = app(OrderBotService::class);
    }

    public function test_katalog_menyusun_varian_urut_harga_sama_dengan_pilihan(): void
    {
        $c = $this->makeConversation($this->region, [], OrderBotConversationState::WELCOME_SENT->value);

        $this->bot->handleMessage($c, 'PESAN');
        $catalog = $this->recorder->allText();
        $this->assertStringContainsString("- Isi 3: Rp 9.000\n  - Isi 12: Rp 50.000", $catalog);

        // Pilihan varian harus memakai urutan yang sama.
        $this->recorder->reset();
        $this->bot->handleMessage($c->fresh(), '1');
        $options = $this->recorder->allText();
        $this->assertMatchesRegularExpression('/1\. Isi 3\b/', $options);
        $this->assertMatchesRegularExpression('/2\. Isi 12\b/', $options);
    }

    public function test_judul_kategori_memuat_kota(): void
    {
        $c = $this->makeConversation($this->region, [], OrderBotConversationState::MENU_SELECTION->value);

        $this->bot->handleMessage($c, 'Tumpeng');

        $this->assertTrue($this->recorder->hasText('📦 *Tumpeng — Kue Pandan Asli Surabaya*'));
        $this->assertTrue($this->recorder->hasText('- Isi 3: Rp 9.000'));
    }

    public function test_ringkasan_tanpa_kata_slot_nyasar(): void
    {
        $variant = ProductVariant::where('name', 'Isi 5')->first();

        $c = $this->makeConversation($this->region, [
            'form_step' => 5,
            'cart' => [[
                'product_id' => $variant->product_id,
                'product_name' => 'Kue Pandan',
                'variant_id' => $variant->id,
                'variant_name' => 'Isi 5',
                'qty' => 1,
            ]],
            'order_customer' => [
                'name' => 'Budi',
                'address' => 'Jl. Mawar No 10 Surabaya',
                'date' => '20 Nov 2026',
            ],
            'recipient_phone' => '6281234567890',
            'delivery_method' => 'self_pickup',
            'delivery_slot' => '09:00-11:00',
            'ongkir' => 0,
        ], OrderBotConversationState::AWAITING_DELIVERY_SLOT->value);

        $this->bot->handleMessage($c, '1');

        $text = $this->recorder->allText();
        $this->assertStringContainsString('Jam pengiriman: 09:00-11:00', $text);
        $this->assertStringNotContainsString('slot 09:00-11:00', $text);
        $this->assertStringContainsString('*TOTAL: Rp 25.000*', $text);
    }

    public function test_setelah_masuk_keranjang_daftar_produk_diulang_dan_nomor_valid(): void
    {
        $c = $this->makeConversation($this->region, ['form_step' => 0], OrderBotConversationState::AWAITING_ORDER_FORM->value);

        $this->bot->handleMessage($c, '2x Kue Pandan');

        $text = $this->recorder->allText();
        $this->assertStringContainsString('Masuk keranjang', $text);
        $this->assertStringContainsString('Mau pesan apa?', $text);
        $this->assertSame(1, substr_count($text, 'List Produk — Kue Pandan Asli'));

        $c->refresh();
        $this->assertSame(
            [Product::where('name', 'Kue Ijo')->value('id'), Product::where('name', 'Kue Pandan')->value('id')],
            $c->getContext('catalog_ids')
        );

        // Nomor 1 dari daftar terbaru harus menunjuk Kue Ijo.
        $this->recorder->reset();
        $this->bot->handleMessage($c, '1');
        $this->assertTrue($this->recorder->hasText('Kue Ijo'));
    }
}
