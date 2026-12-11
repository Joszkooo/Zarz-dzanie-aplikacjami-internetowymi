<div class="row g-3 mb-1">
    @foreach ($fields as $field)
        {{-- Nie ma dostawy, więc nie ma komu zostawić uwag --}}
        @continue($field->fieldName === 'delivery_comment')
        <div @class(['col-sm-6', $field->cssClass])>
            @include('igniter-orange::includes.checkout.field-'.$field->type, [
                'field' => $field,
                'orderModel' => $order,
            ])
        </div>
    @endforeach
</div>
