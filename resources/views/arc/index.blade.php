@extends('layouts.app')

@section('content')
<div class="py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        @include('arc._header', ['active' => 'index', 'year' => $year])

        {{-- Kartu ringkasan --}}
        <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="text-3xl font-extrabold text-[#0b4f8a]">{{ $summary['total'] }}</div>
                <div class="text-sm text-gray-600">Terdaftar</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="text-3xl font-extrabold text-amber-600">{{ $summary['menunggu'] }}</div>
                <div class="text-sm text-gray-600">Menunggu naskah</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="text-3xl font-extrabold text-[#0b6ac9]">{{ $summary['pemeriksaan'] }}</div>
                <div class="text-sm text-gray-600">Dalam pemeriksaan</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="text-3xl font-extrabold text-green-600">{{ $summary['siap'] }}</div>
                <div class="text-sm text-gray-600">Siap rilis</div>
            </div>
        </div>

        <div class="rounded-b-xl rounded-tr-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
            {{-- Filter --}}
            <form method="GET" action="{{ route('arc.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
                <div>
                    <label for="year" class="block text-xs font-semibold text-gray-600">Tahun ARC</label>
                    <select name="year" id="year" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                        @forelse ($years as $optionYear)
                            <option value="{{ $optionYear }}" @selected((int) $optionYear === $year)>{{ $optionYear }}</option>
                        @empty
                            <option value="{{ $year }}" selected>{{ $year }}</option>
                        @endforelse
                    </select>
                </div>
                <div>
                    <label for="status" class="block text-xs font-semibold text-gray-600">Status</label>
                    <select name="status" id="status" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                        <option value="">Semua status</option>
                        @foreach (['Menunggu naskah', 'Dalam pemeriksaan', 'Siap rilis'] as $optionStatus)
                            <option value="{{ $optionStatus }}" @selected($status === $optionStatus)>{{ $optionStatus }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-48 flex-1">
                    <label for="q" class="block text-xs font-semibold text-gray-600">Cari judul</label>
                    <input type="text" name="q" id="q" value="{{ $search }}" placeholder="Cari judul publikasi..."
                           class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                </div>
                <button type="submit" class="rounded-md bg-[#0b6ac9] px-4 py-2 text-sm font-semibold text-white hover:bg-[#0b4f8a]">Terapkan</button>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wide text-gray-500">
                            <th class="px-3 py-2">Judul Publikasi</th>
                            <th class="px-3 py-2">PJ</th>
                            <th class="px-3 py-2">Jadwal Rilis</th>
                            <th class="px-3 py-2">Tanggal Pemeriksaan</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($publications as $publication)
                            @php
                                $statusLabel = $publication->statusLabel();
                                $statusClasses = [
                                    'Menunggu naskah' => 'bg-amber-100 text-amber-800',
                                    'Dalam pemeriksaan' => 'bg-blue-100 text-blue-800',
                                    'Siap rilis' => 'bg-green-100 text-green-800',
                                ][$statusLabel];
                            @endphp
                            <tr x-data="{ open: false }" class="align-top">
                                <td class="px-3 py-3">
                                    <a href="{{ route('publications.show', $publication) }}" class="font-semibold text-gray-900 hover:text-[#0b6ac9]">{{ $publication->name }}</a>
                                    <div class="text-xs text-gray-500">
                                        {{ collect([$publication->category, $publication->language])->filter()->implode(' · ') }}
                                    </div>
                                </td>
                                <td class="px-3 py-3">
                                    @if ($publication->creator)
                                        {{ $publication->creator->fullname ?? $publication->creator->username }}
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">PJ belum ditentukan</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3">
                                    {{ \Carbon\Carbon::parse($publication->release_date)->locale('id')->translatedFormat('d F Y') }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-3">
                                    {{ $publication->review_deadline ? \Carbon\Carbon::parse($publication->review_deadline)->locale('id')->translatedFormat('d F Y') : '—' }}
                                </td>
                                <td class="px-3 py-3">
                                    <span class="inline-flex items-center whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusClasses }}">{{ $statusLabel }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3">
                                    <button type="button" @click="open = !open" class="font-semibold text-[#0b6ac9] hover:text-[#0b4f8a]">
                                        {{ $publication->creator ? 'Ubah PJ' : 'Atur PJ' }}
                                    </button>
                                    <span class="text-gray-300">|</span>
                                    <a href="{{ route('publications.show', $publication) }}" class="font-semibold text-[#0b6ac9] hover:text-[#0b4f8a]">Buka</a>

                                    {{-- Form atur PJ + tanggal pemeriksaan --}}
                                    <div x-show="open" x-cloak class="mt-3 min-w-64 rounded-lg border border-gray-200 bg-gray-50 p-3">
                                        <form method="POST" action="{{ route('arc.settings.update', $publication) }}">
                                            @csrf
                                            @method('PATCH')
                                            <label class="block text-xs font-semibold text-gray-600">Penanggung Jawab (PJ)</label>
                                            <select name="pj_id" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                                                <option value="">— Belum ditentukan —</option>
                                                @foreach ($users as $user)
                                                    <option value="{{ $user->id }}" @selected((int) $publication->creator_id === (int) $user->id)>
                                                        {{ $user->fullname ?? $user->username }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <label class="mt-3 block text-xs font-semibold text-gray-600">Tanggal Pemeriksaan</label>
                                            <input type="date" name="review_deadline" value="{{ $publication->review_deadline }}"
                                                   class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-[#0b6ac9] focus:ring-[#0b6ac9]">
                                            <button type="submit" class="mt-3 rounded-md bg-[#f28c28] px-4 py-2 text-sm font-semibold text-white hover:bg-orange-600">Simpan</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-3 py-8 text-center text-gray-500">
                                    Belum ada publikasi ARC {{ $year }} yang cocok. Daftarkan lewat tab Input Manual atau Impor Data.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
