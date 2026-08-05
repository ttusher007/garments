@props(['amount'])

<span {{ $attributes }}>{{ config('app.currency', 'Tk') }} {{ number_format((float) $amount, 2) }}</span>
