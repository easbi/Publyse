@extends('layouts.app')

@section('content')
<div class="py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        @include('arc._header', ['active' => 'import'])

        <div class="rounded-b-xl rounded-tr-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
            <p class="mb-4 text-sm text-gray-600">
                Baca langsung dari spreadsheet konfirmasi, atau unggah file Excel sebagai cadangan.
                Hasil bacaan tampil sebagai pratinjau dulu, belum ada data yang tersimpan.
            </p>

            <form method="POST" action="{{ route('arc.import.preview') }}" enctype="multipart/form-data">
                @csrf
                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="arc_year" class="block text-sm font-semibold text-gray-700">Tahun ARC <span class="text-red-600">*</span></label>
                        <input type="number" name="arc_year" id="arc_year" value="{{ old('arc_year', $defaultYear) }}" required min="2000" max="2100"
                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="spreadsheet_url" class="block text-sm font-semibold text-gray-700">Link Spreadsheet</label>
                        <input type="url" name="spreadsheet_url" id="spreadsheet_url" value="{{ old('spreadsheet_url') }}"
                               placeholder="https://s.bps.go.id/konfirmasi_arc_2027"
                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                        <p class="mt-1 text-xs text-gray-500">
                            Boleh link pendek s.bps.go.id maupun link Google Sheets. Sheet harus dibagikan
                            "siapa saja yang memiliki link dapat melihat".
                        </p>
                    </div>
                </div>

                <div class="my-4 flex items-center gap-3 text-xs text-gray-500">
                    <span class="h-px flex-1 bg-gray-200"></span>
                    <span>atau upload file Excel sebagai cadangan</span>
                    <span class="h-px flex-1 bg-gray-200"></span>
                </div>

                <div>
                    <label for="excel_file" class="block text-sm font-semibold text-gray-700">File Excel (.xlsx)</label>
                    <input type="file" name="excel_file" id="excel_file" accept=".xlsx"
                           class="mt-1 block w-full rounded-md border border-gray-300 bg-gray-50 text-sm text-gray-900 focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                    <p class="mt-1 text-xs text-gray-500">
                        Format mengikuti sheet konfirmasi ARC &middot;
                        <a href="{{ route('arc.template') }}" class="font-semibold text-[#0b6ac9] hover:text-[#0b4f8a]">Unduh Template</a>
                    </p>
                </div>

                <div class="mt-6">
                    <button type="submit" class="rounded-md bg-[#0b6ac9] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#0b4f8a]">Baca Data</button>
                </div>
            </form>

            @if ($preview)
                <div class="mt-8 border-t border-gray-200 pt-6">
                    <div class="mb-4 rounded-md border border-green-400 bg-green-100 px-4 py-3 text-sm text-green-800">
                        Terbaca: {{ count($preview['rows']) }} publikasi ARC {{ $preview['arc_year'] }} dari {{ $preview['source'] }}.
                        Periksa pratinjau di bawah, lalu klik "Impor Publikasi Terpilih". PJ dan tanggal pemeriksaan boleh dikosongkan.
                    </div>

                    <h3 class="mb-3 text-lg font-bold text-[#0b4f8a]">Pratinjau Impor</h3>

                    <form method="POST" action="{{ route('arc.import.confirm') }}">
                        @csrf
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead>
                                    <tr class="text-left text-xs uppercase tracking-wide text-gray-500">
                                        <th class="px-3 py-2"></th>
                                        <th class="px-3 py-2">Judul Publikasi</th>
                                        <th class="px-3 py-2">Jadwal Rilis</th>
                                        <th class="px-3 py-2">PJ (boleh kosong)</th>
                                        <th class="px-3 py-2">Tanggal Pemeriksaan (boleh kosong)</th>
                                        <th class="px-3 py-2">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($preview['rows'] as $index => $row)
                                        <tr class="align-top {{ !empty($row['duplicate']) ? 'opacity-60' : '' }}">
                                            <td class="px-3 py-3">
                                                <input type="checkbox" name="selected[]" value="{{ $index }}"
                                                       @checked(empty($row['duplicate'])) @disabled(!empty($row['duplicate']))
                                                       class="rounded border-gray-300 text-[#0b6ac9] focus:ring-[#0b6ac9]">
                                            </td>
                                            <td class="px-3 py-3">
                                                <span class="font-semibold text-gray-900">{{ $row['name'] }}</span>
                                                <div class="text-xs text-gray-500">
                                                    {{ collect([$row['category'], $row['language']])->filter()->implode(' · ') }}
                                                </div>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-3">
                                                {{ \Carbon\Carbon::parse($row['release_date'])->locale('id')->translatedFormat('d F Y') }}
                                            </td>
                                            <td class="px-3 py-3">
                                                <select name="pj_id[{{ $index }}]" @disabled(!empty($row['duplicate']))
                                                        class="block w-full min-w-44 rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                                                    <option value="">— Belum ditentukan —</option>
                                                    @foreach ($users as $user)
                                                        <option value="{{ $user->id }}">{{ $user->fullname ?? $user->username }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-3">
                                                <input type="date" name="review_deadline[{{ $index }}]" @disabled(!empty($row['duplicate']))
                                                       class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                                            </td>
                                            <td class="px-3 py-3">
                                                @if (!empty($row['duplicate']))
                                                    <span class="inline-flex items-center whitespace-nowrap rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">Sudah terdaftar</span>
                                                @else
                                                    <span class="inline-flex items-center whitespace-nowrap rounded-full bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800">Siap impor</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-6 flex flex-wrap items-center gap-3">
                            <button type="submit" class="rounded-md bg-[#f28c28] px-5 py-2.5 text-sm font-semibold text-white hover:bg-orange-600">Impor Publikasi Terpilih</button>
                            <span class="text-xs text-gray-500">Baris "Sudah terdaftar" tidak bisa dicentang dan akan dilewati.</span>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
