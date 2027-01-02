@php
$brand = config('app.self_hosted') && !isset($noBranding)
    ? app(\App\Service\Branding\InstanceBranding::class)->email()
    : [];
@endphp
@component('mail::layout')
    {{-- Header --}}
    @slot('header')
        @if (!(isset($noBranding) && $noBranding))
            @component('mail::header', ['url' => front_url()])
                {{ $brand['name'] ?? config('app.name') }}
            @endcomponent
        @endif
    @endslot

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        @slot('subcopy')
            @component('mail::subcopy')
                {{ $subcopy }}
            @endcomponent
        @endslot
    @endisset

    {{-- Footer --}}
    @slot('footer')
        @component('mail::footer')
            @if (!(isset($noBranding) && $noBranding))
                © {{ date('Y') }} {{ $brand['name'] ?? config('app.name') }}. @lang('All rights reserved.')
            @endif
        @endcomponent
    @endslot
@endcomponent
