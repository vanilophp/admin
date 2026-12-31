<?php
    // Variants inherit the empty values from their master. The inherited values must only be displayed as
    // placeholders, otherwise saving the form would write them to the variant as if they were its own
    $master ??= null;
    $hint ??= $master ? __('Leave a field empty to use the value of the master product.') : null;
    $weightUnit = config('vanilo.checkout.default.weight_unit', 'kg');
    $lengthUnit = config('vanilo.checkout.default.length_unit', 'cm');
    $dimensionLabels = ['length' => __('Length'), 'width' => __('Width'), 'height' => __('Height')];

    $ownValues = [
        'weight' => !$master || $model->hasOwnWeight() ? $model->weight : null,
        'length' => !$master || $model->hasOwnLength() ? $model->length : null,
        'width' => !$master || $model->hasOwnWidth() ? $model->width : null,
        'height' => !$master || $model->hasOwnHeight() ? $model->height : null,
    ];
    $inheritedValues = [];
    foreach (array_keys($ownValues) as $field) {
        $inheritedValues[$field] = $master?->{$field};
    }

    $summarize = function (array $fields, string $unit) use ($ownValues, $inheritedValues): ?string {
        $values = array_map(fn ($field) => $ownValues[$field] ?? $inheritedValues[$field], $fields);
        if ([] === array_filter($values, fn ($value) => null !== $value)) {
            return null;
        }

        $hasOwn = [] !== array_filter($fields, fn ($field) => null !== $ownValues[$field]);

        return implode(' × ', array_map(fn ($value) => $value ?? '–', $values)) . ' ' . $unit
            . ($hasOwn ? '' : ' (' . __('from master') . ')');
    };
    $summary = implode(' · ', array_filter([
        $summarize(['weight'], $weightUnit),
        $summarize(array_keys($dimensionLabels), $lengthUnit),
    ])) ?: __('Not set');

    // An empty string (unlike null) stops the form builder from reading the (inherited) value from the model.
    // After a failed validation the old input is used, thus a field that was just emptied has to remain empty
    $valueOf = fn (string $field) => $errors->any() ? '' : ($ownValues[$field] ?? '');
    $attributesOf = fn (string $field, string $label) => [
        'class' => 'form-control inherited-placeholder' . ($errors->has($field) ? ' is-invalid' : ''),
        'placeholder' => $inheritedValues[$field] ?? '',
        'inputmode' => 'decimal',
        'aria-label' => $label,
    ];
?>
<div class="my-3">
    <x-vanilo::collapsible-form-block name="dimensions" :label="__('Weight & Dimensions')" label-size="5" :summary="$summary" fields="weight,length,width,height">
        <div class="row">
            <div class="mb-3 col-12 col-md-4">
                <label class="form-control-label">{{ __('Weight') }}</label>
                <div class="input-group">
                    {{ Form::text('weight', $valueOf('weight'), $attributesOf('weight', __('Weight'))) }}
                    <span class="input-group-text">{{ $weightUnit }}</span>
                </div>
                @if ($errors->has('weight'))
                    <input type="hidden" class="form-control is-invalid">
                    <div class="invalid-feedback">{{ $errors->first('weight') }}</div>
                @endif
            </div>

            <div class="mb-3 col-12 col-md-8">
                <label class="form-control-label">{{ implode(' × ', $dimensionLabels) }}</label>
                <div class="input-group">
                    @foreach ($dimensionLabels as $field => $label)
                        {{ Form::text($field, $valueOf($field), $attributesOf($field, $label)) }}
                        <span class="input-group-text">{{ $loop->last ? $lengthUnit : '×' }}</span>
                    @endforeach
                </div>
                @foreach ($dimensionLabels as $field => $label)
                    @if ($errors->has($field))
                        <input type="hidden" class="form-control is-invalid">
                        <div class="invalid-feedback">{{ $errors->first($field) }}</div>
                    @endif
                @endforeach
            </div>
        </div>
        @if ($hint)
            <small class="text-secondary">{{ $hint }}</small>
        @endif
    </x-vanilo::collapsible-form-block>
</div>

<style>
    .inherited-placeholder::placeholder {
        font-style: italic;
    }
</style>
