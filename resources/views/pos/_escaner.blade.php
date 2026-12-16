{{-- Lector de códigos de barras: pistola (USB/Bluetooth) y cámara. Se usa con window.jzEscaner. --}}
@once
<script src="{{ asset('js/escaner.js') }}?v={{ filemtime(public_path('js/escaner.js')) }}" data-zxing="{{ asset('js/vendor/zxing-0.21.3.min.js') }}"></script>
@endonce
