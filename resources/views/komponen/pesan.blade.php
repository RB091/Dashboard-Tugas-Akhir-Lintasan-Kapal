@if (session('berhasil'))
    <div class="pesan pesan-berhasil" role="status">{{ session('berhasil') }}</div>
@endif

@if ($errors->any())
    <div class="pesan pesan-galat" role="alert">
        @if ($errors->count() === 1)
            {{ $errors->first() }}
        @else
            <strong>Ada {{ $errors->count() }} hal yang perlu diperbaiki.</strong>
            <ul>
                @foreach ($errors->all() as $galat)
                    <li>{{ $galat }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
