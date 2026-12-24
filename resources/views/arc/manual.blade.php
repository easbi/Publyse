@extends('layouts.app')

@section('content')
<div class="py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        @include('arc._header', ['active' => 'manual'])

        <div class="rounded-b-xl rounded-tr-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
            <p class="mb-4 text-sm text-gray-600">Daftarkan satu publikasi ARC. Tanda <span class="font-bold text-red-600">*</span> wajib diisi.</p>

            <form method="POST" action="{{ route('arc.manual.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="name" class="block text-sm font-semibold text-gray-700">Judul Publikasi <span class="text-red-600">*</span></label>
                        <input type="text" name="name" id="name" value="{{ old('name') }}" required maxlength="200"
                               placeholder="cth. Kota Padang Panjang Dalam Angka 2027"
                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="title_en" class="block text-sm font-semibold text-gray-700">Judul (Inggris) <span class="font-normal text-gray-500">(boleh kosong)</span></label>
                        <input type="text" name="title_en" id="title_en" value="{{ old('title_en') }}" maxlength="200"
                               placeholder="cth. Padang Panjang Municipality in Figures 2027"
                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                    </div>

                    <div>
                        <label for="category" class="block text-sm font-semibold text-gray-700">Kategori <span class="text-red-600">*</span></label>
                        <input type="text" name="category" id="category" value="{{ old('category') }}" required maxlength="100"
                               list="category-options" placeholder="cth. Daerah Dalam Angka"
                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                        <datalist id="category-options">
                            <option value="Daerah Dalam Angka"></option>
                            <option value="Kecamatan Dalam Angka"></option>
                            <option value="Publikasi Lainnya"></option>
                            <option value="PDRB Menurut Lapangan Usaha (Kabupaten/Kota)"></option>
                            <option value="PDRB Menurut Pengeluaran (Kabupaten/Kota)"></option>
                            <option value="Statistik Kesejahteraan Rakyat"></option>
                        </datalist>
                    </div>

                    <div>
                        <label for="language" class="block text-sm font-semibold text-gray-700">Bahasa <span class="text-red-600">*</span></label>
                        <select name="language" id="language" required
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                            <option value="">— Pilih bahasa —</option>
                            @foreach (['Indonesia', 'Indonesia dan Inggris', 'Inggris'] as $language)
                                <option value="{{ $language }}" @selected(old('language') === $language)>{{ $language }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="frequency" class="block text-sm font-semibold text-gray-700">Frekuensi Terbit <span class="text-red-600">*</span></label>
                        <select name="frequency" id="frequency" required
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                            @foreach (['Tahunan', 'Semesteran', 'Triwulanan', 'Bulanan'] as $frequency)
                                <option value="{{ $frequency }}" @selected(old('frequency', 'Tahunan') === $frequency)>{{ $frequency }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="arc_year" class="block text-sm font-semibold text-gray-700">Tahun ARC <span class="text-red-600">*</span></label>
                        <input type="number" name="arc_year" id="arc_year" value="{{ old('arc_year', $defaultYear) }}" required min="2000" max="2100"
                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                    </div>

                    <div>
                        <label for="release_date" class="block text-sm font-semibold text-gray-700">Jadwal Rilis <span class="text-red-600">*</span></label>
                        <input type="date" name="release_date" id="release_date" value="{{ old('release_date') }}" required
                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                    </div>

                    <div>
                        <label for="review_deadline" class="block text-sm font-semibold text-gray-700">Tanggal Pemeriksaan <span class="font-normal text-gray-500">(boleh kosong)</span></label>
                        <input type="date" name="review_deadline" id="review_deadline" value="{{ old('review_deadline') }}"
                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="pj_id" class="block text-sm font-semibold text-gray-700">Penanggung Jawab (PJ) <span class="font-normal text-gray-500">(boleh kosong, diatur belakangan)</span></label>
                        <select name="pj_id" id="pj_id"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                            <option value="">— Belum ditentukan —</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected((string) old('pj_id') === (string) $user->id)>
                                    {{ $user->fullname ?? $user->username }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">PJ langsung menjadi pembuat publikasi dan menerima notifikasi lonceng.</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="document_file" class="block text-sm font-semibold text-gray-700">Naskah PDF <span class="font-normal text-gray-500">(boleh kosong, diunggah PJ nanti)</span></label>
                        <input type="file" name="document_file" id="document_file" accept=".pdf"
                               class="mt-1 block w-full rounded-md border border-gray-300 bg-gray-50 text-sm text-gray-900 focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                        <p class="mt-1 text-xs text-gray-500">Hanya format PDF, maksimal 30 MB.</p>
                    </div>
                </div>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <button type="submit" class="rounded-md bg-[#0b6ac9] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#0b4f8a]">Daftarkan Publikasi</button>
                    <a href="{{ route('arc.index') }}" class="text-sm font-semibold text-gray-600 hover:text-gray-900">Batal</a>
                    <span class="text-xs text-gray-500">Setelah terdaftar statusnya "Menunggu naskah" sampai PDF diunggah.</span>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
