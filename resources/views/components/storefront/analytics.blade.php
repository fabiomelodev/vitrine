@props(['store', 'events' => []])
@php
    $load = \App\Support\StoreAnalytics::shouldLoad($store);
@endphp
{{-- Pixel da Meta e Google Analytics configurados pela loja (Configurações da loja › Divulgação) --}}
@if ($load)
    <x-analytics-tags
        :pixel="\App\Support\StoreAnalytics::pixelId($store)"
        :ga="\App\Support\StoreAnalytics::gaId($store)"
        :events="$events" />
@endif
