{{--
    Data halaman untuk JavaScript, sebagai JSON di dalam <script type="application/json">.
    Tanda < > & ' " di-escape (JSON_HEX_*), jadi isi data tidak bisa menutup tag script.
--}}
@push('data')
    <script type="application/json" id="{{ $idData ?? 'data-halaman' }}">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush
