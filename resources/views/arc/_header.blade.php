{{-- Kepala halaman Pendaftaran ARC: judul + tab. Parameter: $active, $year (opsional) --}}
<div class="mb-6">
    <h2 class="text-2xl font-bold text-[#0b4f8a]">Pendaftaran Publikasi ARC{{ isset($year) ? ' ' . $year : '' }}</h2>
    <p class="mt-1 text-sm text-gray-600">Khusus admin &middot; PJ dan tanggal pemeriksaan boleh diatur belakangan</p>
</div>

@if (session('success'))
    <div class="mb-4 rounded-md border border-green-400 bg-green-100 px-4 py-3 text-green-800" role="alert">
        {{ session('success') }}
    </div>
@endif

@if ($errors->any())
    <div class="mb-4 rounded-md border border-red-400 bg-red-50 px-4 py-3 text-red-800" role="alert">
        <ul class="list-disc list-inside text-sm">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@php
    $tabs = [
        'index' => ['label' => 'Daftar ARC', 'url' => route('arc.index')],
        'manual' => ['label' => 'Input Manual', 'url' => route('arc.manual')],
        'import' => ['label' => 'Impor Data', 'url' => route('arc.import')],
    ];
@endphp
<div class="flex flex-wrap gap-1">
    @foreach ($tabs as $key => $tab)
        <a href="{{ $tab['url'] }}"
           class="rounded-t-lg border border-b-0 px-4 py-2 text-sm font-semibold {{ $active === $key ? 'border-gray-200 bg-white text-[#0b4f8a]' : 'border-transparent bg-blue-100 text-gray-600 hover:bg-blue-200' }}">
            {{ $tab['label'] }}
        </a>
    @endforeach
</div>
