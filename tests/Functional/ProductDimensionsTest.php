<?php

declare(strict_types=1);

namespace Vanilo\Admin\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vanilo\Foundation\Models\MasterProduct;
use Vanilo\Foundation\Models\MasterProductVariant;
use Vanilo\Foundation\Models\Product;

class ProductDimensionsTest extends TestCase
{
    private const array DIMENSIONS = ['weight' => 1.2, 'length' => 30, 'width' => 20, 'height' => 10.5];

    #[Test] public function the_create_forms_contain_the_empty_fields()
    {
        $master = MasterProduct::create(['name' => 'Chair']);

        foreach ([
            route('vanilo.admin.product.create'),
            route('vanilo.admin.master_product.create'),
            route('vanilo.admin.master_product_variant.create', $master),
        ] as $url) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Not set')->getContent();
            foreach (array_keys(self::DIMENSIONS) as $field) {
                $this->assertSame('', $this->input($html, $field)->getAttribute('value'));
            }
        }
    }

    #[Test] public function the_values_and_the_configured_units_are_shown_on_the_product_form()
    {
        config(['vanilo.checkout.default.weight_unit' => 'lb', 'vanilo.checkout.default.length_unit' => 'in']);
        $product = Product::create(['name' => 'Chair', 'sku' => 'CHR'] + self::DIMENSIONS);

        $response = $this->actingAs($this->admin)->get(route('vanilo.admin.product.edit', $product));

        $response->assertOk()->assertSee('1.2 lb · 30 × 20 × 10.5 in');
        $this->assertSame('1.2', $this->input($response->getContent(), 'weight')->getAttribute('value'));
        $this->assertSame('10.5', $this->input($response->getContent(), 'height')->getAttribute('value'));
    }

    #[Test] public function a_product_can_be_updated_and_its_dimensions_can_be_cleared()
    {
        $product = Product::create(['name' => 'Chair', 'sku' => 'CHR']);
        $url = route('vanilo.admin.product.update', $product);
        $data = ['name' => 'Chair', 'sku' => 'CHR', 'state' => 'active'];

        $this->actingAs($this->admin)->put($url, $data + self::DIMENSIONS)->assertSessionHasNoErrors();
        $this->assertEquals(self::DIMENSIONS, $product->fresh()->only(array_keys(self::DIMENSIONS)));

        $this->put($url, $data + array_fill_keys(array_keys(self::DIMENSIONS), null))->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->weight);
        $this->assertFalse($product->fresh()->hasDimensions());
    }

    #[Test] public function a_master_product_can_be_updated()
    {
        $master = MasterProduct::create(['name' => 'Chair']);

        $this->actingAs($this->admin)
            ->put(route('vanilo.admin.master_product.update', $master), ['name' => 'Chair', 'state' => 'active'] + self::DIMENSIONS)
            ->assertSessionHasNoErrors();

        $this->assertEquals(self::DIMENSIONS, $master->fresh()->only(array_keys(self::DIMENSIONS)));
        $this->get(route('vanilo.admin.master_product.edit', $master))->assertOk()->assertSee('1.2 kg · 30 × 20 × 10.5 cm');
    }

    #[Test] public function saving_the_variant_form_unchanged_keeps_the_inheritance_from_the_master()
    {
        [$master, $variant] = $this->createVariant(['weight' => 1.5]);

        $response = $this->actingAs($this->admin)
            ->get(route('vanilo.admin.master_product_variant.edit', [$master, $variant]))
            ->assertOk()
            ->assertSee('1.5 kg · 30 × 20 × 10.5 cm (from master)');

        $submitted = [];
        foreach (array_keys(self::DIMENSIONS) as $field) {
            $input = $this->input($response->getContent(), $field);
            $submitted[$field] = $input->getAttribute('value');
            $this->assertSame((string) self::DIMENSIONS[$field], $input->getAttribute('placeholder'));
        }
        $this->assertSame(['weight' => '1.5', 'length' => '', 'width' => '', 'height' => ''], $submitted);

        // The ConvertEmptyStringsToNull middleware does this in real applications
        $submitted = array_map(fn ($value) => '' === $value ? null : $value, $submitted);
        $this->put(
            route('vanilo.admin.master_product_variant.update', [$master, $variant]),
            ['name' => 'Red Chair', 'sku' => 'CHR-RED'] + $submitted,
        )->assertSessionHasNoErrors();

        $variant = $variant->fresh();
        $this->assertTrue($variant->hasOwnWeight());
        $this->assertFalse($variant->hasOwnLength());
        $this->assertFalse($variant->hasOwnWidth());
        $this->assertFalse($variant->hasOwnHeight());
        $this->assertEquals(30, $variant->length);
    }

    #[Test] public function a_zero_weight_of_a_variant_is_its_own_value()
    {
        [$master, $variant] = $this->createVariant(['weight' => 0]);

        $html = $this->actingAs($this->admin)
            ->get(route('vanilo.admin.master_product_variant.edit', [$master, $variant]))
            ->getContent();

        $this->assertSame('0', $this->input($html, 'weight')->getAttribute('value'));
    }

    #[Test] public function the_section_opens_and_keeps_the_submitted_input_when_the_validation_fails()
    {
        [$master, $variant] = $this->createVariant(['weight' => 1.5]);
        $edit = route('vanilo.admin.master_product_variant.edit', [$master, $variant]);

        $html = $this->actingAs($this->admin)->from($edit)->followingRedirects()->put(
            route('vanilo.admin.master_product_variant.update', [$master, $variant]),
            ['name' => 'Red Chair', 'sku' => 'CHR-RED', 'weight' => null, 'length' => '-3'],
        )->getContent();

        $this->assertMatchesRegularExpression('/id="collapsible-dimensions" class="collapse show"/', $html);
        $this->assertSame('', $this->input($html, 'weight')->getAttribute('value'));
        $this->assertSame('-3', $this->input($html, 'length')->getAttribute('value'));
    }

    #[Test, DataProvider('fields')] public function negative_values_are_rejected(string $field)
    {
        [$master, $variant] = $this->createVariant();
        $product = Product::create(['name' => 'Table', 'sku' => 'TBL']);
        $this->actingAs($this->admin);

        $this->post(route('vanilo.admin.product.store'), [$field => -1])->assertSessionHasErrors($field);
        $this->put(route('vanilo.admin.product.update', $product), [$field => -1])->assertSessionHasErrors($field);
        $this->post(route('vanilo.admin.master_product.store'), [$field => -1])->assertSessionHasErrors($field);
        $this->put(route('vanilo.admin.master_product.update', $master), [$field => -1])->assertSessionHasErrors($field);
        $this->post(route('vanilo.admin.master_product_variant.store', $master), [$field => -1])->assertSessionHasErrors($field);
        $this->put(route('vanilo.admin.master_product_variant.update', [$master, $variant]), [$field => -1])->assertSessionHasErrors($field);
    }

    public static function fields(): array
    {
        return [['weight'], ['length'], ['width'], ['height']];
    }

    private function createVariant(array $attributes = []): array
    {
        $master = MasterProduct::create(['name' => 'Chair'] + self::DIMENSIONS);
        $variant = MasterProductVariant::create(
            ['master_product_id' => $master->id, 'name' => 'Red Chair', 'sku' => 'CHR-RED'] + $attributes
        );

        return [$master, $variant];
    }

    private function input(string $html, string $name): \DOMElement
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $inputs = (new \DOMXPath($document))->query("//input[@name='{$name}']");
        $this->assertCount(1, $inputs, "There should be exactly one `{$name}` input");

        return $inputs->item(0);
    }
}
