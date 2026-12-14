<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\MasterSku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Edit satu produk (semua size-nya) dalam satu form di Master SKU.
 */
class MasterSkuProductEditTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    private const GROUP = ['nama' => 'CLUB TEST', 'versi' => 'V1', 'sub' => '', 'kategori' => 'DEWASA'];

    /** @return array<string, MasterSku> size => SKU */
    private function makeProduct(): array
    {
        $skus = [];
        foreach (['S', 'M', 'L', 'XL'] as $size) {
            $sku = $this->makeSku("JER-CLUB-{$size}");
            $sku->update(['size' => $size, 'standard_weight_gram' => 250]);
            $skus[$size] = $sku;
        }
        // Produk lain dengan nama sama tapi kategori KIDS: tidak boleh ikut
        MasterSku::create([
            'sku' => 'JER-CLUB-KIDS-M', 'article' => 'ART-1', 'product_name' => 'CLUB TEST', 'version' => 'V1',
            'size_category' => 'KIDS', 'size' => 'M', 'price' => 99000, 'min_stock' => 0, 'status' => 'AKTIF',
        ]);

        return $skus;
    }

    private function payload(array $skus, array $shared = [], array $perSize = []): array
    {
        $sizes = [];
        foreach ($skus as $size => $sku) {
            $sizes[$sku->id] = array_merge([
                'size' => $size, 'size_token' => '', 'price' => 150000, 'cost_price' => '',
                'standard_weight_gram' => 250, 'min_stock' => 0, 'status' => 'AKTIF',
            ], $perSize[$size] ?? []);
        }

        return array_merge([
            'group' => self::GROUP,
            'product_name' => 'CLUB TEST', 'article' => 'ART-1', 'version' => 'V1', 'sub_version' => '', 'size_category' => 'DEWASA',
            'sizes' => $sizes,
        ], $shared);
    }

    public function test_form_shows_all_sizes_of_one_product_in_size_order(): void
    {
        $this->actingAs($this->userWithRole('SUPERVISOR'));
        $skus = $this->makeProduct();
        $this->putStock('JER-CLUB-M', 'A-01-01', 7);

        $this->get(route('master-skus.product.edit', self::GROUP))
            ->assertOk()
            ->assertSeeInOrder(['JER-CLUB-S', 'JER-CLUB-M', 'JER-CLUB-L', 'JER-CLUB-XL'])
            ->assertSee('Stok 7 pcs')
            ->assertSee('Simpan 4 size')
            ->assertDontSee('JER-CLUB-KIDS-M');
    }

    public function test_all_sizes_are_saved_at_once_with_audit_trail(): void
    {
        $user = $this->userWithRole('OWNER');
        $this->actingAs($user);
        $skus = $this->makeProduct();

        $this->put(route('master-skus.product.update'), $this->payload($skus,
            ['product_name' => 'CLUB TEST 2027', 'article' => 'ART-2'],
            [
                'S' => ['price' => 160000, 'cost_price' => 80000, 'min_stock' => 3],
                'M' => ['price' => 160000, 'cost_price' => 80000, 'min_stock' => 5],
                'L' => ['price' => 160000, 'cost_price' => 80000, 'min_stock' => 5],
                'XL' => ['price' => 170000, 'cost_price' => 85000, 'min_stock' => 2, 'standard_weight_gram' => 280, 'status' => 'NONAKTIF'],
            ]))
            ->assertRedirect(route('master-skus.product.edit', ['nama' => 'CLUB TEST 2027', 'versi' => 'V1', 'sub' => '', 'kategori' => 'DEWASA']))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '4 dari 4 size diperbarui'));

        $this->assertSame(4, MasterSku::where('product_name', 'CLUB TEST 2027')->where('article', 'ART-2')->count());
        $xl = MasterSku::where('sku', 'JER-CLUB-XL')->first();
        $this->assertSame([170000, 85000, 280, 2, 'NONAKTIF'], [$xl->price, $xl->cost_price, $xl->standard_weight_gram, $xl->min_stock, $xl->status]);
        $this->assertSame(5, MasterSku::where('sku', 'JER-CLUB-M')->value('min_stock'));
        // Produk KIDS tidak ikut berubah
        $this->assertSame('CLUB TEST', MasterSku::where('sku', 'JER-CLUB-KIDS-M')->value('product_name'));

        $audit = AuditTrail::where('module', 'MASTER_SKU')->where('action', 'UPDATE')->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('CLUB TEST', $audit->old_values['JER-CLUB-XL']['product_name']);
        $this->assertSame(170000, $audit->new_values['sku']['JER-CLUB-XL']['price']);
    }

    public function test_only_changed_sizes_are_written_and_blank_article_is_kept(): void
    {
        $this->actingAs($this->userWithRole('OWNER'));
        $skus = $this->makeProduct();
        $skus['S']->update(['article' => 'ART-S']);

        $this->put(route('master-skus.product.update'), $this->payload($skus, ['article' => ''], ['L' => ['min_stock' => 4]]))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 dari 4 size diperbarui (JER-CLUB-L)'));

        $this->assertSame('ART-S', MasterSku::where('sku', 'JER-CLUB-S')->value('article'));
        $this->assertSame(['JER-CLUB-L'], array_keys(AuditTrail::where('action', 'UPDATE')->sole()->new_values['sku']));

        // Simpan lagi tanpa perubahan: tidak ada audit baru
        $this->put(route('master-skus.product.update'), $this->payload($skus, ['article' => ''], ['L' => ['min_stock' => 4]]))
            ->assertSessionHas('success', 'Tidak ada perubahan.');
        $this->assertSame(1, AuditTrail::where('action', 'UPDATE')->count());
    }

    public function test_duplicate_sizes_and_foreign_skus_are_rejected(): void
    {
        $this->actingAs($this->userWithRole('OWNER'));
        $skus = $this->makeProduct();

        $this->put(route('master-skus.product.update'), $this->payload($skus, [], ['XL' => ['size' => 'l']]))
            ->assertSessionHasErrors('sizes');
        $this->assertSame('XL', MasterSku::where('sku', 'JER-CLUB-XL')->value('size'));

        // SKU dari produk lain (KIDS) tidak boleh ikut diubah lewat form ini
        $kids = MasterSku::where('sku', 'JER-CLUB-KIDS-M')->first();
        $payload = $this->payload($skus);
        $payload['sizes'][$kids->id] = ['size' => 'XS', 'price' => 1, 'standard_weight_gram' => 1, 'min_stock' => 0, 'status' => 'AKTIF'];
        $this->put(route('master-skus.product.update'), $payload)->assertSessionHasErrors('sizes');
        $this->assertSame(99000, MasterSku::where('sku', 'JER-CLUB-KIDS-M')->value('price'));
        $this->assertSame(0, AuditTrail::where('action', 'UPDATE')->count());
    }

    public function test_renaming_into_existing_product_with_same_size_is_rejected(): void
    {
        $this->actingAs($this->userWithRole('OWNER'));
        $skus = $this->makeProduct();

        $this->put(route('master-skus.product.update'), $this->payload($skus, ['size_category' => 'KIDS']))
            ->assertSessionHasErrors('product_name');
        $this->assertSame(4, MasterSku::where('product_name', 'CLUB TEST')->where('size_category', 'DEWASA')->count());
    }

    public function test_warehouse_staff_cannot_open_or_save(): void
    {
        $skus = $this->makeProduct();
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));

        $this->get(route('master-skus.product.edit', self::GROUP))->assertForbidden();
        $this->put(route('master-skus.product.update'), $this->payload($skus, ['product_name' => 'X']))->assertForbidden();
        $this->assertSame(4, MasterSku::where('product_name', 'CLUB TEST')->where('size_category', 'DEWASA')->count());
    }

    public function test_single_sku_edit_page_links_to_product_form(): void
    {
        $this->actingAs($this->userWithRole('OWNER'));
        $skus = $this->makeProduct();

        $this->get(route('master-skus.edit', $skus['M']->id))
            ->assertOk()
            ->assertSee('Edit semua size produk ini sekaligus')
            ->assertSee(e(route('master-skus.product.edit', self::GROUP)), false);
    }
}
