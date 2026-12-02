{{--
    Tooltip keterangan (ikon i) untuk penjelasan tambahan yang tidak perlu selalu tampil.
    Pemakaian: <x-info>Teks keterangan.</x-info> atau <x-info label="Tentang ADE">...</x-info>
    Muncul saat diarahkan kursor, difokus keyboard, atau diketuk (kerangka.js). Escape menutupnya.
    Jangan diletakkan di dalam wadah bergulir (.gulir) karena tooltip akan terpotong.
--}}
@props(['label' => 'Keterangan'])
@php $idInfo = 'info-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)); @endphp
<span {{ $attributes->merge(['class' => 'info']) }}>
    <button type="button" class="info-tombol" aria-label="{{ $label }}" aria-describedby="{{ $idInfo }}" aria-expanded="false">
        <svg viewBox="0 0 16 16" width="15" height="15" aria-hidden="true">
            <circle cx="8" cy="8" r="6.7" fill="none" stroke="currentColor" stroke-width="1.4"/>
            <path d="M8 7.3V11.3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
            <circle cx="8" cy="4.9" r="0.95" fill="currentColor"/>
        </svg>
    </button>
    <span class="info-isi" role="tooltip" id="{{ $idInfo }}">{{ $slot }}</span>
</span>
