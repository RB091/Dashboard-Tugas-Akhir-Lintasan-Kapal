{{-- Status API jembatan Python. Butuh $layanan (hasil LayananInferensi::sehat()). --}}
@if ($layanan['hidup'])
    <p class="status status-hidup">
        Layanan inferensi aktif di {{ config('msife.layanan.url') }}
        (PyTorch {{ data_get($layanan, 'info.torch') }}, {{ data_get($layanan, 'info.perangkat', 'cpu') }})
    </p>
    @if (($folderSama ?? null) === false)
        <div class="pesan pesan-galat">
            Layanan Python tidak melihat folder storage Laravel. Isi <code>MSIFE_DIR_DATA</code> di
            <code>python-service/.env</code> dengan <code>{{ storage_path('app/private') }}</code>, lalu jalankan ulang layanan.
        </div>
    @endif
@else
    <p class="status status-mati">Layanan inferensi belum berjalan</p>
    <div class="pesan pesan-awas">
        {{ $layanan['pesan'] }}
        Unggah model dan prediksi baru membutuhkan layanan ini; halaman lain tetap berfungsi.
    </div>
@endif
