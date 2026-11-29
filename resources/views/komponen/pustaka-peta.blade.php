{{-- Leaflet + modul peta; sertakan di halaman yang menampilkan peta. --}}
@pushOnce('gaya')
    <link rel="stylesheet" href="@aset('vendor/leaflet/leaflet.css')">
@endPushOnce
@pushOnce('pustaka')
    <script src="@aset('vendor/leaflet/leaflet.js')" defer></script>
@endPushOnce
@pushOnce('skrip')
    <script src="@aset('js/peta.js')" defer></script>
@endPushOnce
