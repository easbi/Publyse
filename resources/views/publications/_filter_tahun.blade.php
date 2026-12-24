{{-- Filter tahun publikasi: bawaan tahun berjalan, bisa diganti ke tahun lain atau semua tahun. --}}
<div class="flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-gray-600">
        Menampilkan:
        <strong class="text-gray-900">{{ $tahunTerpilih ? 'Publikasi tahun ' . $tahunTerpilih : 'Publikasi semua tahun' }}</strong>
    </p>
    <form method="GET" action="{{ $action }}" class="flex items-center gap-2">
        <label for="filter-tahun" class="text-sm font-medium text-gray-700">Tahun</label>
        <select id="filter-tahun" name="tahun" onchange="this.form.submit()"
                class="rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
            <option value="semua" @selected($tahunTerpilih === null)>Semua tahun</option>
            @foreach ($daftarTahun as $tahun)
                <option value="{{ $tahun }}" @selected($tahunTerpilih === $tahun)>{{ $tahun }}</option>
            @endforeach
        </select>
        <noscript>
            <button type="submit" class="px-3 py-2 bg-blue-500 text-white text-sm rounded-md hover:bg-blue-600">Tampilkan</button>
        </noscript>
    </form>
</div>
