<?php

declare(strict_types=1);

/**
 * Contains the VariantFormFields class.
 *
 * @copyright   Copyright (c) 2026 Vanilo UG
 * @author      Attila Fulop
 * @license     MIT
 * @since       2026-12-31
 *
 */

namespace Vanilo\Admin\Support;

use Illuminate\Support\Str;
use Vanilo\MasterProduct\Contracts\MasterProduct;
use Vanilo\MasterProduct\Contracts\MasterProductVariant;

/**
 * Tells the variant's own values and the ones inherited from the master product apart
 *
 * If a dual-present field of a variant is null, then the model returns the value of the master product. If forms
 * were using that as the field's value, then saving the form would write it to the variant as its own value.
 */
final class VariantFormFields
{
    public function __construct(
        private readonly MasterProductVariant $variant,
        private readonly MasterProduct $master,
        private readonly bool $hasErrors = false,
    ) {
    }

    public function own(string $field): mixed
    {
        // Eg. hasOwnPrice(), hasOwnShippingCategory()
        $hasOwn = 'hasOwn' . Str::studly(Str::chopEnd($field, '_id'));

        return $this->variant->{$hasOwn}() ? $this->variant->{$field} : null;
    }

    public function inherited(string $field): mixed
    {
        return $this->master->{$field};
    }

    /**
     * Returns the value to pass to the form builder. It's never null, since that makes the form builder read the
     * (inherited) value from the model. After a failed validation, the form builder uses the old input, except
     * for the fields that were left empty, thus those have to remain empty instead of getting the saved value
     */
    public function value(string $field): mixed
    {
        return $this->hasErrors ? '' : ($this->own($field) ?? '');
    }
}
