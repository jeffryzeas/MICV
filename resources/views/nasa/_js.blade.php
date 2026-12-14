@push('scripts')
    @if(!empty($leaflet))<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>@endif
    <script src="{{ asset('js/nasa.js') }}?v={{ filemtime(public_path('js/nasa.js')) }}" defer></script>
@endpush
