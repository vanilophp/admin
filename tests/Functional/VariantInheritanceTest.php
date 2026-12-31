<?php

declare(strict_types=1);

namespace Vanilo\Admin\Tests\Functional;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Vanilo\Foundation\Models\MasterProduct;
use Vanilo\Foundation\Models\MasterProductVariant;
use Vanilo\Product\Models\ProductState;
use Vanilo\Shipment\Models\ShippingCategory;

class VariantInheritanceTest extends TestCase
{
    private const array FIELDS = ['price', 'original_price', 'excerpt', 'subtitle', 'state', 'shipping_category_id'];

    private MasterProduct $master;

    private ShippingCategory $bulky;

    private ShippingCategory $small;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bulky = ShippingCategory::create(['name' => 'Bulky']);
        $this->small = ShippingCategory::create(['name' => 'Small']);
        $this->master = MasterProduct::create([
            'name' => 'Chair',
            'price' => 100,
            'original_price' => 120,
            'excerpt' => 'Master excerpt',
            'subtitle' => 'Master subtitle',
            'state' => ProductState::ACTIVE,
            'shipping_category_id' => $this->bulky->id,
        ]);
    }

    #[Test] public function saving_the_untouched_form_keeps_every_field_inherited()
    {
        $variant = $this->createVariant();

        $form = $this->readForm($this->editUrl($variant));
        $this->submit($variant, $form)->assertSessionHasNoErrors();

        $this->assertSame(array_fill_keys(self::FIELDS, null), $this->storedValues($variant));

        $this->master->update(['price' => 80, 'state' => ProductState::INACTIVE]);
        $this->assertEquals(80, $variant->fresh()->price);
        $this->assertTrue($variant->fresh()->state->isInactive());
    }

    #[Test] public function the_inherited_values_are_displayed_as_placeholders()
    {
        $this->actingAs($this->admin)->get($this->editUrl($this->createVariant()))
            ->assertOk()
            ->assertSee('placeholder="100"', false)
            ->assertSee('placeholder="120"', false)
            ->assertSee('placeholder="Master excerpt"', false)
            ->assertSee('placeholder="Master subtitle"', false)
            ->assertSee('Same as master (' . ProductState::ACTIVE()->label() . ')')
            ->assertSee('Same as master (Bulky)');
    }

    #[Test] public function saving_the_untouched_form_keeps_the_own_values()
    {
        $own = [
            'price' => 0,
            'original_price' => 55.5,
            'excerpt' => 'Own excerpt',
            'subtitle' => 'Own subtitle',
            'state' => ProductState::INACTIVE,
            'shipping_category_id' => $this->small->id,
        ];
        $variant = $this->createVariant($own);

        $form = $this->readForm($this->editUrl($variant));
        $this->assertEquals($own, array_intersect_key($form, $own));
        $this->submit($variant, $form)->assertSessionHasNoErrors();

        $this->assertEquals($own, $this->storedValues($variant));
    }

    #[Test] public function emptying_the_own_values_restores_the_inheritance()
    {
        $variant = $this->createVariant(['price' => 90, 'state' => ProductState::INACTIVE, 'subtitle' => 'Own']);

        $form = array_merge($this->readForm($this->editUrl($variant)), array_fill_keys(self::FIELDS, null));
        $this->submit($variant, $form)->assertSessionHasNoErrors();

        $this->assertSame(array_fill_keys(self::FIELDS, null), $this->storedValues($variant));
        $this->assertNull($this->readForm($this->editUrl($variant))['price']);
    }

    #[Test] public function emptied_fields_remain_empty_when_the_validation_of_another_field_fails()
    {
        $variant = $this->createVariant(['price' => 90, 'state' => ProductState::INACTIVE]);
        $form = array_merge($this->readForm($this->editUrl($variant)), ['price' => null, 'state' => null, 'sku' => null, 'subtitle' => 'Typed']);

        $response = $this->from($this->editUrl($variant))->followingRedirects()->submit($variant, $form);
        $form = $this->parseForm($response->getContent());

        $this->assertNull($form['price']);
        $this->assertNull($form['state']);
        $this->assertSame('Typed', $form['subtitle']);
    }

    #[Test] public function a_new_variant_inherits_the_fields_by_default()
    {
        $form = $this->readForm(route('vanilo.admin.master_product_variant.create', $this->master));
        foreach (self::FIELDS as $field) {
            $this->assertNull($form[$field], "The `{$field}` should be empty");
        }

        $this->post(
            route('vanilo.admin.master_product_variant.store', $this->master),
            array_merge($form, ['name' => 'Blue Chair', 'sku' => 'CHR-BLUE']),
        )->assertSessionHasNoErrors();

        $variant = MasterProductVariant::findBySku('CHR-BLUE');
        $this->assertSame(array_fill_keys(self::FIELDS, null), $this->storedValues($variant));
        $this->assertTrue($variant->state->isActive());
    }

    #[Test] public function the_name_is_still_required()
    {
        $variant = $this->createVariant();

        $this->actingAs($this->admin);
        $this->submit($variant, ['name' => null, 'sku' => 'CHR-RED'])->assertSessionHasErrors('name');
    }

    #[Test] public function the_master_product_form_does_not_offer_the_same_as_master_option()
    {
        $this->actingAs($this->admin)
            ->get(route('vanilo.admin.master_product.edit', $this->master))
            ->assertOk()
            ->assertSee('value="100"', false)
            ->assertDontSee('Same as master');
    }

    private function createVariant(array $attributes = []): MasterProductVariant
    {
        return MasterProductVariant::create(
            ['master_product_id' => $this->master->id, 'name' => 'Red Chair', 'sku' => 'CHR-RED'] + $attributes
        );
    }

    private function editUrl(MasterProductVariant $variant): string
    {
        return route('vanilo.admin.master_product_variant.edit', [$this->master, $variant]);
    }

    private function submit(MasterProductVariant $variant, array $data)
    {
        return $this->put(route('vanilo.admin.master_product_variant.update', [$this->master, $variant]), $data);
    }

    private function storedValues(MasterProductVariant $variant): array
    {
        $row = (array) DB::table('master_product_variants')->find($variant->id);

        return array_merge(array_flip(self::FIELDS), array_intersect_key($row, array_flip(self::FIELDS)));
    }

    private function readForm(string $url): array
    {
        return $this->parseForm($this->actingAs($this->admin)->get($url)->assertOk()->getContent());
    }

    /** Returns what the browser would submit. Empty values are nulls, like after the ConvertEmptyStringsToNull middleware */
    private function parseForm(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($document);

        $result = [];
        $form = $xpath->query("//form[.//input[@name='sku']]")->item(0);
        foreach ($xpath->query('.//input[@name] | .//textarea[@name] | .//select[@name]', $form) as $element) {
            $name = $element->getAttribute('name');
            if (str_starts_with($name, '_') || 'file' === $element->getAttribute('type')) {
                continue;
            }

            $value = match ($element->nodeName) {
                'textarea' => ltrim($element->textContent, "\r\n"),
                'select' => ($xpath->query('.//option[@selected]', $element)->item(0) ?? $xpath->query('.//option', $element)->item(0))->getAttribute('value'),
                default => $element->getAttribute('value'),
            };
            $result[$name] = '' === $value ? null : $value;
        }

        return $result;
    }
}
